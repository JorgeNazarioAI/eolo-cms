<?php
/**
 * Background video transcode worker (CLI only).
 *
 * Invoked detached by MediaController::dispatchTranscode() right after a raw
 * video upload. Reads the raw file, extracts a thumbnail at ~2s, transcodes to
 * a web-friendly compressed MP4 (H.264 + AAC, faststart), updates the `media`
 * row to point at the new files, and deletes the raw original.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.3.30/bin/php bin/transcode_worker.php <mediaId> <rawPath>
 *
 * All output goes to storage/logs/transcode.log (the dispatcher redirects it).
 * On any failure the row is flagged processing_status='failed'.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die("Este script solo puede ejecutarse por CLI.\n");
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

use App\Models\MediaModel;

function wlog(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

$mediaId = isset($argv[1]) ? (int) $argv[1] : 0;
$rawPath = $argv[2] ?? '';

if ($mediaId <= 0 || $rawPath === '') {
    wlog("ERROR: argumentos inválidos. Uso: transcode_worker.php <mediaId> <rawPath>");
    exit(1);
}
if (!is_file($rawPath)) {
    wlog("ERROR: el archivo raw no existe: $rawPath");
    exit(1);
}

$model = new MediaModel();

// Verify binaries exist before touching the DB state.
if (!is_file(FFMPEG_PATH)) {
    wlog("ERROR: FFmpeg no encontrado en " . FFMPEG_PATH . ". Instala con 'brew install ffmpeg' y ajusta FFMPEG_PATH en config.php.");
    $model->markFailed($mediaId);
    exit(1);
}

$model->markProcessingStarted($mediaId);
wlog("Inicio transcodificación media #$mediaId desde " . basename($rawPath));

$publicDir  = is_dir(APPROOT . '/public') ? APPROOT . '/public' : APPROOT;
$uploadsDir = $publicDir . '/uploads/';
$thumbDir   = $uploadsDir . 'thumbs/';
if (!is_dir($thumbDir)) @mkdir($thumbDir, 0755, true);

$base          = 'video_' . $mediaId . '_' . time();
$outFile       = $uploadsDir . $base . '.mp4';
$thumbFile     = $thumbDir . 'thumb_' . $base . '.jpg';
$outUrl        = '/uploads/' . $base . '.mp4';
$thumbUrl      = '/uploads/thumbs/thumb_' . $base . '.jpg';

/** Run a command, capture exit code, log stderr on failure. */
function run(array $args): int
{
    $cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    exec($cmd, $out, $code);
    if ($code !== 0) {
        wlog("Comando falló (code $code): " . $args[0]);
        wlog(implode("\n", array_slice($out, -15)));
    }
    return $code;
}

/**
 * Read a single stream field via ffprobe (e.g. codec_name, width, bit_rate).
 * Returns '' when ffprobe is missing, the stream/field is absent, or "N/A".
 * Used to decide whether a freshly uploaded video is already web-optimized.
 */
function ffprobe_field(string $path, string $select, string $entry): string
{
    if (!is_file(FFPROBE_PATH)) return '';
    $cmd = implode(' ', array_map('escapeshellarg', [
        FFPROBE_PATH, '-v', 'error',
        '-select_streams', $select,
        '-show_entries', 'stream=' . $entry,
        '-of', 'default=noprint_wrappers=1:nokey=1',
        $path,
    ])) . ' 2>/dev/null';
    $out = [];
    exec($cmd, $out, $code);
    if ($code !== 0 || empty($out)) return '';
    $val = trim((string) $out[0]);
    return $val === 'N/A' ? '' : $val;
}

/**
 * Lossless remux: copy the video stream untouched, drop audio (Hero background
 * videos are always muted), and relocate the moov atom to the front for
 * progressive playback. No re-encode → zero generational quality loss, and the
 * result is always ≤ the original because the audio track is removed.
 */
function remux_copy(string $in, string $out): int
{
    return run([
        FFMPEG_PATH, '-y', '-i', $in,
        '-c:v', 'copy', '-an', '-movflags', '+faststart', $out,
    ]);
}

// 1) Thumbnail at ~2s. -ss before -i is a fast seek; small portrait-safe scale.
$thumbCode = run([
    FFMPEG_PATH, '-y', '-ss', '00:00:02', '-i', $rawPath,
    '-vframes', '1', '-vf', "scale='min(400,iw)':-2", $thumbFile,
]);
// A video shorter than 2s won't have a frame there — retry at the very start.
if ($thumbCode !== 0) {
    $thumbCode = run([
        FFMPEG_PATH, '-y', '-ss', '00:00:00', '-i', $rawPath,
        '-vframes', '1', '-vf', "scale='min(400,iw)':-2", $thumbFile,
    ]);
}

// 2) Smart compression. Probe the source first and only re-encode when it
//    actually helps — re-encoding an already-compressed clip just loses quality
//    for no real size win (the classic "I uploaded 1.3 MB and it stayed 1.3 MB"
//    case). The decision tree:
//      a) Already web-optimized (h264, ≤1280px, sane bitrate) → remux-copy only:
//         drop the audio + faststart, no re-encode. Lossless, smaller, instant.
//      b) Anything else (heavy/raw/non-h264) → transcode at CRF 23 (high quality)
//         scaled to ≤1280px, audio stripped, faststart.
//      c) Keep-smaller guard: if the transcode of an h264 source didn't beat the
//         original, keep the original (remux-copy) instead of shipping a bloated
//         re-encode. We never publish a file heavier than what was uploaded.
$originalSize = (int) filesize($rawPath);
$videoCodec   = ffprobe_field($rawPath, 'v:0', 'codec_name'); // e.g. "h264"
$videoWidth   = (int) ffprobe_field($rawPath, 'v:0', 'width');
$videoBitrate = (int) ffprobe_field($rawPath, 'v:0', 'bit_rate'); // bps, 0 if N/A

$isH264         = ($videoCodec === 'h264');
$bitrateCap     = 3_000_000; // 3 Mbps — ceiling we still consider "web-optimized"
$alreadyOptimal = $isH264
    && $videoWidth > 0 && $videoWidth <= 1280
    && $videoBitrate > 0 && $videoBitrate <= $bitrateCap;

if ($alreadyOptimal) {
    wlog("Original ya optimizado (h264, {$videoWidth}px, "
        . round($videoBitrate / 1000) . " kbps, " . round($originalSize / 1024)
        . " KB). Remux sin recodificar (lossless).");
    $videoCode = remux_copy($rawPath, $outFile);
    // If the copy somehow failed, fall through to a real transcode.
    if ($videoCode !== 0 || !is_file($outFile)) {
        wlog("Remux falló; recodificando como último recurso.");
        $alreadyOptimal = false;
    }
}

if (!$alreadyOptimal) {
    $videoCode = run([
        FFMPEG_PATH, '-y', '-i', $rawPath,
        '-vcodec', 'libx264', '-crf', '23', '-preset', 'medium',
        '-vf', "scale='min(1280,iw)':-2",
        '-pix_fmt', 'yuv420p', '-an', '-movflags', '+faststart',
        $outFile,
    ]);

    if ($videoCode !== 0 || !is_file($outFile)) {
        wlog("ERROR: transcodificación fallida para media #$mediaId.");
        $model->markFailed($mediaId);
        exit(1);
    }

    // Keep-smaller guard: only meaningful when the source was already h264 (a
    // non-h264 source MUST stay transcoded for web playback even if larger).
    $transcodeSize = (int) filesize($outFile);
    if ($isH264 && $transcodeSize >= $originalSize * 0.95) {
        wlog("Transcode sin ahorro (" . round($transcodeSize / 1024)
            . " KB ≥ 95% de " . round($originalSize / 1024)
            . " KB). Conservo el original (remux lossless).");
        if (remux_copy($rawPath, $outFile) !== 0) {
            wlog("Remux de respaldo falló; conservo el transcode.");
        }
    }
}

$model->markProcessed($mediaId, [
    'file_path' => $outFile,
    'url'       => $outUrl,
    'thumb_url' => is_file($thumbFile) ? $thumbUrl : null,
    'mime'      => 'video/mp4',
    'size'      => (int) filesize($outFile),
]);

// Clean up the raw original — best effort.
@unlink($rawPath);

wlog("OK: media #$mediaId completado. Salida: " . basename($outFile)
    . ' (' . round(filesize($outFile) / 1048576, 1) . ' MB)'
    . (is_file($thumbFile) ? ' + thumbnail' : ' (sin thumbnail)'));
exit(0);
