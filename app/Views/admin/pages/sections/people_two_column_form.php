<?php
/* People Two Column Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
$bullets_left = (isset($content->bullets_left) && is_array($content->bullets_left)) ? $content->bullets_left : [];
$bullets_right = (isset($content->bullets_right) && is_array($content->bullets_right)) ? $content->bullets_right : [];

// Resolve current media URL for preview
$currentMediaId = $content->left_media_id ?? null;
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

<!-- People Two Column Form -->
<div class="section-form-block">

    <!-- Media Picker Row -->
    <div class="media-picker-row">
        <div class="media-preview-wrap">
            <div class="media-preview-box" id="ptc-preview-<?php echo $sectionId; ?>">
                <?php if ($currentMediaUrl): ?>
                    <img src="<?php echo URLROOT . $currentMediaUrl; ?>" alt="Preview">
                <?php else: ?>
                    <span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin imagen</span>
                <?php endif; ?>
            </div>
            <div class="media-picker-controls">
                <div class="form-group" style="margin-bottom:15px;">
                    <label>Imagen Izquierda <small style="color:#888;font-weight:normal;">(Rec: 600×600px cuadrada)</small></label>
                    <select name="content[left_media_id]" id="ptc-select-<?= (int)$sectionId ?>" onchange="ptcUpdatePreview('<?= (int)$sectionId ?>', '<?php echo URLROOT; ?>')">
                        <option value="">— Sin imagen —</option>
                        <?php foreach ($media as $item): ?>
                        <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>"
                            <?php echo (($content->left_media_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                            <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Video URL <small style="color:#888;font-weight:normal;">(YouTube o Vimeo. Reemplazará la imagen)</small></label>
                    <input type="text" name="content[video_url]" value="<?php echo htmlspecialchars($content->video_url ?? ''); ?>" placeholder="Ej: https://www.youtube.com/watch?v=...">
                </div>
            </div>
        </div>
    </div>

    <!-- Layout Settings -->
    <div class="form-row-3">
        <div class="form-group">
            <label>Invertir Orden</label>
            <select name="settings[reverse]" class="input">
                <option value="0" <?php echo (!($settings->reverse ?? false)) ? 'selected' : ''; ?>>Imagen Izq / Texto Der (Default)</option>
                <option value="1" <?php echo (($settings->reverse ?? false)) ? 'selected' : ''; ?>>Texto Izq / Imagen Der</option>
            </select>
        </div>
        <div class="form-group">
            <label>Alto Mínimo de Sección</label>
            <input type="text" name="settings[min_height]" value="<?php echo htmlspecialchars($settings->min_height ?? ''); ?>" placeholder="Ej: 100vh, 600px">
        </div>
    </div>

    <!-- Text Content -->
    <div class="form-row-2">
        <div class="form-group">
            <label>Título Pequeño (Label)</label>
            <input type="text" name="content[right_small_title]" value="<?php echo htmlspecialchars($content->right_small_title ?? ''); ?>" placeholder="Ej: CAPITAL HUMANO">
        </div>
        <div class="form-group">
            <label>Subtítulo Principal (H2)</label>
            <input type="text" name="content[right_h2]" value="<?php echo htmlspecialchars($content->right_h2 ?? ''); ?>" placeholder="Ej: Nuestro Equipo">
        </div>
    </div>

    <div class="form-group">
        <label>Texto Lead (Resumen destacado)</label>
        <textarea name="content[right_lead]" style="height:70px;font-weight:600;"><?= e($content->right_lead ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label>Cuerpo / Descripción Detalle</label>
        <textarea name="content[right_body]" style="height:120px;"><?= e($content->right_body ?? '') ?></textarea>
    </div>

    <!-- Bullets -->
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-top:8px;">
        <h5 style="margin-bottom:12px;color:var(--brand-navy);font-size:13px;text-transform:uppercase;letter-spacing:.8px;">
            <i data-lucide="list" style="width:14px;"></i> Bullets / Puntos clave
        </h5>
        <div class="form-row-2">
            <div class="form-group" style="margin-bottom:0;">
                <label>Bullets Columna Izquierda <small style="color:#888;font-weight:normal;">(uno por línea)</small></label>
                <textarea name="content[bullets_left_raw]" style="height:90px;"><?php echo isset($bullets_left) ? implode("\n", (array)$bullets_left) : ''; ?></textarea>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Bullets Columna Derecha <small style="color:#888;font-weight:normal;">(uno por línea)</small></label>
                <textarea name="content[bullets_right_raw]" style="height:90px;"><?php echo isset($bullets_right) ? implode("\n", (array)$bullets_right) : ''; ?></textarea>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
function ptcUpdatePreview(sectionId, urlRoot) {
    const select = document.getElementById('ptc-select-' + sectionId);
    const preview = document.getElementById('ptc-preview-' + sectionId);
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