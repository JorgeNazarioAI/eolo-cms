<?php
/**
 * Two Column Section View (Used for Cultura Organizacional)
 */
$content = $section->content;
$settings = $section->settings;

$bgClass = (isset($settings->bg) && $settings->bg === 'light') ? 'bg-light' : '';
$reverseClass = ($settings->reverse ?? false) ? 'reverse' : '';
$bgColor = $settings->background_color ?? '';
$minHeight = $settings->min_height ?? '';

$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";
$heightStyle = $minHeight ? "min-height: {$minHeight}; display: flex; align-items: center;" : "";

// Cross-cutting layout knobs (mirror SectionPresenter::$base).
$alignment   = in_array($settings->alignment ?? 'left', ['left','center','right'], true) ? $settings->alignment : 'left';
$justify     = ['left'=>'flex-start','center'=>'center','right'=>'flex-end'][$alignment];
$valign      = in_array($settings->valign ?? 'center', ['top','center','bottom'], true) ? $settings->valign : 'center';
$valignItems = ['top'=>'flex-start','center'=>'center','bottom'=>'flex-end'][$valign];
$btnStyle    = in_array($settings->button_style ?? 'solid', ['solid','outline','arrow'], true) ? $settings->button_style : 'solid';

$padPresets = ['small' => 40, 'medium' => 80, 'large' => 120];
$padStyle   = '';
if (isset($padPresets[$settings->padding_top    ?? ''])) $padStyle .= 'padding-top: '   . $padPresets[$settings->padding_top]    . 'px;';
if (isset($padPresets[$settings->padding_bottom ?? ''])) $padStyle .= 'padding-bottom: '. $padPresets[$settings->padding_bottom] . 'px;';

$styleAttr = trim("{$bgStyle} {$heightStyle} {$padStyle}");
$styleHtml = $styleAttr ? "style=\"{$styleAttr}\"" : "";

// Media Fetch
$mediaId = $content->right_media_id ?? null;
$mediaUrl = 'https://images.unsplash.com/photo-1551076805-e18690c5e561?auto=format&fit=crop&w=1200&q=80'; // Default fallback
if ($mediaId) {
    $mediaModel = new \App\Models\MediaModel();
    $mediaItem = $mediaModel->findById($mediaId);
    if ($mediaItem)
        $mediaUrl = $mediaItem->url;
}

// Video Parse
$videoUrl = $content->video_url ?? '';
$embedUrl = '';
if (!empty($videoUrl)) {
    if (strpos($videoUrl, 'youtube.com/watch') !== false) {
        preg_match('/v=([^&]+)/', $videoUrl, $matches);
        if (!empty($matches[1])) $embedUrl = 'https://www.youtube.com/embed/' . $matches[1];
    } elseif (strpos($videoUrl, 'youtu.be/') !== false) {
        preg_match('/youtu\.be\/([^?]+)/', $videoUrl, $matches);
        if (!empty($matches[1])) $embedUrl = 'https://www.youtube.com/embed/' . $matches[1];
    } elseif (strpos($videoUrl, 'vimeo.com/') !== false) {
        preg_match('/vimeo\.com\/(\d+)/', $videoUrl, $matches);
        if (!empty($matches[1])) $embedUrl = 'https://player.vimeo.com/video/' . $matches[1];
    } else {
        $embedUrl = $videoUrl;
    }
}

// Animation
$animType = $settings->animation->type ?? 'none';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

?>
<section class="section <?php echo $bgClass; ?>" <?php echo $styleHtml; ?>>
    <div class="container">
        <div class="split-layout <?php echo $reverseClass; ?>" style="align-items: <?= e($valignItems) ?>;">
            <div class="split-image" <?php echo ($animType !=='none' ) ? "data-animation=\" slideLeft\"" : "" ; ?> style="display: flex; align-items: <?= e($valignItems) ?>;">
                <?php if ($embedUrl): ?>
                    <div style="position: relative; width: 100%; padding-bottom: 56.25%; height: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
                        <iframe src="<?= e($embedUrl) ?>" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                    </div>
                <?php else: ?>
                    <img src="<?= e(strpos($mediaUrl, "http") === 0 ? $mediaUrl : URLROOT . $mediaUrl) ?>" alt="<?= e($content->left_title ?? '') ?>" style="border-radius: var(--radius-md);">
                <?php endif; ?>
            </div>
            <div class="split-text" <?php echo $animAttr; ?> style="text-align: <?= e($alignment) ?>;">
                <h2 class="section-h2">
                    <?= e($content->left_title ?? 'Título Sección') ?>
                </h2>
                <div class="split-body">
                    <?php echo nl2br(e($content->left_body ?? '')); ?>
                </div>
                <?php if (!empty($content->left_link_text)): ?>
                <div style="margin-top: 30px; display: flex; justify-content: <?= e($justify) ?>;">
                    <?php if ($btnStyle === 'arrow'): ?>
                        <a href="<?= e($content->left_link_url ?? '#') ?>" class="btn-arrow">
                            <?= e($content->left_link_text) ?> <i data-lucide="arrow-right"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?= e($content->left_link_url ?? '#') ?>" class="btn btn-<?= $btnStyle === 'outline' ? 'outline' : 'primary' ?>">
                            <?= e($content->left_link_text) ?>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>