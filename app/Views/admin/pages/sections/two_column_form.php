<?php
/* Two Column Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];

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
$sectionId = $section->id;
?>

<!-- Two Column Form -->
<div class="section-form-block">
    <!-- Media Picker Row -->
    <div class="media-picker-row">
        <div class="media-preview-wrap">
            <div class="media-preview-box" id="tc-preview-<?= (int)$sectionId ?>">
                <?php if ($currentMediaUrl): ?>
                    <img src="<?= e(URLROOT . $currentMediaUrl) ?>" alt="Preview">
                <?php else: ?>
                    <span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin imagen</span>
                <?php endif; ?>
            </div>
            <div class="media-picker-controls">
                <div class="form-group" style="margin-bottom:15px;">
                    <label>Imagen / Media <small style="color:#888;font-weight:normal;">(Rec: 1000×800px)</small></label>
                    <select name="content[right_media_id]" id="tc-select-<?= (int)$sectionId ?>" onchange="tcUpdatePreview('<?= (int)$sectionId ?>', '<?php echo URLROOT; ?>')">
                        <option value="">— Sin imagen —</option>
                        <?php foreach ($media as $item): ?>
                        <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>"
                            <?php echo (($content->right_media_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                            <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Video URL <small style="color:#888;font-weight:normal;">(YouTube o Vimeo. Reemplazará la imagen)</small></label>
                    <input type="text" name="content[video_url]" value="<?= e($content->video_url ?? '') ?>" placeholder="Ej: https://www.youtube.com/watch?v=...">
                </div>
            </div>
        </div>
    </div>

    <!-- Layout & Height Row -->
    <div class="form-row-2">
        <div class="form-group">
            <label>Invertir Columnas</label>
            <select name="settings[reverse]" class="input">
                <option value="0" <?php echo (!($settings->reverse ?? false)) ? 'selected' : ''; ?>>Imagen Izq / Texto Der (Default)</option>
                <option value="1" <?php echo (($settings->reverse ?? false)) ? 'selected' : ''; ?>>Texto Izq / Imagen Der</option>
            </select>
        </div>
        <div class="form-group">
            <label>Alto Mínimo de Sección</label>
            <input type="text" name="settings[min_height]" value="<?php echo htmlspecialchars($settings->min_height ?? ''); ?>" placeholder="Ej: 100vh, 600px (opcional)">
        </div>
    </div>

    <!-- Text Content -->
    <div class="form-group">
        <label>Título (H2)</label>
        <input type="text" name="content[left_title]" value="<?php echo htmlspecialchars($content->left_title ?? ''); ?>" placeholder="Ej: Nuestra Cultura">
    </div>

    <div class="form-group">
        <label>Cuerpo / Descripción</label>
        <textarea name="content[left_body]" style="height:130px;"><?= e($content->left_body ?? '') ?></textarea>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label>Texto del Botón <small style="color:#888;font-weight:normal;">(Opcional)</small></label>
            <input type="text" name="content[left_link_text]" value="<?php echo htmlspecialchars($content->left_link_text ?? ''); ?>" placeholder="Ej: Conoce más">
        </div>
        <div class="form-group">
            <label>URL del Botón</label>
            <input type="text" name="content[left_link_url]" value="<?php echo htmlspecialchars($content->left_link_url ?? ''); ?>" placeholder="Ej: /nosotros">
        </div>
    </div>

    <?php $align = $settings->alignment ?? 'left'; $valign = $settings->valign ?? 'center'; $btnStyle = $settings->button_style ?? 'solid'; ?>
    <div class="form-row-3" style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px;">
        <div class="form-group">
            <label>Alineación del texto</label>
            <select name="settings[alignment]" class="input">
                <option value="left"   <?= $align === 'left'   ? 'selected' : '' ?>>Izquierda</option>
                <option value="center" <?= $align === 'center' ? 'selected' : '' ?>>Centro</option>
                <option value="right"  <?= $align === 'right'  ? 'selected' : '' ?>>Derecha</option>
            </select>
        </div>
        <div class="form-group">
            <label>Alineación vertical</label>
            <select name="settings[valign]" class="input">
                <option value="top"    <?= $valign === 'top'    ? 'selected' : '' ?>>Arriba</option>
                <option value="center" <?= $valign === 'center' ? 'selected' : '' ?>>Centro</option>
                <option value="bottom" <?= $valign === 'bottom' ? 'selected' : '' ?>>Abajo</option>
            </select>
        </div>
        <div class="form-group">
            <label>Estilo del botón</label>
            <select name="settings[button_style]" class="input">
                <option value="solid"   <?= $btnStyle === 'solid'   ? 'selected' : '' ?>>Sólido</option>
                <option value="outline" <?= $btnStyle === 'outline' ? 'selected' : '' ?>>Outline</option>
                <option value="arrow"   <?= $btnStyle === 'arrow'   ? 'selected' : '' ?>>Flecha (link →)</option>
            </select>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
function tcUpdatePreview(sectionId, urlRoot) {
    const select = document.getElementById('tc-select-' + sectionId);
    const preview = document.getElementById('tc-preview-' + sectionId);
    const opt = select.options[select.selectedIndex];
    const url = opt ? opt.getAttribute('data-url') : null;
    if (url) {
        preview.innerHTML = '<img src="' + urlRoot + url + '" alt="Preview" style="width:100%;height:100%;object-fit:cover;">';
    } else {
        preview.innerHTML = '<span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin imagen</span>';
        if (window.lucide) lucide.createIcons();
    }
}
</script>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>