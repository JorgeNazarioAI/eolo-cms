<!-- Rich Content Form -->
<?php
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
?>
<div class="form-group">
    <label>Contenido Libre (HTML/Markdown)</label>
    <p style="font-size: 11px; color: #999; margin-bottom: 5px;">Este campo permite insertar scripts, iframes o texto
        enriquecido directo.</p>
    <textarea name="content[html]"
        style="height: 300px; font-family: monospace; font-size: 14px; background: #222; color: #fff; line-height: 1.5; padding: 15px; border-radius: 4px; border: none; outline: none; resize: vertical;"><?= e($content->html ?? '') ?></textarea>
</div>

<div class="form-group">
    <label>Clase CSS Personalizada</label>
    <input type="text" name="settings[custom_class]" value="<?= e($settings->custom_class ?? '') ?>"
        placeholder="Ej: custom-section dark-mode">
</div>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>