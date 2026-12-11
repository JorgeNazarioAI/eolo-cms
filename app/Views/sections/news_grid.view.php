<?php
/**
 * News Grid Section View
 */
$content = $section->content;
$settings = $section->settings;

$bgClass = (isset($settings->bg) && $settings->bg === 'light') ? 'bg-light' : '';
$bgColor = $settings->background_color ?? '';
$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";

// Animation
$animType = $settings->animation->type ?? 'fade';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

$isPresented = false;
$newsItems = [];
if (is_array($section)) {
    $isPresented = true;
    $newsItems = $section['items'] ?? [];
} elseif (is_object($section) && isset($section->items)) {
    $isPresented = true;
    $newsItems = $section->items;
} else {
    $newsItems = $content->items ?? [];
}
$customClass = '';
$paddingStyle = '';
$styleAttr = '';

if (is_array($section)) {
    $customClass = $section['custom_class'] ?? '';
    $paddingStyle = $section['padding_style'] ?? '';
    $styleAttr = $section['style_attr'] ?? '';
} elseif (is_object($section)) {
    $customClass = $section->custom_class ?? '';
    $paddingStyle = $section->padding_style ?? '';
    $styleAttr = $section->style_attr ?? '';
}

if (empty($styleAttr)) {
    $styleAttr = $bgStyle;
}
$fullStyle = trim("{$styleAttr} {$paddingStyle}");
?>
<section class="section <?php echo $bgClass; ?> <?php echo $customClass; ?>" style="<?php echo $fullStyle; ?>">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 60px;" <?php
            echo $animAttr; ?>>
            <div>
                <h2 class="section-h2" style="margin-bottom: 0;">
                    <?= e($content->title ?? 'Últimas Noticias') ?>
                </h2>
            </div>
            <?php if (!empty($content->cta_url)): ?>
            <a href="<?= e($content->cta_url) ?>" class="btn btn-outline btn-outline-navy"
                style="font-size: 14px;">
                <?= e($content->cta_text ?? 'Ver todas') ?>
            </a>
            <?php
endif; ?>
        </div>

        <div class="grid-news">
            <?php foreach ($newsItems as $index => $item): ?>
            <?php
    $itemObj = is_array($item) ? (object)$item : $item;
    $delay = $animDelay + ($index * 150);
    $newsAnimAttr = ($animType !== 'none') ? "data-animation=\"zoom\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$delay}ms;\"" : "";

    // Media
    $itemMediaUrl = 'https://images.unsplash.com/photo-1579684385127-1ef15d508118?auto=format&fit=crop&w=800&q=80'; // Default news fallback
    if (!empty($itemObj->media_url)) {
        $itemMediaUrl = $itemObj->media_url;
    } elseif (!empty($itemObj->media_id)) {
        $mediaModel = new \App\Models\MediaModel();
        $mediaItem = $mediaModel->findById($itemObj->media_id);
        if ($mediaItem)
            $itemMediaUrl = $mediaItem->url;
    }
?>
            <div class="news-card" <?php echo $newsAnimAttr; ?>>
                <div class="news-img">
                    <img src="<?= e(strpos($itemMediaUrl, "http") === 0 ? $itemMediaUrl : URLROOT . $itemMediaUrl) ?>" alt="<?= e($itemObj->title ?? '') ?>">
                </div>
                <div class="news-content">
                    <span class="news-cat" style="color: var(--brand-accent);">
                        <?= e($itemObj->date ?? '') ?>
                    </span>
                    <h3 style="margin-top: 10px; font-size: 20px;">
                        <?= e($itemObj->title ?? '') ?>
                    </h3>
                    <p style="font-size: 14px; margin-top: 12px; color: var(--brand-gray);">
                        <?= e($itemObj->excerpt ?? '') ?>
                    </p>
                    <?php if (!empty($itemObj->url)): ?>
                    <a href="<?= e($itemObj->url) ?>"
                        style="color: var(--brand-accent); font-weight: 700; text-decoration: none; font-size: 14px; display: inline-block; margin-top: 15px;">Leer
                        más →</a>
                    <?php
    endif; ?>
                </div>
            </div>
            <?php
endforeach; ?>
        </div>
    </div>
</section>