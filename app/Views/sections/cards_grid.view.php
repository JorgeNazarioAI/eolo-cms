<?php
/**
 * Cards Grid Section View (Marco Estratégico)
 */
$content = $section->content;
$settings = $section->settings;

$bgClass = (isset($settings->bg) && $settings->bg === 'light') ? 'bg-light' : '';
$bgColor = $settings->background_color ?? '';
$bgStyle = $bgColor ? "background-color: {$bgColor} !important;" : "";

// Cross-cutting layout knobs (mirror SectionPresenter::$base).
$alignment = in_array($settings->alignment ?? 'center', ['left','center','right'], true) ? $settings->alignment : 'center';
$justify   = ['left'=>'flex-start','center'=>'center','right'=>'flex-end'][$alignment];
$btnStyle  = in_array($settings->button_style ?? 'solid', ['solid','outline','arrow'], true) ? $settings->button_style : 'solid';

$padPresets = ['small' => 40, 'medium' => 80, 'large' => 120];
$padStyle   = '';
if (isset($padPresets[$settings->padding_top    ?? ''])) $padStyle .= 'padding-top: '   . $padPresets[$settings->padding_top]    . 'px;';
if (isset($padPresets[$settings->padding_bottom ?? ''])) $padStyle .= 'padding-bottom: '. $padPresets[$settings->padding_bottom] . 'px;';

// Animation
$animType = $settings->animation->type ?? 'fade';
$animDuration = $settings->animation->duration_ms ?? 800;
$animDelay = $settings->animation->delay_ms ?? 0;
$animAttr = ($animType !== 'none') ? "data-animation=\"{$animType}\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$animDelay}ms;\"" : "";

$cards = $content->cards ?? [];
?>
<section class="section <?php echo $bgClass; ?>" style="<?= $bgStyle ?> <?= e($padStyle) ?>">
    <div class="container">
        <div style="margin-bottom: 60px; text-align: <?= e($alignment) ?>;" <?php echo $animAttr; ?>>
            <h2 class="section-h2">
                <?= e($content->title ?? 'Título Sección') ?>
            </h2>
            <?php if (!empty($content->subtitle)): ?>
            <p>
                <?= e($content->subtitle) ?>
            </p>
            <?php
endif; ?>
        </div>

        <div class="grid-strategy">
            <?php foreach ($cards as $index => $card): ?>
            <?php
    $delay = $animDelay + ($index * 150);
    $cardAnimAttr = ($animType !== 'none') ? "data-animation=\"slideUp\" style=\"--animate-duration: {$animDuration}ms; --animate-delay: {$delay}ms;\"" : "";
?>
            <?php
            // Sanitize accent color: only allow #hex or CSS var() syntax
            $accent = (isset($card->accent) && preg_match('/^(?:#[0-9A-Fa-f]{3,8}|var\(--[A-Za-z0-9_-]+\))$/', $card->accent))
                ? $card->accent : 'var(--brand-accent)';
            $accentBg = (strpos($accent, '#') === 0) ? $accent . '20' : $accent;
            ?>
            <div class="strategy-card" <?php echo $cardAnimAttr; ?> style="border-bottom-color: <?= $accent ?>;">
                <div class="card-icon"
                    style="background-color: <?= $accentBg ?>; color: <?= $accent ?>;">
                    <?php if (strpos($card->icon ?? '', '<svg') !== false):
        // Inline SVG icon: rendered as-is. Editing requires admin role; the
        // upload pipeline strips SVGs, so this only fires for hand-edited fields.
        echo $card->icon;
    else: ?>
                    <i data-lucide="<?= e($card->icon ?? 'box') ?>"></i>
                    <?php
    endif; ?>
                </div>
                <h4 style="color: <?= e($card->accent ?? 'var(--brand-navy)') ?>;">
                    <?= e($card->title) ?>
                </h4>
                <div style="font-size: 15px; margin-top: 12px; color: var(--brand-gray);">
                    <?php echo nl2br(e($card->text ?? '')); ?>
                </div>
            </div>
            <?php
endforeach; ?>
        </div>

        <?php if (!empty($content->cta_text)): ?>
        <div style="margin-top: 50px; display: flex; justify-content: <?= e($justify) ?>;" <?php echo $animAttr; ?>>
            <?php if ($btnStyle === 'arrow'): ?>
                <a href="<?= e($content->cta_url ?? '#') ?>" class="btn-arrow">
                    <?= e($content->cta_text) ?> <i data-lucide="arrow-right"></i>
                </a>
            <?php else: ?>
                <a href="<?= e($content->cta_url ?? '#') ?>" class="btn btn-<?= $btnStyle === 'outline' ? 'outline' : 'primary' ?>">
                    <?= e($content->cta_text) ?>
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</section>