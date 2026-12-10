<?php
/* Header Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
$menu_links = (isset($content->menu_links) && is_array($content->menu_links)) ? $content->menu_links : [];

// Resolve logo URL for preview
$logoMediaId = $content->logo_media_id ?? null;
$logoUrl = '';
if ($logoMediaId) {
    foreach ($media as $m) {
        if ($m->id == $logoMediaId) { $logoUrl = $m->url; break; }
    }
}
$sectionId = $section->id;
?>

<!-- Header Form -->
<div class="section-form-block">
    <!-- Logo Picker -->
    <div class="media-picker-row">
        <div class="media-preview-wrap">
            <div class="media-preview-box media-preview-logo" id="hdr-preview-<?= (int)$sectionId ?>">
                <?php if ($logoUrl): ?>
                    <img src="<?= e(URLROOT . $logoUrl) ?>" alt="Logo" style="object-fit:contain;">
                <?php else: ?>
                    <span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin logo</span>
                <?php endif; ?>
            </div>
            <div class="media-picker-controls">
                <div class="form-group u-mb-0">
                    <label>Logo del Header</label>
                    <select name="content[logo_media_id]" id="hdr-select-<?= (int)$sectionId ?>" onchange="hdrUpdatePreview('<?= (int)$sectionId ?>', '<?php echo URLROOT; ?>')">
                        <option value="">— Sin logo —</option>
                        <?php foreach ($media as $item): ?>
                        <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>"
                            <?php echo (($content->logo_media_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                            <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;margin-top:12px;">
                    <label>Estilo del Header</label>
                    <select name="settings[style]" class="input">
                        <option value="transparent" <?php echo (($settings->style ?? '') == 'transparent') ? 'selected' : ''; ?>>Transparente (sobre Hero)</option>
                        <option value="solid" <?php echo (($settings->style ?? '') == 'solid') ? 'selected' : ''; ?>>Sólido (Default)</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Links -->
    <div style="background:var(--bg-light);border-radius:8px;padding:20px;margin-bottom:20px;">
        <strong style="color:var(--text-main);">Menú de Navegación</strong>
        <p style="font-size:12px;color:var(--text-muted);margin:6px 0 15px;">Añade los enlaces del menú principal. Deja vacío para omitir.</p>

        <?php for ($i = 0; $i < 8; $i++):
            $link = $menu_links[$i] ?? (object)[];
        ?>
        <div class="form-row-2" style="background:var(--white);border:1px solid var(--border-color);padding:10px;border-radius:6px;margin-bottom:8px;">
            <div class="form-group u-mb-0">
                <label style="font-size:11px;">Etiqueta #<?php echo $i + 1; ?></label>
                <input type="text" name="content[menu_links][<?php echo $i; ?>][label]"
                    value="<?php echo htmlspecialchars($link->label ?? ''); ?>" placeholder="Ej: Nosotros">
            </div>
            <div class="form-group u-mb-0">
                <label style="font-size:11px;">URL / Slug</label>
                <input type="text" name="content[menu_links][<?php echo $i; ?>][url]"
                    value="<?php echo htmlspecialchars($link->url ?? ''); ?>" placeholder="Ej: /nosotros">
            </div>
        </div>
        <?php endfor; ?>
    </div>

    <!-- CTA Button -->
    <div style="background:var(--bg-light);border:1px solid var(--border-color);border-radius:8px;padding:20px;">
        <strong style="color:var(--text-main);">Botón de Acción (CTA)</strong>
        <div class="form-row-2" style="margin-top:12px;">
            <div class="form-group">
                <label>Texto del Botón</label>
                <input type="text" name="content[cta][text]" value="<?php echo htmlspecialchars($content->cta->text ?? ''); ?>" placeholder="Ej: Contáctanos">
            </div>
            <div class="form-group">
                <label>URL del Botón</label>
                <input type="text" name="content[cta][url]" value="<?php echo htmlspecialchars($content->cta->url ?? ''); ?>" placeholder="Ej: /contacto">
            </div>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
function hdrUpdatePreview(sectionId, urlRoot) {
    const select = document.getElementById('hdr-select-' + sectionId);
    const preview = document.getElementById('hdr-preview-' + sectionId);
    const opt = select.options[select.selectedIndex];
    const url = opt ? opt.getAttribute('data-url') : null;
    if (url) {
        preview.innerHTML = '<img src="' + urlRoot + url + '" alt="Logo" style="width:100%;height:100%;object-fit:contain;">';
    } else {
        preview.innerHTML = '<span class="no-img-label"><i data-lucide="image" style="width:28px;opacity:.3;"></i><br>Sin logo</span>';
        if (window.lucide) lucide.createIcons();
    }
}
</script>