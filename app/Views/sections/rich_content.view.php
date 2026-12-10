<?php
/**
 * Rich Content Section View
 */
$content = $section->content;
$settings = $section->settings;

// Animation
$animType = $settings->animation->type ?? 'fade';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

$bgColor = $settings->background_color ?? '';
$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";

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
<section class="section <?= e($customClass) ?>" style="<?php echo $fullStyle; ?>">
    <div class="container" <?php echo $animAttr; ?>>
        <?php
        // INTENTIONALLY UNESCAPED: this field stores rich HTML produced by the
        // WYSIWYG editor. Mitigation: only EDITOR+ roles can write to it, the
        // admin panel is CSRF-protected, and uploads strip SVGs.
        // TODO: run through HTMLPurifier (or equivalent allow-list) once it's
        //       added to composer.
        echo $content->html ?? '';
        ?>
    </div>
</section>