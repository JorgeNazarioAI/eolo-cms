<?php
/* Cards Grid Form */
$content = is_string($section->content_json) ? json_decode($section->content_json) : $section->content_json;
$settings = is_string($section->settings_json) ? json_decode($section->settings_json) : $section->settings_json;

$content = $content ?? (object)[];
$settings = $settings ?? (object)[];
$cards = (isset($content->cards) && is_array($content->cards)) ? $content->cards : [];
$sectionId = $section->id;
?>

<!-- Cards Grid Form -->
<div class="section-form-block">
    <div class="form-row-2">
        <div class="form-group">
            <label>Título de la Sección</label>
            <input type="text" name="content[title]" value="<?php echo htmlspecialchars($content->title ?? ''); ?>" placeholder="Ej: Nuestra Estrategia">
        </div>
        <div class="form-group">
            <label>Subtítulo de la Sección</label>
            <input type="text" name="content[subtitle]" value="<?php echo htmlspecialchars($content->subtitle ?? ''); ?>" placeholder="Ej: Pilares de gestión">
        </div>
    </div>

    <div style="background:var(--bg-light);border-radius:8px;padding:20px;margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
            <strong style="color:var(--text-main);">Tarjetas <small style="font-weight:normal;color:#888;">(Máximo 6 — se guarda solo si el título no está vacío)</small></strong>
        </div>

        <?php for ($i = 0; $i < 6; $i++):
            $card = $cards[$i] ?? (object)[];
        ?>
        <div class="card-item-block">
            <div class="card-item-header">
                <span class="card-index-badge">#<?php echo $i + 1; ?></span>
            </div>
            <div class="card-item-body">
                <div class="form-group">
                    <label style="font-size:12px;margin-bottom:4px;display:block;">Icono de la Tarjeta (Identificador)</label>
                    <input type="text" name="content[cards][<?php echo $i; ?>][icon]"
                           value="<?php echo htmlspecialchars($card->icon ?? ''); ?>"
                           placeholder="Ej: box, fa:solid:house" style="font-size:13px;padding:8px;border:1px solid var(--border-color);border-radius:4px;width:100%;">
                    <p style="font-size:11px;color:#888;margin-top:4px;">Introduce el nombre del icono del catálogo (ej. <code>box</code> para Lucide o <code>fa:solid:house</code> para Font Awesome).</p>
                </div>

                <div class="form-row-2" style="margin-top:10px;">
                    <div class="form-group">
                        <label>Título Tarjeta</label>
                        <input type="text" name="content[cards][<?php echo $i; ?>][title]"
                            value="<?php echo htmlspecialchars($card->title ?? ''); ?>" placeholder="Ej: Innovación">
                    </div>
                    <div class="form-group js-accent-wrap">
                        <label>Color de Acento</label>
                        <?php
                            $accentHex = preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string)($card->accent ?? ''))
                                ? $card->accent : '';
                        ?>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <select class="js-accent-mode" style="font-size:13px;padding:8px;border:1px solid var(--border-color);border-radius:4px;background:var(--white);">
                                <option value="global" <?= $accentHex === '' ? 'selected' : '' ?>>Color de la marca</option>
                                <option value="custom" <?= $accentHex !== '' ? 'selected' : '' ?>>Personalizado</option>
                            </select>
                            <input type="color" class="js-accent-picker"
                                value="<?= e($accentHex ?: '#d4752f') ?>"
                                style="height:38px;width:50px;padding:2px;border-radius:4px;border:1px solid #ccc;"
                                <?= $accentHex === '' ? 'hidden' : '' ?>>
                            <input type="hidden" name="content[cards][<?= (int)$i ?>][accent]" value="<?= e($accentHex) ?>" class="js-accent-value">
                        </div>
                        <p style="font-size:11px;color:#888;margin-top:4px;">"Color de la marca" hereda automáticamente el acento configurado en <strong>Identidad Visual</strong>.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label>Descripción / Texto</label>
                    <textarea name="content[cards][<?= (int)$i ?>][text]" style="height:60px;"><?= e($card->text ?? '') ?></textarea>
                </div>
            </div>
        </div>
        <?php endfor; ?>
    </div>

    <!-- CTA -->
    <div class="form-row-2">
        <div class="form-group">
            <label>Texto CTA Final <small class="u-muted">(Opcional)</small></label>
            <input type="text" name="content[cta_text]" value="<?php echo htmlspecialchars($content->cta_text ?? ''); ?>">
        </div>
        <div class="form-group">
            <label>URL CTA Final</label>
            <input type="text" name="content[cta_url]" value="<?php echo htmlspecialchars($content->cta_url ?? ''); ?>">
        </div>
    </div>

    <?php $align = $settings->alignment ?? 'center'; $btnStyle = $settings->button_style ?? 'solid'; ?>
    <div class="form-row-2">
        <div class="form-group">
            <label>Alineación del encabezado y CTA</label>
            <select name="settings[alignment]" class="input">
                <option value="left"   <?= $align === 'left'   ? 'selected' : '' ?>>Izquierda</option>
                <option value="center" <?= $align === 'center' ? 'selected' : '' ?>>Centro</option>
                <option value="right"  <?= $align === 'right'  ? 'selected' : '' ?>>Derecha</option>
            </select>
        </div>
        <div class="form-group">
            <label>Estilo del CTA final</label>
            <select name="settings[button_style]" class="input">
                <option value="solid"   <?= $btnStyle === 'solid'   ? 'selected' : '' ?>>Sólido</option>
                <option value="outline" <?= $btnStyle === 'outline' ? 'selected' : '' ?>>Outline</option>
                <option value="arrow"   <?= $btnStyle === 'arrow'   ? 'selected' : '' ?>>Flecha (link →)</option>
            </select>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
// Accent toggle (global ⇄ custom). Guarded so multiple cards_grid sections
// on one page only bind the handler once.
(function () {
    if (window.__cgAccentToggleInit) return;
    window.__cgAccentToggleInit = true;
    document.addEventListener('change', function (e) {
        var sel = e.target;
        if (!sel.classList || !sel.classList.contains('js-accent-mode')) return;
        var wrap   = sel.closest('.js-accent-wrap');
        var picker = wrap && wrap.querySelector('.js-accent-picker');
        var hidden = wrap && wrap.querySelector('.js-accent-value');
        if (!picker || !hidden) return;
        if (sel.value === 'global') { picker.hidden = true;  hidden.value = ''; }
        else                        { picker.hidden = false; hidden.value = picker.value || '#d4752f'; }
    });
    document.addEventListener('input', function (e) {
        var p = e.target;
        if (!p.classList || !p.classList.contains('js-accent-picker')) return;
        var wrap = p.closest('.js-accent-wrap');
        var hidden = wrap && wrap.querySelector('.js-accent-value');
        if (hidden) hidden.value = p.value;
    });
})();
</script>

<?php require APPROOT . '/app/Views/admin/pages/sections/_animations_settings.php'; ?>