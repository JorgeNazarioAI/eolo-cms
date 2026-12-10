<?php
/* Banner / CTA Form — legacy PHP mirror of banner_cta_form.twig */
$content  = is_string($section->content_json)  ? json_decode($section->content_json)  : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;
$content  = $content  ?? (object) [];
$settings = $settings ?? (object) [];
?>

<div class="card-inner" style="background:var(--white); padding:20px; border-radius:8px; border:1px solid var(--border-color); margin-bottom:20px;">
    <h5 style="margin-bottom:15px; color:var(--brand-navy); font-size:14px; text-transform:uppercase; letter-spacing:1px;">Contenido</h5>

    <div class="form-group">
        <label>Eyebrow <small style="color:#888; font-weight:normal;">(opcional)</small></label>
        <input type="text" name="content[eyebrow]" value="<?= e($content->eyebrow ?? '') ?>" placeholder="Ej: Nuevo lanzamiento">
    </div>

    <div class="form-group">
        <label>Título (H2)</label>
        <input type="text" name="content[h2]" value="<?= e($content->h2 ?? '') ?>" placeholder="Ej: ¿Listo para empezar?">
    </div>

    <div class="form-group">
        <label>Cuerpo / Subtítulo</label>
        <textarea name="content[body]" style="height:90px;" placeholder="Mensaje breve que motive la acción."><?= e($content->body ?? '') ?></textarea>
    </div>
</div>

<div class="card-inner" style="background:var(--white); padding:20px; border-radius:8px; border:1px solid var(--border-color); margin-bottom:20px;">
    <h5 style="margin-bottom:15px; color:var(--brand-navy); font-size:14px; text-transform:uppercase; letter-spacing:1px;">Llamados a la Acción</h5>

    <?php
    $allowed = ['solid', 'outline', 'arrow'];
    $ctaDefs = [
        ['kind' => 'primary',   'label' => 'CTA primaria',   'default' => 'solid'],
        ['kind' => 'secondary', 'label' => 'CTA secundaria', 'default' => 'arrow'],
    ];
    foreach ($ctaDefs as $def):
        $k         = $def['kind'];
        $styleNow  = $content->{"cta_{$k}_style"} ?? $def['default'];
        if (!in_array($styleNow, $allowed, true)) $styleNow = $def['default'];
    ?>
        <div style="background:var(--bg-light); border:1px solid var(--border-color); border-radius:6px; padding:14px; margin-bottom:14px;">
            <strong style="display:block; margin-bottom:10px; color:var(--brand-navy);">
                <?= e($def['label']) ?>
                <small style="color:#888; font-weight:normal;">(deja Texto vacío para no mostrarla)</small>
            </strong>
            <div class="form-row-2" style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                    <label>Texto</label>
                    <input type="text" name="content[cta_<?= $k ?>_text]"
                           value="<?= e($content->{"cta_{$k}_text"} ?? '') ?>"
                           placeholder="<?= $k === 'primary' ? 'Ej: Empezar ahora' : 'Ej: Saber más' ?>">
                </div>
                <div class="form-group">
                    <label>URL / Enlace</label>
                    <input type="text" name="content[cta_<?= $k ?>_url]"
                           value="<?= e($content->{"cta_{$k}_url"} ?? '') ?>"
                           placeholder="/contacto">
                </div>
            </div>
            <div class="form-group u-mb-0">
                <label>Estilo del botón</label>
                <select name="content[cta_<?= $k ?>_style]" class="input">
                    <option value="solid"   <?= $styleNow === 'solid'   ? 'selected' : '' ?>>Sólido (botón pastilla)</option>
                    <option value="outline" <?= $styleNow === 'outline' ? 'selected' : '' ?>>Outline (borde sin fondo)</option>
                    <option value="arrow"   <?= $styleNow === 'arrow'   ? 'selected' : '' ?>>Flecha (link con icono →)</option>
                </select>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card-inner" style="background:var(--white); padding:20px; border-radius:8px; border:1px solid var(--border-color); margin-bottom:20px;">
    <h5 style="margin-bottom:15px; color:var(--brand-navy); font-size:14px; text-transform:uppercase; letter-spacing:1px;">Fondo y Layout</h5>

    <div class="form-group">
        <label>Imagen de Fondo <small style="color:var(--text-muted); font-weight:normal;">(opcional — si no se elige, se usa color de fondo)</small></label>
        <select name="content[background_media_id]" class="input">
            <option value="">— Sin imagen —</option>
            <?php foreach ($media as $item): ?>
                <option value="<?= (int) $item->id ?>"
                        <?= (($content->background_media_id ?? '') == $item->id) ? 'selected' : '' ?>>
                    <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group u-mb-0">
        <?php $align = $settings->alignment ?? 'center'; ?>
        <label>Alineación horizontal</label>
        <select name="settings[alignment]" class="input">
            <option value="left"   <?= $align === 'left'   ? 'selected' : '' ?>>Izquierda</option>
            <option value="center" <?= $align === 'center' ? 'selected' : '' ?>>Centro</option>
            <option value="right"  <?= $align === 'right'  ? 'selected' : '' ?>>Derecha</option>
        </select>
    </div>
</div>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>
