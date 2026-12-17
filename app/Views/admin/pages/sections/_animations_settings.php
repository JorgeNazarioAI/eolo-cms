<?php $settings = $settings ?? (object)[]; ?>
<!-- Section Height and Spacing Settings Partial -->
<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin-top: 30px;">
    <h4 style="margin-bottom: 15px; display: flex; align-items: center; gap: 8px; color: var(--brand-navy);">
        <i data-lucide="move-vertical" style="width: 18px;"></i> Altura y Espaciado (Relleno)
    </h4>
    <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
        <div class="form-group" style="margin-bottom:0;">
            <label>Relleno Superior (Padding Top)</label>
            <select name="settings[padding_top]">
                <option value="" <?php echo (($settings->padding_top ?? '') == '') ? 'selected' : ''; ?>>Por defecto (120px)</option>
                <option value="none" <?php echo (($settings->padding_top ?? '') == 'none') ? 'selected' : ''; ?>>Ninguno (0px)</option>
                <option value="small" <?php echo (($settings->padding_top ?? '') == 'small') ? 'selected' : ''; ?>>Pequeño (40px)</option>
                <option value="medium" <?php echo (($settings->padding_top ?? '') == 'medium') ? 'selected' : ''; ?>>Mediano (80px)</option>
                <option value="large" <?php echo (($settings->padding_top ?? '') == 'large') ? 'selected' : ''; ?>>Grande (120px)</option>
            </select>
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label>Relleno Inferior (Padding Bottom)</label>
            <select name="settings[padding_bottom]">
                <option value="" <?php echo (($settings->padding_bottom ?? '') == '') ? 'selected' : ''; ?>>Por defecto (120px)</option>
                <option value="none" <?php echo (($settings->padding_bottom ?? '') == 'none') ? 'selected' : ''; ?>>Ninguno (0px)</option>
                <option value="small" <?php echo (($settings->padding_bottom ?? '') == 'small') ? 'selected' : ''; ?>>Pequeño (40px)</option>
                <option value="medium" <?php echo (($settings->padding_bottom ?? '') == 'medium') ? 'selected' : ''; ?>>Mediano (80px)</option>
                <option value="large" <?php echo (($settings->padding_bottom ?? '') == 'large') ? 'selected' : ''; ?>>Grande (120px)</option>
            </select>
        </div>
    </div>
</div>

<!-- Section Background Settings Partial -->
<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin-top: 30px;">
    <h4 style="margin-bottom: 15px; display: flex; align-items: center; gap: 8px; color: var(--brand-navy);">
        <i data-lucide="palette" style="width: 18px;"></i> Color de Fondo
    </h4>
    <div class="form-group" style="margin-bottom:0;">
        <label>Color (Hex, RGB o Nombre)</label>
        <div style="display: flex; align-items: center; gap: 10px;">
            <input type="color" 
                   value="<?php echo !empty($settings->background_color) ? $settings->background_color : '#ffffff'; ?>" 
                   style="width: 50px; height: 38px; padding: 0; border: 1px solid #ccc; border-radius: 4px; cursor: pointer;"
                   oninput="this.nextElementSibling.value = this.value">
            <input type="text" name="settings[background_color]" value="<?php echo $settings->background_color ?? ''; ?>" 
                   placeholder="Ej: #ffffff, transparent, var(--bg-light)" 
                   style="flex-grow: 1; padding: 8px 12px; border: 1px solid #ccc; border-radius: 4px;"
                   oninput="if(this.value.match(/^#[0-9a-f]{6}$/i)) this.previousElementSibling.value = this.value;">
            <button type="button" class="btn btn-outline" style="padding: 8px 12px; font-size: 13px;" 
                    onclick="this.previousElementSibling.value=''; this.previousElementSibling.previousElementSibling.value='#ffffff';">Borrar</button>
        </div>
        <p style="font-size: 11px; color: #666; margin-top: 5px;">Selecciona el color de fondo para esta sección. Si lo dejas vacío, usará el fondo por defecto.</p>
    </div>
</div>

<!-- Section Animations Settings Partial -->
<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin-top: 30px;">
    <h4 style="margin-bottom: 15px; display: flex; align-items: center; gap: 8px; color: var(--brand-navy);">
        <i data-lucide="sparkles" style="width: 18px;"></i> Animaciones de Entrada
    </h4>
    <div class="form-grid"
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;">
        <div class="form-group" style="margin-bottom:0;">
            <label>Tipo</label>
            <select name="settings[animation][type]">
                <option value="none" <?php echo (($settings->animation->type ?? '') == 'none') ? 'selected' : '';
                    ?>>Ninguna</option>
                <option value="fade" <?php echo (($settings->animation->type ?? '') == 'fade') ? 'selected' : '';
                    ?>>Fade In</option>
                <option value="slideUp" <?php echo (($settings->animation->type ?? '') == 'slideUp') ? 'selected' : '';
                    ?>>Slide Up</option>
                <option value="slideLeft" <?php echo (($settings->animation->type ?? '') == 'slideLeft') ? 'selected' :
                    ''; ?>>Slide Left</option>
                <option value="zoom" <?php echo (($settings->animation->type ?? '') == 'zoom') ? 'selected' : '';
                    ?>>Zoom In</option>
            </select>
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label>Duración (ms)</label>
            <input type="number" name="settings[animation][duration_ms]"
                value="<?php echo $settings->animation->duration_ms ?? 800; ?>" step="100" min="0">
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label>Retraso (ms)</label>
            <input type="number" name="settings[animation][delay_ms]"
                value="<?php echo $settings->animation->delay_ms ?? 0; ?>" step="100" min="0">
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label>Repetir</label>
            <select name="settings[animation][once]">
                <option value="1" <?php echo (($settings->animation->once ?? true)) ? 'selected' : ''; ?>>Sólo una vez
                </option>
                <option value="0" <?php echo (!($settings->animation->once ?? true)) ? 'selected' : ''; ?>>Cada vez
                </option>
            </select>
        </div>
    </div>
</div>