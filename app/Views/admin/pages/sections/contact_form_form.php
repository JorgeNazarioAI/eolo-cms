<!-- Contact Form Config -->
<?php
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
?>

<div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
    <div class="form-group">
        <label>Título de la Sección</label>
        <input type="text" name="content[title]" value="<?= e($content->title ?? 'Contáctanos') ?>" placeholder="Ej: Ponte en contacto">
    </div>
    <div class="form-group">
        <label>Subtítulo / Descripción</label>
        <input type="text" name="content[subtitle]" value="<?= e($content->subtitle ?? '') ?>" placeholder="Ej: Estamos aquí para ayudarte">
    </div>
</div>

<div style="background: var(--bg-light); padding: 20px; border-radius: 8px; margin-bottom: 30px; border: 1px solid var(--border-color);">
    <h4 style="margin-bottom: 15px; color: var(--brand-navy);">Datos de la Empresa (Columna Izquierda)</h4>
    <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label>Dirección</label>
            <textarea name="content[address]" style="height: 80px;"><?= e($content->address ?? '') ?></textarea>
        </div>
        <div class="form-group">
            <label>Teléfono</label>
            <input type="text" name="content[phone]" value="<?= e($content->phone ?? '') ?>" placeholder="+56 9 1234 5678">
            <label style="margin-top: 10px;">Email de Contacto Público</label>
            <input type="text" name="content[email_public]" value="<?= e($content->email_public ?? '') ?>" placeholder="contacto@empresa.com">
        </div>
    </div>
</div>

<div style="background: #fff7ed; padding: 20px; border-radius: 8px; border: 1px solid #ffedd5;">
    <h4 style="margin-bottom: 15px; color: #9a3412;">Configuración del Formulario (Columna Derecha)</h4>
    <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label>Email que RECIBE los mensajes</label>
            <input type="email" name="content[email_recipient]" value="<?= e($content->email_recipient ?? '') ?>" placeholder="admin@tuempresa.com" required>
            <p style="font-size: 11px; color: var(--text-muted); margin-top: 5px;">A esta dirección llegarán los correos del formulario.</p>
        </div>
        <div class="form-group">
            <label>Asunto del Correo</label>
            <input type="text" name="content[email_subject]" value="<?= e($content->email_subject ?? 'Nuevo mensaje de contacto web') ?>">
        </div>
    </div>

    <div class="form-group" style="margin-top: 15px;">
        <label>Mensaje de Éxito</label>
        <input type="text" name="content[success_message]" value="<?= e($content->success_message ?? '¡Gracias! Tu mensaje ha sido enviado correctamente.') ?>">
    </div>
</div>

<div class="form-group" style="margin-top: 30px;">
    <label>Opciones Visuales</label>
    <div style="display: flex; gap: 20px;">
        <label style="font-weight: normal; cursor: pointer;">
            <input type="checkbox" name="settings[show_map]" value="1" <?php echo ($settings->show_map ?? false) ? 'checked' : ''; ?> style="width: auto; margin-right: 8px;"> 
            Mostrar mapa (Próximamente)
        </label>
        <label style="font-weight: normal; cursor: pointer;">
            <input type="checkbox" name="settings[dark_mode]" value="1" <?php echo ($settings->dark_mode ?? false) ? 'checked' : ''; ?> style="width: auto; margin-right: 8px;"> 
            Fondo Oscuro
        </label>
        <label style="font-weight: normal; cursor: pointer;">
            <input type="checkbox" name="settings[swap_columns]" value="1" <?php echo ($settings->swap_columns ?? false) ? 'checked' : ''; ?> style="width: auto; margin-right: 8px;"> 
            Intercambiar Columnas (Formulario a la izquierda)
        </label>
    </div>
</div>
