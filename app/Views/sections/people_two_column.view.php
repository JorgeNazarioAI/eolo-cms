<?php
/**
 * People Two Column Section View (Capital Humano)
 */
$content = $section->content;
$settings = $section->settings;
$reverseClass = ($settings->reverse ?? false) ? 'reverse' : '';

// Media Fetch
$mediaId = $content->left_media_id ?? null;
$mediaUrl = 'https://images.unsplash.com/photo-1638202993928-7267aad84c31?auto=format&fit=crop&w=800&q=80'; // Default fallback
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
$animType = $settings->animation->type ?? 'fade';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

$bulletsLeft = $content->bullets_left ?? [];
$bulletsRight = $content->bullets_right ?? [];

$bgColor = $settings->background_color ?? '';
$minHeight = $settings->min_height ?? '';

$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";
$heightStyle = $minHeight ? "min-height: {$minHeight}; display: flex; align-items: center;" : "";
$styleAttr = trim("{$bgStyle} {$heightStyle}");
$styleHtml = $styleAttr ? "style=\"{$styleAttr}\"" : "";

$customClass = '';
$paddingStyle = '';

if (is_array($section)) {
    $customClass = $section['custom_class'] ?? '';
    $paddingStyle = $section['padding_style'] ?? '';
    if (isset($section['style_attr'])) {
        $styleAttr = $section['style_attr'];
    }
} elseif (is_object($section)) {
    $customClass = $section->custom_class ?? '';
    $paddingStyle = $section->padding_style ?? '';
    if (isset($section->style_attr)) {
        $styleAttr = $section->style_attr;
    }
}

$fullStyle = trim("{$styleAttr} {$paddingStyle}");
$styleHtml = $fullStyle ? "style=\"{$fullStyle}\"" : "";
?>
<section class="section <?php echo $customClass; ?>" <?php echo $styleHtml; ?>>
    <div class="container">
        <div class="split-layout <?php echo $reverseClass; ?>">
            <div class="split-image" <?php echo ($animType !=='none' ) ? "data-animation=\" slideLeft\"" : "" ; ?> style="display: flex; align-items: center;">
                <?php if ($embedUrl): ?>
                    <div style="position: relative; width: 100%; padding-bottom: 56.25%; height: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
                        <iframe src="<?= e($embedUrl) ?>" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                    </div>
                <?php else: ?>
                    <img src="<?= e(strpos($mediaUrl, "http") === 0 ? $mediaUrl : URLROOT . $mediaUrl) ?>" alt="<?= e($content->right_h2 ?? '') ?>" style="border-radius: var(--radius-md);">
                <?php endif; ?>
            </div>
            <div class="split-text" <?php echo $animAttr; ?>>
                <?php if (!empty($content->right_small_title)): ?>
                <span class="eyebrow" style="color: var(--brand-accent);">
                    <?= e($content->right_small_title) ?>
                </span>
                <?php
endif; ?>
                <h2 class="section-h2" style="margin-bottom: 12px;">
                    <?= e($content->right_h2 ?? 'Título Sección') ?>
                </h2>
                <div style="font-weight: 700; color: var(--brand-navy); margin-bottom: 20px; font-size: 18px;">
                    <?php echo nl2br(e($content->right_lead ?? '')); ?>
                </div>
                <div style="font-size: 15px; color: var(--brand-gray); margin-bottom: 30px;">
                    <?php echo nl2br(e($content->right_body ?? '')); ?>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px;">
                    <ul class="feature-list" style="margin-top: 0;">
                        <?php foreach ($bulletsLeft as $bullet): ?>
                        <li>
                            <?= e($bullet) ?>
                        </li>
                        <?php
endforeach; ?>
                    </ul>
                    <ul class="feature-list" style="margin-top: 0;">
                        <?php foreach ($bulletsRight as $bullet): ?>
                        <li>
                            <?= e($bullet) ?>
                        </li>
                        <?php
endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>