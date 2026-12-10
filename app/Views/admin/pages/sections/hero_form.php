<!-- Hero Form -->
<?php
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

// Default values if empty
$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
?>
<div class="card-inner"
    style="background: var(--white); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color); margin-bottom: 20px;">
    <h5
        style="margin-bottom: 15px; color: var(--brand-navy); font-size: 14px; text-transform: uppercase; letter-spacing: 1px;">
        Configuración Visual</h5>
    
    <?php $bgType = $settings->background_type ?? 'image';
          if (!in_array($bgType, ['image','video','youtube','vimeo'], true)) $bgType = 'image';
          $sid = (int) ($section->id ?? 0);
          $videos = $videos ?? []; ?>
    <div class="form-group">
        <label>Tipo de Fondo</label>
        <select name="settings[background_type]" class="input js-bg-type" data-sid="<?= $sid ?>">
            <option value="image"   <?= $bgType === 'image'   ? 'selected' : '' ?>>Imagen de Fondo</option>
            <option value="video"   <?= $bgType === 'video'   ? 'selected' : '' ?>>Video Local (Servidor)</option>
            <option value="youtube" <?= $bgType === 'youtube' ? 'selected' : '' ?>>Video de YouTube</option>
            <option value="vimeo"   <?= $bgType === 'vimeo'   ? 'selected' : '' ?>>Video de Vimeo</option>
        </select>
        <small style="color: #888; font-size: 12px;">Los videos se reproducen <strong>silenciados y en bucle</strong> automáticamente (requisito de los navegadores para autoplay).</small>
    </div>

    <div class="form-group bg-field bg-field-image-<?= $sid ?>" <?= $bgType === 'image' ? '' : 'hidden' ?>>
        <label>Imagen de Fondo <small style="color: var(--text-muted); font-weight: normal;">(Rec: 1920×1080px)</small></label>
        <div style="display: flex; gap: 15px; align-items: flex-start;">
            <div id="hero-preview" style="width: 120px; height: 80px; border: 1px solid var(--border-color); border-radius: 4px; background: #eee; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                <span style="color: #999; font-size: 10px;">Sin imagen</span>
            </div>
            <select name="content[background_media_id]" class="input" id="hero-media-select" style="flex-grow: 1;">
                <option value="">Seleccionar del Media Library...</option>
                <?php foreach ($media as $item): ?>
                <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>" <?php echo (($content->background_media_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                    <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-group bg-field bg-field-video-<?= $sid ?>" <?= $bgType === 'video' ? '' : 'hidden' ?>>
        <label>Video del Servidor <small style="color:var(--text-muted);font-weight:normal;">(MP4/WebM, &lt; 20MB)</small></label>
        <div style="display: flex; gap: 15px; align-items: flex-start;">
            <div id="hero-video-preview-<?= $sid ?>" style="width: 120px; height: 80px; border: 1px solid var(--border-color); border-radius: 4px; background: #000; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                <span style="color: #999; font-size: 10px;">Sin video</span>
            </div>
            <select name="content[background_video_id]" class="input media-picker" data-target="hero-video-preview-<?= $sid ?>" data-kind="video" style="flex-grow: 1;">
                <option value="">Seleccionar video de la biblioteca...</option>
                <?php foreach ($videos as $item): ?>
                <option value="<?= (int)$item->id ?>" data-url="<?= e($item->url) ?>" <?php echo (($content->background_video_id ?? '') == $item->id) ? 'selected' : ''; ?>>
                    <?= e(!empty($item->title) ? $item->title : basename($item->url)) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-group bg-field bg-field-youtube-<?= $sid ?>" <?= $bgType === 'youtube' ? '' : 'hidden' ?>>
        <label>URL o ID de YouTube</label>
        <input type="text" name="content[background_youtube_url]" class="input"
               value="<?= e($content->background_youtube_url ?? '') ?>"
               placeholder="https://www.youtube.com/watch?v=… o dQw4w9WgXcQ">
        <small style="color: #888; font-size: 12px;">
            Se acepta URL completa, formato corto <code>youtu.be/…</code>, URL de <em>embed</em>, <em>Shorts</em> o el ID de 11 caracteres directo.
            Se reproduce silenciado, en bucle y con la UI minimizada.
        </small>
        <div style="background: #ecfdf5; border-left: 3px solid #10b981; padding: 10px 14px; border-radius: 6px; margin-top: 10px; font-size: 12px; color: #065f46; line-height: 1.55;">
            <strong>Modo background limpio</strong>: aplicamos las técnicas de SliderRevolution
            (loop manual sin <code>playlist=</code>, auto-resume en pausa, <code>youtube-nocookie</code>, <code>disablekb=1</code>, <code>scale(1.35)</code>).
            Avatar, logo y track buttons (<code>|◀ ▶|</code>) ya no se muestran. Si tu navegador entra en estado pausado, el
            JavaScript lo reanuda automáticamente para que la UI central (<code>||</code>) tampoco persista.
            Como respaldo, <em>Video de Vimeo</em> con <code>background=1</code> ofrece la misma limpieza garantizada por la API oficial del proveedor.
        </div>
    </div>

    <div class="form-group bg-field bg-field-vimeo-<?= $sid ?>" <?= $bgType === 'vimeo' ? '' : 'hidden' ?>>
        <label>URL o ID de Vimeo</label>
        <input type="text" name="content[background_vimeo_url]" class="input"
               value="<?= e($content->background_vimeo_url ?? '') ?>"
               placeholder="https://vimeo.com/76979871 o 76979871">
        <small style="color: #888; font-size: 12px;">
            Acepta URLs públicas (<code>vimeo.com/12345678</code>), privadas con hash (<code>vimeo.com/12345678/abc1234</code>),
            URLs del player o el ID numérico. Se usa el modo <em>background</em> de Vimeo: sin controles, silenciado, en bucle.
        </small>
    </div>

    <script nonce="<?= csp_nonce() ?>">
        document.addEventListener('DOMContentLoaded', function() {
            const select  = document.getElementById('hero-media-select');
            const preview = document.getElementById('hero-preview');
            const urlRoot = "<?php echo URLROOT; ?>";
            function updatePreview() {
                const opt = select.options[select.selectedIndex];
                const url = opt && opt.getAttribute('data-url');
                preview.innerHTML = url
                    ? `<img src="${urlRoot}${url}" style="width: 100%; height: 100%; object-fit: cover;">`
                    : '<span style="color: #999; font-size: 10px;">Sin imagen</span>';
            }
            if (select) { select.addEventListener('change', updatePreview); updatePreview(); }

            // Background-type toggle: only show the field group that matches.
            const sid = <?= $sid ?>;
            const sel = document.querySelector('.js-bg-type[data-sid="' + sid + '"]');
            if (sel) {
                function refreshBg() {
                    ['image','video','youtube','vimeo'].forEach(function (t) {
                        const box = document.querySelector('.bg-field-' + t + '-' + sid);
                        if (box) box.hidden = (sel.value !== t);
                    });
                }
                sel.addEventListener('change', refreshBg);
                refreshBg();
            }
        });
    </script>

    <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 15px;">
        <div class="form-group">
            <label>Opacidad del Overlay (0.0 a 1.0)</label>
            <input type="number" step="0.1" min="0" max="1" name="settings[overlay_opacity]"
                value="<?= e((string)($settings->overlay_opacity ?? 0.5)) ?>">
        </div>
        <div class="form-group">
            <label>Intensidad del Desenfoque (Blur px)</label>
            <input type="number" step="1" min="0" max="20" name="settings[blur_px]"
                value="<?= (int)($settings->blur_px ?? 0) ?>">
        </div>
    </div>

    <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 15px;">
        <div class="form-group">
            <label>Alineación del Contenido</label>
            <select name="settings[alignment]" class="input">
                <option value="left" <?php echo (($settings->alignment ?? '') == 'left') ? 'selected' : ''; ?>>Izquierda</option>
                <option value="center" <?php echo (($settings->alignment ?? '') == 'center') ? 'selected' : ''; ?>>Centro</option>
                <option value="right" <?php echo (($settings->alignment ?? '') == 'right') ? 'selected' : ''; ?>>Derecha</option>
            </select>
        </div>
        <div class="form-group">
            <label>Alineación Vertical</label>
            <select name="settings[valign]" class="input">
                <option value="top" <?php echo (($settings->valign ?? 'center') == 'top') ? 'selected' : ''; ?>>Arriba</option>
                <option value="center" <?php echo (($settings->valign ?? 'center') == 'center') ? 'selected' : ''; ?>>Centro</option>
                <option value="bottom" <?php echo (($settings->valign ?? 'center') == 'bottom') ? 'selected' : ''; ?>>Abajo</option>
            </select>
            <?php $voffset = (int) ($settings->valign_offset ?? 0); ?>
            <div style="margin-top: 10px;">
                <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                    <small style="color:var(--text-muted);font-size:12px;">Desplazamiento fino</small>
                    <small class="js-voffset-val" style="font-weight:700;color:var(--brand-navy);font-size:12px;"><?= $voffset ?>vh</small>
                </div>
                <input type="range" name="settings[valign_offset]" min="-40" max="40" step="1"
                       value="<?= $voffset ?>" style="width:100%;accent-color:var(--brand-orange);cursor:pointer;"
                       oninput="this.closest('.form-group').querySelector('.js-voffset-val').textContent = this.value + 'vh';">
            </div>
        </div>
        <div class="form-group">
            <label>Altura Mínima (Ej: 100vh, 600px)</label>
            <input type="text" name="settings[min_height]" value="<?= e($settings->min_height ?? '100vh') ?>">
        </div>
    </div>
</div>

<div class="card-inner" style="background: var(--white); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color);">
    <h5
        style="margin-bottom: 15px; color: var(--brand-navy); font-size: 14px; text-transform: uppercase; letter-spacing: 1px;">
        Contenido de Texto</h5>

    <div class="form-group">
        <label>Título Principal (H1)</label>
        <input type="text" name="content[h1]" value="<?= e($content->h1 ?? '') ?>" required
            placeholder="Ej: EOLO WEB">
    </div>

    <div class="form-group">
        <label>Subtítulo / Lead Text</label>
        <textarea name="content[subtitle]" style="height: 100px;"
            placeholder="Descripción corta debajo del título..."><?= e($content->subtitle ?? '') ?></textarea>
    </div>

    <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label>Texto Botón (CTA)</label>
            <input type="text" name="content[cta_text]" value="<?= e($content->cta_text ?? '') ?>"
                placeholder="Ej: Conoce Más">
        </div>
        <div class="form-group">
            <label>Enlace Botón (URL)</label>
            <input type="text" name="content[cta_url]" value="<?= e($content->cta_url ?? '') ?>"
                placeholder="Ej: /nosotros">
        </div>
    </div>
</div>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>