<!-- Footer Form -->
<?php
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
?>
<div class="form-grid"
    style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; background: var(--bg-light); padding: 20px; border-radius: 8px; margin-bottom: 20px;">
    <strong>Contacto & Redes</strong>
    <div class="form-group">
        <label>Teléfono</label>
        <input type="text" name="content[contact][phone]" value="<?php echo $content->contact->phone ?? ''; ?>"
            placeholder="+51 ...">
    </div>
    <div class="form-group">
        <label>Email</label>
        <input type="email" name="content[contact][email]" value="<?php echo $content->contact->email ?? ''; ?>"
            placeholder="info@...">
    </div>
    <div class="form-group">
        <label>Dirección</label>
        <input type="text" name="content[contact][address]" value="<?php echo $content->contact->address ?? ''; ?>">
    </div>
    <div class="form-group">
        <label>Facebook URL</label>
        <input type="text" name="content[social][facebook]" value="<?php echo $content->social->facebook ?? ''; ?>">
    </div>
    <div class="form-group">
        <label>LinkedIn URL</label>
        <input type="text" name="content[social][linkedin]" value="<?php echo $content->social->linkedin ?? ''; ?>">
    </div>
    <div class="form-group">
        <label>Twitter/X URL</label>
        <input type="text" name="content[social][twitter]" value="<?php echo $content->social->twitter ?? ''; ?>">
    </div>
</div>

<div id="footer-columns-container-<?php echo $section->id; ?>"
    style="background: var(--bg-light); padding: 20px; border-radius: 8px;">
    <strong>Columnas Extras (Próximamente)</strong>
    <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 15px;">Gestiona enlaces adicionales en columnas
        personalizadas.</p>

    <div class="form-group">
        <label>Texto Copyright</label>
        <input type="text" name="content[copyright]"
            value="<?php echo $content->copyright ?? '© 2024 Eolo Web. Todos los derechos reservados.'; ?>">
    </div>
</div>