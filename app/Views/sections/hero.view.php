<?php
/**
 * Hero Section View
 */
$content = $section->content;
$settings = $section->settings;

$bgImageId = $content->background_media_id ?? null;
$bgUrl = 'https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=1920&q=80'; // Fallback

if ($bgImageId) {
    $mediaModel = new \App\Models\MediaModel();
    $mediaItem = $mediaModel->findById($bgImageId);
    if ($mediaItem) {
        $bgUrl = $mediaItem->url;
    }
}

$overlayOpacity = $settings->overlay_opacity ?? 0.75;
$blurRadius = $settings->blur_px ?? 0;
$alignment = $settings->alignment ?? 'left';
$minHeight = $settings->min_height ?? '100vh';
$valignOffset = max(-40, min(40, (int) ($settings->valign_offset ?? 0)));

// Animation logic
$animType = $settings->animation->type ?? 'none';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animOnce = ($settings->animation->once ?? true) ? 'true' : 'false';

$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

$bgColor = $settings->background_color ?? '';
$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";

// Background type (image | video | youtube | vimeo) — mirror of presentHero.
$bgType = $settings->background_type ?? 'image';
if (!in_array($bgType, ['image', 'youtube', 'vimeo', 'video'], true)) {
    $bgType = 'image';
}

// Local server video (background_video_id → /uploads URL).
$videoUrl = '';
if (!empty($content->background_video_id)) {
    $vm = (new \App\Models\MediaModel())->findById((int) $content->background_video_id);
    if ($vm && !empty($vm->url)) {
        $videoUrl = strpos($vm->url, 'http') === 0 ? $vm->url : URLROOT . $vm->url;
    }
}

// YouTube id — same logic as SectionPresenter::parseYouTubeId.
$ytInput = trim((string) ($content->background_youtube_url ?? ''));
$ytId = '';
if ($ytInput !== '') {
    if (preg_match('#^[A-Za-z0-9_-]{11}$#', $ytInput)) {
        $ytId = $ytInput;
    } else {
        foreach ([
            '#youtu\.be/([A-Za-z0-9_-]{11})#i',
            '#youtube\.com/(?:watch\?[^"]*v=|embed/|shorts/|v/)([A-Za-z0-9_-]{11})#i',
            '#youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})#i',
        ] as $re) {
            if (preg_match($re, $ytInput, $m)) { $ytId = $m[1]; break; }
        }
    }
}

// Vimeo id + optional unlisted-video hash — same logic as SectionPresenter::parseVimeo.
$vimeoInput = trim((string) ($content->background_vimeo_url ?? ''));
$vimeoId = '';
$vimeoH  = '';
if ($vimeoInput !== '') {
    if (preg_match('#^\d{6,12}$#', $vimeoInput)) {
        $vimeoId = $vimeoInput;
    } elseif (preg_match('#(?:vimeo\.com|player\.vimeo\.com/video)/(?:channels/[^/]+/|groups/[^/]+/videos/|video/|manage/videos/)?(\d{6,12})(?:/([A-Za-z0-9]{6,20}))?#i', $vimeoInput, $m)) {
        $vimeoId = $m[1];
        $vimeoH  = $m[2] ?? '';
    }
    if ($vimeoId !== '' && preg_match('#[?&]h=([A-Za-z0-9]{6,20})#i', $vimeoInput, $m)) {
        $vimeoH = $m[1];
    }
}

$hasLocalVideo = ($bgType === 'video' && $videoUrl !== '');
$hasVideo = ($bgType === 'youtube' && $ytId !== '') || ($bgType === 'vimeo' && $vimeoId !== '') || $hasLocalVideo;
$sid = (int) ($section->id ?? 0);
?>
<section class="hero"
    style="min-height: <?php echo $minHeight; ?>; height: auto; display: flex; align-items: center; justify-content: <?php echo $alignment === 'center' ? 'center' : ($alignment === 'right' ? 'flex-end' : 'flex-start'); ?>; position: relative; overflow: hidden; <?php echo $bgStyle; ?>">

    <!-- Background Container for Blur -->
    <div class="hero-bg" style="
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        <?php if ($bgType === 'image'): ?>
        background-image: url('<?php echo strpos($bgUrl, "http") === 0 ? $bgUrl : URLROOT . $bgUrl; ?>');
        background-size: cover;
        background-position: center;
        background-attachment: fixed;
        <?php endif; ?>
        filter: blur(<?php echo $blurRadius; ?>px);
        transform: scale(<?php echo $blurRadius > 0 ? '1.1' : '1'; ?>);
        z-index: 0;
        overflow: hidden;
    ">
        <?php if ($bgType === 'youtube' && $ytId !== ''): ?>
            <!--
                Sin loop=1&playlist={id}: ese parámetro activaba los botones
                |◀ ▶| de YouTube (track navigation). El loop lo hace el JS
                de abajo: cuando playerState=0 (ended) → seekTo:0 + playVideo.
                Mismo enfoque que SliderRevolution.
                scale(1.35) saca avatar y logo del área visible.
            -->
            <iframe id="yt-player-<?= $sid ?>"
                src="https://www.youtube-nocookie.com/embed/<?= e($ytId) ?>?autoplay=1&mute=1&controls=0&disablekb=1&fs=0&cc_load_policy=0&iv_load_policy=3&rel=0&modestbranding=1&playsinline=1&enablejsapi=1"
                title="Video de fondo"
                frameborder="0" allow="autoplay; encrypted-media" allowfullscreen
                style="position: absolute; top: 50%; left: 50%;
                       width: 100vw; height: 56.25vw; min-height: 100vh; min-width: 177.77vh;
                       transform: translate(-50%, -50%) scale(1.35); pointer-events: none; border: 0;
                       opacity: 0; transition: opacity 0.8s ease; z-index: 0;"></iframe>
        <?php elseif ($bgType === 'vimeo' && $vimeoId !== ''): ?>
            <iframe id="vimeo-player-<?= $sid ?>"
                src="https://player.vimeo.com/video/<?= e($vimeoId) ?>?<?= $vimeoH !== '' ? 'h=' . e($vimeoH) . '&' : '' ?>background=1&autoplay=1&loop=1&muted=1&controls=0&dnt=1"
                title="Video de fondo"
                frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen
                style="position: absolute; top: 50%; left: 50%;
                       width: 100vw; height: 56.25vw; min-height: 100vh; min-width: 177.77vh;
                       transform: translate(-50%, -50%); pointer-events: none; border: 0;
                       opacity: 0; transition: opacity 0.8s ease; z-index: 0;"></iframe>
        <?php elseif ($hasLocalVideo): ?>
            <video id="local-video-<?= $sid ?>"
                   autoplay loop muted playsinline preload="auto"
                   poster="<?= strpos($bgUrl, 'http') === 0 ? e($bgUrl) : e(URLROOT . $bgUrl) ?>"
                   style="position: absolute; top: 50%; left: 50%;
                          width: 100%; height: 100%; min-width: 100%; min-height: 100%;
                          object-fit: cover; transform: translate(-50%, -50%);
                          pointer-events: none; border: 0;
                          opacity: 0; transition: opacity 0.8s ease; z-index: 0;">
                <source src="<?= e($videoUrl) ?>" type="video/mp4">
            </video>
        <?php endif; ?>

        <?php if ($hasVideo): ?>
            <!-- Poster cover — fades out when the player signals it's playing. -->
            <div id="video-cover-<?= $sid ?>" style="
                position: absolute; top: 0; left: 0; width: 100%; height: 100%;
                background-image: url('<?= strpos($bgUrl, 'http') === 0 ? e($bgUrl) : e(URLROOT . $bgUrl) ?>');
                background-size: cover; background-position: center;
                z-index: 1; transition: opacity 0.8s ease; pointer-events: none;"></div>
        <?php endif; ?>
    </div>

    <div class="hero-overlay"
        style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(28, 34, 52, <?php echo $overlayOpacity; ?>); z-index: 1;">
    </div>

    <div class="container hero-voffset" style="position: relative; z-index: 2; text-align: <?= e($alignment) ?>; --hero-voffset: <?= (int) $valignOffset ?>vh;">
        <div <?php echo $animAttr; ?>>
            <h1 style="font-weight: 800; text-transform: uppercase; color: #ffffff;">
                <?= e($content->h1 ?? 'Título Hero') ?>
            </h1>
            <p
                style="margin-left: <?php echo $alignment === 'center' ? 'auto' : ($alignment === 'right' ? 'auto' : '0'); ?>; margin-right: <?php echo $alignment === 'center' ? 'auto' : ($alignment === 'right' ? '0' : 'auto'); ?>;">
                <?= e($content->subtitle ?? '') ?>
            </p>
            <?php if (isset($content->cta_text) && !empty($content->cta_text)): ?>
            <div class="cta-group"
                style="justify-content: <?php echo $alignment === 'center' ? 'center' : ($alignment === 'right' ? 'flex-end' : 'flex-start'); ?>;">
                <a href="<?= e($content->cta_url ?? '#') ?>" class="btn btn-primary">
                    <?= e($content->cta_text) ?>
                </a>
            </div>
            <?php
endif; ?>
        </div>
    </div>

</section>

<?php if ($hasVideo): ?>
<script nonce="<?= csp_nonce() ?>">
(function () {
    var sid = <?= $sid ?>;
    var cover  = document.getElementById('video-cover-' + sid);

    // Video local (<video> nativo): escuchar 'playing' y desvanecer el poster.
    var localVideo = document.getElementById('local-video-' + sid);
    if (localVideo) {
        if (!cover) return;
        var hidePoster = function () {
            localVideo.style.opacity = '1';
            cover.style.opacity = '0';
        };
        if (!localVideo.paused && localVideo.currentTime > 0) hidePoster();
        localVideo.addEventListener('playing', hidePoster);
        localVideo.addEventListener('loadeddata', function () {
            var p = localVideo.play();
            if (p && p.catch) p.catch(function () {});
        });
        setTimeout(hidePoster, 6000); // safety net
        return;
    }

    var iframe = document.getElementById('yt-player-' + sid) || document.getElementById('vimeo-player-' + sid);
    if (!cover || !iframe) return;

    var isYouTube = iframe.id.indexOf('yt-player-') === 0;

    // ── Cover state machine ────────────────────────────────────────────
    var coverVisible = true;

    function setCoverVisible(visible) {
        if (visible === coverVisible) return;
        coverVisible = visible;
        if (visible) {
            cover.style.display = '';
            void cover.offsetWidth;
            cover.style.opacity  = '1';
            iframe.style.opacity = '0';
        } else {
            iframe.style.opacity = '1';
            cover.style.opacity  = '0';
        }
    }

    setTimeout(function () { setCoverVisible(false); }, 6000); // safety net

    // ── YouTube command channel (vía postMessage) ──────────────────────
    // Usado para 2 cosas críticas (misma técnica que SliderRevolution):
    //  - LOOP MANUAL: state=0 (ended) → seekTo:0 + playVideo. Reemplaza
    //    el `loop=1&playlist={id}` que disparaba los botones |◀ ▶|.
    //  - AUTO-RESUME: state=2 (paused) → playVideo inmediato. YouTube
    //    nunca permanece pausado el tiempo suficiente para que su overlay
    //    de controles centrales (||) se asiente.
    function ytCommand(func, args) {
        try {
            iframe.contentWindow.postMessage(JSON.stringify({
                event: 'command',
                func:  func,
                args:  args || []
            }), '*');
        } catch (_) {}
    }

    window.addEventListener('message', function (e) {
        if (e.source !== iframe.contentWindow) return;
        var data = e.data;
        if (typeof data === 'string') {
            try { data = JSON.parse(data); } catch (_) { return; }
        }
        if (!data) return;

        if (isYouTube && data.info && typeof data.info.playerState === 'number') {
            // YouTube playerState: -1=unstarted, 0=ended, 1=playing,
            //                       2=paused, 3=buffering, 5=cued.
            switch (data.info.playerState) {
                case 1:  // playing
                    setCoverVisible(false);
                    break;
                case 0:  // ended → manual loop
                    ytCommand('seekTo', [0, true]);
                    ytCommand('playVideo');
                    break;
                case 2:  // paused → force-resume (mata el overlay de controles)
                    ytCommand('playVideo');
                    break;
                default: // unstarted, buffering, cued
                    setCoverVisible(true);
            }
        } else if (!isYouTube && data.event) {
            // Vimeo: 'play' / 'pause' / 'ended' — loop=1 ya está activo.
            if (data.event === 'play')  setCoverVisible(false);
            if (data.event === 'pause') setCoverVisible(true);
        }
    });

    function bindPlayerListeners() {
        try {
            if (isYouTube) {
                iframe.contentWindow.postMessage(
                    JSON.stringify({ event: 'listening', id: sid }), '*');
            } else {
                iframe.contentWindow.postMessage(
                    JSON.stringify({ method: 'addEventListener', value: 'play'  }), '*');
                iframe.contentWindow.postMessage(
                    JSON.stringify({ method: 'addEventListener', value: 'pause' }), '*');
            }
        } catch (_) {}
    }
    bindPlayerListeners();
    iframe.addEventListener('load', bindPlayerListeners);
})();
</script>
<?php endif; ?>
