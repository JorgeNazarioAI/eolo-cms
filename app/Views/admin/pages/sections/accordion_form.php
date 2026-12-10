<?php
/* Accordion / FAQ Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
$items = (isset($content->items) && is_array($content->items)) ? $content->items : [];
$sectionId = $section->id;

// Resolve current media URL for preview
$currentMediaId = $content->right_media_id ?? null;
$currentMediaUrl = '';
if ($currentMediaId) {
    foreach ($media as $m) {
        if ($m->id == $currentMediaId) {
            $currentMediaUrl = $m->url;
            break;
        }
    }
}

$imagePosition = in_array($settings->image_position ?? '', ['left', 'right', 'none'], true) ? $settings->image_position : 'right';
$imageWidth = (int) ($settings->image_width ?? 40);
if ($imageWidth < 20 || $imageWidth > 80) $imageWidth = 40;
?>

<!-- Accordion / FAQ Form -->
<div class="section-form-block">
    <div class="form-row-2">
        <div class="form-group">
            <label>Título de la Sección</label>
            <input type="text" name="content[title]" value="<?= e($content->title ?? '') ?>" placeholder="Ej: Preguntas Frecuentes">
        </div>
        <div class="form-group">
            <label>Subtítulo de la Sección</label>
            <input type="text" name="content[subtitle]" value="<?= e($content->subtitle ?? '') ?>" placeholder="Ej: Resolvemos tus dudas">
        </div>
    </div>

    <!-- Media Picker Row -->
    <div class="media-picker-row">
        <div class="media-preview-wrap">
            <div class="media-preview-box" id="acc-preview-<?= (int)$sectionId ?>">
                <?php if ($currentMediaUrl): ?>
                    <img src="<?= e(URLROOT . $currentMediaUrl) ?>" alt="Preview">
                <?php else: ?>
                    <span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin imagen</span>
                <?php endif; ?>
            </div>
            <div class="media-picker-controls">
                <div class="form-group" style="margin-bottom:15px;">
                    <label>Imagen Lateral <small style="color:#888;font-weight:normal;">(Opcional)</small></label>
                    <select name="content[right_media_id]" id="acc-select-<?= (int)$sectionId ?>" onchange="accUpdatePreview('<?= (int)$sectionId ?>', '<?php echo URLROOT; ?>')">
                        <option value="">— Sin imagen —</option>
                        <?php foreach ($media as $item): ?>
                        <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>"
                            <?php echo (($content->right_media_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                            <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row-2" style="margin-bottom:0;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Posición de la Imagen</label>
                        <select name="settings[image_position]" class="input">
                            <option value="left"  <?= $imagePosition === 'left'  ? 'selected' : '' ?>>Izquierda</option>
                            <option value="right" <?= $imagePosition === 'right' ? 'selected' : '' ?>>Derecha</option>
                            <option value="none"  <?= $imagePosition === 'none'  ? 'selected' : '' ?>>Sin imagen</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Ancho de la Imagen (%)</label>
                        <input type="number" name="settings[image_width]" value="<?= (int)$imageWidth ?>" min="20" max="80" step="5">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div style="background:#f0f4f8;border-radius:8px;padding:20px;margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
            <strong style="color:var(--brand-navy);">Preguntas y Respuestas <small style="font-weight:normal;color:#888;">(Máximo 8 — se guarda solo si la pregunta o la respuesta no están vacías)</small></strong>
        </div>

        <?php for ($i = 0; $i < 8; $i++):
            $item = $items[$i] ?? (object)[];
        ?>
        <div class="card-item-block">
            <div class="card-item-header">
                <span class="card-index-badge">#<?php echo $i + 1; ?></span>
            </div>
            <div class="card-item-body">
                <div class="form-group">
                    <label>Pregunta</label>
                    <input type="text" name="content[items][<?= (int)$i ?>][question]"
                           value="<?= e($item->question ?? '') ?>" placeholder="Ej: ¿Cómo puedo contactarlos?">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Respuesta</label>
                    <textarea name="content[items][<?= (int)$i ?>][answer]" style="height:70px;"><?= e($item->answer ?? '') ?></textarea>
                </div>
            </div>
        </div>
        <?php endfor; ?>
    </div>

    <!-- Colors -->
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:20px;margin-bottom:20px;">
        <strong style="color:var(--brand-navy);display:block;margin-bottom:15px;">Colores del Acordeón</strong>
        <div class="form-row-2 js-accent-wrap">
            <div class="form-group" style="margin-bottom:0;">
                <label>Color del Título</label>
                <?php
                    $titleAccentHex = preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string)($settings->title_color ?? ''))
                        ? $settings->title_color : '';
                ?>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <select class="js-accent-mode" style="font-size:13px;padding:8px;border:1px solid #ddd;border-radius:4px;background:white;">
                        <option value="global" <?= $titleAccentHex === '' ? 'selected' : '' ?>>Color de la marca</option>
                        <option value="custom" <?= $titleAccentHex !== '' ? 'selected' : '' ?>>Personalizado</option>
                    </select>
                    <input type="color" class="js-accent-picker"
                        value="<?= e($titleAccentHex ?: '#d4752f') ?>"
                        style="height:38px;width:50px;padding:2px;border-radius:4px;border:1px solid #ccc;"
                        <?= $titleAccentHex === '' ? 'hidden' : '' ?>>
                    <input type="hidden" name="settings[title_color]" value="<?= e($titleAccentHex) ?>" class="js-accent-value">
                </div>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Fondo del Panel</label>
                <input type="color" name="settings[accordion_bg]" value="<?= e($settings->accordion_bg ?? '#ffffff') ?>" style="height:38px;width:100%;padding:2px;border-radius:4px;border:1px solid #ccc;">
            </div>
        </div>
        <div class="form-row-2" style="margin-top:14px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Texto del Panel</label>
                <input type="color" name="settings[accordion_color]" value="<?= e($settings->accordion_color ?? '#1e293b') ?>" style="height:38px;width:100%;padding:2px;border-radius:4px;border:1px solid #ccc;">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Borde del Panel</label>
                <input type="color" name="settings[accordion_border_color]" value="<?= e($settings->accordion_border_color ?? '#e2e8f0') ?>" style="height:38px;width:100%;padding:2px;border-radius:4px;border:1px solid #ccc;">
            </div>
        </div>
        <label style="margin-top:16px;display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;">
            <input type="checkbox" name="settings[strict]" value="1" <?= !empty($settings->strict) ? 'checked' : '' ?>>
            Acordeón estricto (abrir una pestaña cierra las demás)
        </label>
    </div>

    <?php $align = $settings->alignment ?? 'center'; ?>
    <div class="form-group">
        <label>Alineación del encabezado</label>
        <select name="settings[alignment]" class="input">
            <option value="left"   <?= $align === 'left'   ? 'selected' : '' ?>>Izquierda</option>
            <option value="center" <?= $align === 'center' ? 'selected' : '' ?>>Centro</option>
            <option value="right"  <?= $align === 'right'  ? 'selected' : '' ?>>Derecha</option>
        </select>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
function accUpdatePreview(sectionId, urlRoot) {
    const select = document.getElementById('acc-select-' + sectionId);
    const preview = document.getElementById('acc-preview-' + sectionId);
    const opt = select.options[select.selectedIndex];
    const url = opt ? opt.getAttribute('data-url') : null;
    if (url) {
        preview.innerHTML = '<img src="' + urlRoot + url + '" alt="Preview" style="width:100%;height:100%;object-fit:cover;">';
    } else {
        preview.innerHTML = '<span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin imagen</span>';
        if (window.lucide) lucide.createIcons();
    }
}

// Accent toggle (global ⇄ custom) for the title color — same behavior as
// cards_grid_form.php, guarded so multiple accordion sections on one page
// only bind the handler once.
(function () {
    if (window.__accAccentToggleInit) return;
    window.__accAccentToggleInit = true;
    document.addEventListener('change', function (e) {
        var sel = e.target;
        if (!sel.classList || !sel.classList.contains('js-accent-mode')) return;
        var wrap   = sel.closest('.js-accent-wrap');
        var picker = wrap && wrap.querySelector('.js-accent-picker');
        var hidden = wrap && wrap.querySelector('.js-accent-value');
        if (!picker || !hidden) return;
        if (sel.value === 'global') { picker.hidden = true;  hidden.value = ''; }
        else                        { picker.hidden = false; hidden.value = picker.value || '#d4752f'; }
    });
    document.addEventListener('input', function (e) {
        var p = e.target;
        if (!p.classList || !p.classList.contains('js-accent-picker')) return;
        var wrap = p.closest('.js-accent-wrap');
        var hidden = wrap && wrap.querySelector('.js-accent-value');
        if (hidden) hidden.value = p.value;
    });
})();
</script>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>
