<?php
/**
 * Banner / CTA section — legacy PHP renderer (mirror of banner_cta.twig).
 *
 * The Twig path is the canonical one. This file exists to keep parity for
 * any legacy controller path that still renders sections via `view()`.
 */

$content  = is_object($section->content)  ? $section->content  : (object) ($section->content  ?? []);
$settings = is_object($section->settings) ? $section->settings : (object) ($section->settings ?? []);

// Helper to extract a card-style CTA struct.
$cta = function (string $kind) use ($content): array {
    $allowed = ['solid', 'outline', 'arrow'];
    $style   = $content->{"cta_{$kind}_style"} ?? ($kind === 'primary' ? 'solid' : 'arrow');
    if (!in_array($style, $allowed, true)) $style = 'solid';
    return [
        'text'  => (string) ($content->{"cta_{$kind}_text"} ?? ''),
        'url'   => (string) ($content->{"cta_{$kind}_url"}  ?? ''),
        'style' => $style,
    ];
};
$ctaPrimary   = $cta('primary');
$ctaSecondary = $cta('secondary');

// Resolve media URL (background image).
$mediaUrl = '';
if (!empty($content->background_media_id)) {
    $mediaModel = new \App\Models\MediaModel();
    $row = $mediaModel->findById((int) $content->background_media_id);
    if ($row && !empty($row->url)) {
        $mediaUrl = strpos($row->url, 'http') === 0 ? $row->url : URLROOT . $row->url;
    }
}

// Mirror SectionPresenter sanitization.
$alignment = in_array($settings->alignment ?? 'left', ['left', 'center', 'right'], true)
    ? $settings->alignment : 'left';
$justify = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$alignment];

$padPresets = ['small' => 40, 'medium' => 80, 'large' => 120];
$padStyle   = '';
if (isset($padPresets[$settings->padding_top    ?? ''])) $padStyle .= 'padding-top: '   . $padPresets[$settings->padding_top]    . 'px;';
if (isset($padPresets[$settings->padding_bottom ?? ''])) $padStyle .= 'padding-bottom: '. $padPresets[$settings->padding_bottom] . 'px;';

$onDark = $mediaUrl !== '';
?>
<section class="section banner-cta-section"
         style="position: relative;
                <?php if ($mediaUrl): ?>background-image: url('<?= htmlspecialchars($mediaUrl) ?>'); background-size: cover; background-position: center;<?php endif; ?>
                <?= htmlspecialchars($padStyle) ?>">
    <?php if ($mediaUrl): ?>
        <div style="position: absolute; inset: 0; background: rgba(28,34,52,0.55); pointer-events: none;"></div>
    <?php endif; ?>
    <div class="container" style="position: relative; z-index: 1; text-align: <?= e($alignment) ?>;">
        <div style="max-width: 760px;
                    margin-left:  <?= $alignment === 'left'  ? '0'    : 'auto' ?>;
                    margin-right: <?= $alignment === 'right' ? '0'    : 'auto' ?>;">
            <?php if (!empty($content->eyebrow)): ?>
                <span style="display: inline-block; color: var(--brand-accent); font-weight: 700;
                             letter-spacing: 0.14em; text-transform: uppercase; font-size: 13px;
                             margin-bottom: 12px;"><?= e($content->eyebrow) ?></span>
            <?php endif; ?>
            <?php if (!empty($content->h2)): ?>
                <h2 class="section-h2"
                    style="color: <?= $onDark ? '#ffffff' : 'inherit' ?>;
                           margin-bottom: 18px;"><?= e($content->h2) ?></h2>
            <?php endif; ?>
            <?php if (!empty($content->body)): ?>
                <p style="color: <?= $onDark ? 'rgba(255,255,255,0.85)' : 'var(--text-muted, #5a6a82)' ?>;
                          line-height: 1.6; margin-bottom: 30px;"><?= nl2br(e($content->body)) ?></p>
            <?php endif; ?>

            <div class="cta-group" style="display: inline-flex; gap: 14px; flex-wrap: wrap;
                                          justify-content: <?= e($justify) ?>;">
                <?php foreach ([$ctaPrimary, $ctaSecondary] as $cta): if (empty($cta['text'])) continue; ?>
                    <?php if ($cta['style'] === 'arrow'): ?>
                        <a href="<?= e($cta['url'] ?: '#') ?>" class="btn-arrow">
                            <?= e($cta['text']) ?> <i data-lucide="arrow-right"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?= e($cta['url'] ?: '#') ?>"
                           class="btn btn-<?= $cta['style'] === 'outline' ? 'outline' : 'primary' ?>">
                            <?= e($cta['text']) ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
