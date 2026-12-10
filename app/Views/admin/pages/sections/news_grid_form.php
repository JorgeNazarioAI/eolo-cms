<?php
/* News Grid Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
$items = (isset($content->items) && is_array($content->items)) ? $content->items : [];
$sectionId = $section->id;
?>

<!-- Blog Posts Form (formerly News Grid) -->
<div class="section-form-block">
    <div class="form-group">
        <label>Título de la Sección del Blog</label>
        <input type="text" name="content[title]" value="<?php echo htmlspecialchars($content->title ?? ''); ?>" placeholder="Ej: Últimas del Blog">
    </div>

    <input type="hidden" name="settings[source]" value="blog">

    <div class="form-group">
        <label>Número de Artículos a Mostrar</label>
        <input type="number" name="settings[limit]" value="<?php echo $settings->limit ?? 3; ?>" min="1" max="6">
        <p style="font-size:11px;color:#999;margin-top:4px;">Número de notas recientes del blog a listar automáticamente.</p>
    </div>
</div>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>