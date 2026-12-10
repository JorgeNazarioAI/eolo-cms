<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header u-mb-20">
    <h1><?php echo htmlspecialchars($title); ?></h1>
    <p style="color: var(--text-muted); margin-top: 5px;">Elige cómo se presentarán los artículos en tu sitio web público.</p>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <i data-lucide="check-circle" style="width: 18px; vertical-align: middle;"></i> Diseño actualizado correctamente.
    </div>
<?php endif; ?>

<form action="<?php echo URLROOT; ?>/admin/blog/design/save" method="POST">
    <?= csrf_field() ?>
    <div class="card" style="padding: 20px; border-top: 4px solid var(--brand-orange);">
        <h3 style="margin-top: 0; margin-bottom: 20px;">Estructura (Layout) del Blog</h3>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
            
            <!-- Grid Option -->
            <label style="cursor: pointer;">
                <input type="radio" name="layout" value="grid" <?php echo ($blogSettings->layout === 'grid') ? 'checked' : ''; ?> style="display: none;">
                <div style="border: 2px solid <?php echo ($blogSettings->layout === 'grid') ? 'var(--brand-orange)' : 'var(--border-color)'; ?>; border-radius: 8px; padding: 20px; text-align: center; transition: all 0.2s;" class="layout-card">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px; opacity: 0.7;">
                        <div style="height: 60px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 60px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 60px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 60px; background: #cbd5e1; border-radius: 4px;"></div>
                    </div>
                    <strong style="display: block; color: var(--text-main); font-size: 16px; margin-bottom: 5px;">Grid Clásico</strong>
                    <span style="font-size: 13px; color: var(--text-muted);">Cuadrícula de tarjetas. Ideal para cualquier tipo de blog.</span>
                </div>
            </label>

            <!-- List Option -->
            <label style="cursor: pointer;">
                <input type="radio" name="layout" value="list" <?php echo ($blogSettings->layout === 'list') ? 'checked' : ''; ?> style="display: none;">
                <div style="border: 2px solid <?php echo ($blogSettings->layout === 'list') ? 'var(--brand-orange)' : 'var(--border-color)'; ?>; border-radius: 8px; padding: 20px; text-align: center; transition: all 0.2s;" class="layout-card">
                    <div style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 15px; opacity: 0.7;">
                        <div style="display: flex; gap: 10px;"><div style="width: 40px; height: 30px; background: #cbd5e1; border-radius: 4px;"></div><div style="flex: 1; height: 30px; background: var(--bg-light); border-radius: 4px;"></div></div>
                        <div style="display: flex; gap: 10px;"><div style="width: 40px; height: 30px; background: #cbd5e1; border-radius: 4px;"></div><div style="flex: 1; height: 30px; background: var(--bg-light); border-radius: 4px;"></div></div>
                        <div style="display: flex; gap: 10px;"><div style="width: 40px; height: 30px; background: #cbd5e1; border-radius: 4px;"></div><div style="flex: 1; height: 30px; background: var(--bg-light); border-radius: 4px;"></div></div>
                    </div>
                    <strong style="display: block; color: var(--text-main); font-size: 16px; margin-bottom: 5px;">Lista Moderna</strong>
                    <span style="font-size: 13px; color: var(--text-muted);">Imagen a la izquierda, texto a la derecha. Estilo noticias.</span>
                </div>
            </label>

            <!-- Masonry Option -->
            <label style="cursor: pointer;">
                <input type="radio" name="layout" value="masonry" <?php echo ($blogSettings->layout === 'masonry') ? 'checked' : ''; ?> style="display: none;">
                <div style="border: 2px solid <?php echo ($blogSettings->layout === 'masonry') ? 'var(--brand-orange)' : 'var(--border-color)'; ?>; border-radius: 8px; padding: 20px; text-align: center; transition: all 0.2s;" class="layout-card">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 15px; opacity: 0.7; align-items: start;">
                        <div style="height: 80px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 40px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 50px; background: #cbd5e1; border-radius: 4px;"></div>
                        <div style="height: 90px; background: #cbd5e1; border-radius: 4px;"></div>
                    </div>
                    <strong style="display: block; color: var(--text-main); font-size: 16px; margin-bottom: 5px;">Muro Masonry</strong>
                    <span style="font-size: 13px; color: var(--text-muted);">Tarjetas encajadas dinámicamente tipo Pinterest.</span>
                </div>
            </label>

        </div>

        <button type="submit" class="btn btn-primary" style="padding: 12px 30px; font-size: 15px;">
            <i data-lucide="save" class="u-icon-18"></i> Guardar Diseño
        </button>
    </div>
</form>

<script nonce="<?= csp_nonce() ?>">
    // JS para actualizar visualmente la tarjeta seleccionada
    document.querySelectorAll('input[name="layout"]').forEach(radio => {
        radio.addEventListener('change', function() {
            document.querySelectorAll('.layout-card').forEach(card => {
                card.style.borderColor = '#e2e8f0';
            });
            if(this.checked) {
                this.nextElementSibling.style.borderColor = 'var(--brand-orange)';
            }
        });
    });
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
