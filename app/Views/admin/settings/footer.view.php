<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Configuración del Footer</h1>
    <div style="display: flex; gap: 10px;">
        <a href="<?php echo URLROOT; ?>/admin" class="btn btn-outline">Volver</a>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
<div
    style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 25px; display: flex; align-items: center; gap: 10px;">
    <i data-lucide="check-circle"></i> Configuración guardada correctamente.
</div>
<?php
endif; ?>

<?php if (isset($_GET['error'])): ?>
<div
    style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; margin-bottom: 25px; display: flex; align-items: center; gap: 10px;">
    <i data-lucide="alert-circle"></i> Error al guardar la configuración. Revisa los logs.
</div>
<?php
endif; ?>

<div class="card">
    <form action="<?php echo URLROOT; ?>/admin/settings/footer/update" method="POST">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px;">
            <!-- Información de la Empresa -->
            <div>
                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i data-lucide="info" style="width: 20px;"></i> Información General
                </h3>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="company_text">Texto de la Empresa</label>
                    <textarea name="company_text" id="company_text"
                        style="width: 100%; height: 80px; padding: 12px; border: 1px solid #ddd; border-radius: 6px;"><?= e($footer->company_text) ?></textarea>
                    <p style="font-size: 12px; color: #666; margin-top: 5px;">Aparece debajo del logo en el footer.</p>
                </div>

                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px; margin-top: 30px;">
                    <i data-lucide="phone" style="width: 20px;"></i> Información de Contacto
                </h3>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" value="<?= e($footer->contact->email ?? '') ?>"
                        placeholder="info@ejemplo.com" class="input">
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="phone">Teléfono</label>
                    <input type="text" name="phone" id="phone" value="<?= e($footer->contact->phone ?? '') ?>"
                        placeholder="+58 (212) 000-0000" class="input">
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="address">Dirección / Ubicación</label>
                    <input type="text" name="address" id="address"
                        value="<?= e($footer->contact->address ?? '') ?>" placeholder="Caracas, Venezuela"
                        class="input">
                </div>
            </div>

            <!-- Redes Sociales -->
            <div>
                <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i data-lucide="share-2" style="width: 20px;"></i> Redes Sociales
                </h3>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="facebook" style="width: 16px; color: #1877F2;"></i> Facebook URL
                    </label>
                    <input type="url" name="facebook" value="<?= e($footer->social->facebook ?? '') ?>"
                        placeholder="https://facebook.com/..." class="input">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="youtube" style="width: 16px; color: #FF0000;"></i> YouTube URL
                    </label>
                    <input type="url" name="youtube" value="<?= e($footer->social->youtube ?? '') ?>"
                        placeholder="https://youtube.com/..." class="input">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="instagram" style="width: 16px; color: #E4405F;"></i> Instagram URL
                    </label>
                    <input type="url" name="instagram" value="<?= e($footer->social->instagram ?? '') ?>"
                        placeholder="https://instagram.com/..." class="input">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="linkedin" style="width: 16px; color: #0A66C2;"></i> LinkedIn URL
                    </label>
                    <input type="url" name="linkedin" value="<?= e($footer->social->linkedin ?? '') ?>"
                        placeholder="https://linkedin.com/..." class="input">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="twitter" style="width: 16px; color: #000000;"></i> X (Twitter) URL
                    </label>
                    <input type="url" name="x" value="<?= e($footer->social->x ?? '') ?>"
                        placeholder="https://x.com/..." class="input">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="music-2" style="width: 16px; color: #000000;"></i> TikTok URL
                    </label>
                    <input type="url" name="tiktok" value="<?= e($footer->social->tiktok ?? '') ?>"
                        placeholder="https://tiktok.com/@..." class="input">
                </div>
            </div>
        </div>

        <div
            style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 40px; padding-top: 40px; border-top: 2px solid #f0f0f0;">
            <!-- Columna 1 -->
            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 25px;">
                    <h3 style="display: flex; align-items: center; gap: 10px; margin: 0; color: var(--brand-navy);">
                        <i data-lucide="columns" style="width: 20px; color: var(--brand-orange);"></i> Column 1
                    </h3>
                </div>

                <div class="form-group" style="margin-bottom: 25px;">
                    <label
                        style="font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;">Título
                        de Columna</label>
                    <input type="text" name="col1_title" id="col1_title"
                        value="<?= e($footer->sections->column1->title ?? 'Empresa') ?>"
                        class="input input-premium">
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px;">
                    <label style="font-weight: 700; color: var(--brand-navy); font-size: 0.9rem;">Enlaces de
                        Navegación</label>
                    <button type="button" class="btn btn-sm btn-outline" style="border-radius: 20px;"
                        onclick="addLinkRow('col1')">
                        <i data-lucide="plus" style="width: 14px;"></i> Nuevo
                    </button>
                </div>

                <div id="col1-links-container" class="links-list">
                    <?php
$links1 = $footer->sections->column1->links ?? [];
foreach ($links1 as $link):
    $link = (object)$link;
?>
                    <div class="link-item animate-in">
                        <div class="link-drag">
                            <i data-lucide="grip-vertical" style="width: 16px; color: #ccc;"></i>
                        </div>
                        <div class="link-inputs">
                            <input type="text" name="col1_text[]" value="<?= e($link->text ?? '') ?>"
                                placeholder="Texto del enlace" class="input">
                            <input type="text" name="col1_url[]" value="<?= e($link->url ?? '') ?>"
                                placeholder="URL o Ruta" class="input">
                        </div>
                        <button type="button" class="btn-remove-premium" onclick="this.closest('.link-item').remove()"
                            title="Eliminar enlace">
                            <i data-lucide="trash-2" style="width: 16px;"></i>
                        </button>
                    </div>
                    <?php
endforeach; ?>
                </div>
            </div>

            <!-- Columna 2 -->
            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 25px;">
                    <h3 style="display: flex; align-items: center; gap: 10px; margin: 0; color: var(--brand-navy);">
                        <i data-lucide="columns" style="width: 20px; color: var(--brand-orange);"></i> Column 2
                    </h3>
                </div>

                <div class="form-group" style="margin-bottom: 25px;">
                    <label
                        style="font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;">Título
                        de Columna</label>
                    <input type="text" name="col2_title" id="col2_title"
                        value="<?= e($footer->sections->column2->title ?? 'Soporte') ?>"
                        class="input input-premium">
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px;">
                    <label style="font-weight: 700; color: var(--brand-navy); font-size: 0.9rem;">Enlaces de
                        Navegación</label>
                    <button type="button" class="btn btn-sm btn-outline" style="border-radius: 20px;"
                        onclick="addLinkRow('col2')">
                        <i data-lucide="plus" style="width: 14px;"></i> Nuevo
                    </button>
                </div>

                <div id="col2-links-container" class="links-list">
                    <?php
$links2 = $footer->sections->column2->links ?? [];
foreach ($links2 as $link):
    $link = (object)$link;
?>
                    <div class="link-item animate-in">
                        <div class="link-drag">
                            <i data-lucide="grip-vertical" style="width: 16px; color: #ccc;"></i>
                        </div>
                        <div class="link-inputs">
                            <input type="text" name="col2_text[]" value="<?= e($link->text ?? '') ?>"
                                placeholder="Texto del enlace" class="input">
                            <input type="text" name="col2_url[]" value="<?= e($link->url ?? '') ?>"
                                placeholder="URL o Ruta" class="input">
                        </div>
                        <button type="button" class="btn-remove-premium" onclick="this.closest('.link-item').remove()"
                            title="Eliminar enlace">
                            <i data-lucide="trash-2" style="width: 16px;"></i>
                        </button>
                    </div>
                    <?php
endforeach; ?>
                </div>
            </div>
        </div>

        <div
            style="margin-top: 50px; padding: 25px; background: #fafafa; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #eee;">
            <p style="margin: 0; color: #666; font-size: 14px;">
                <i data-lucide="info" style="width: 16px; vertical-align: middle; margin-right: 5px;"></i>
                Los cambios se reflejarán inmediatamente en el sitio web al guardar.
            </p>
            <button type="submit" class="btn btn-primary"
                style="height: 50px; padding: 0 40px; font-size: 16px; box-shadow: 0 4px 12px rgba(212, 117, 47, 0.3);">
                <i data-lucide="save"></i> Guardar Todo
            </button>
        </div>
    </form>
</div>

<style nonce="<?= csp_nonce() ?>">
    .input {
        width: 100%;
        padding: 12px 16px;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        font-size: 14px;
        transition: all 0.2s ease;
        background: #fff;
    }

    .input:focus {
        outline: none;
        border-color: var(--brand-orange);
        box-shadow: 0 0 0 3px rgba(212, 117, 47, 0.1);
    }

    .input-premium {
        font-weight: 600;
        color: var(--brand-navy);
        background: #fcfcfc;
    }

    /* Links Editor Styling */
    .links-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .link-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 15px;
        background: #fff;
        border: 1px solid #eee;
        border-radius: 10px;
        transition: all 0.3s ease;
    }

    .link-item:hover {
        border-color: #ddd;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        transform: translateY(-1px);
    }

    .link-drag {
        cursor: grab;
    }

    .link-inputs {
        flex: 1;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .btn-remove-premium {
        background: #fff;
        color: #ff4d4d;
        border: 1px solid #ffebeb;
        width: 38px;
        height: 38px;
        border-radius: 8px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
    }

    .btn-remove-premium:hover {
        background: #fff5f5;
        color: #e60000;
        border-color: #ffc2c2;
    }

    .btn-sm {
        padding: 6px 14px;
        font-size: 12px;
    }

    .btn-outline {
        background: white;
        border: 1px solid #ddd;
        color: #555;
    }

    .btn-outline:hover {
        background: #f8f8f8;
        border-color: #ccc;
    }

    .animate-in {
        animation: fadeIn 0.3s ease-out;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(5px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .sortable-ghost {
        opacity: 0.4;
        background: #f8f9fa;
        border: 2px dashed var(--brand-orange);
    }
</style>

<!-- ScrollableJS for Drag and Drop -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>


<script nonce="<?= csp_nonce() ?>">
    function addLinkRow(col) {
        const container = document.getElementById(`${col}-links-container`);
        const item = document.createElement('div');
        item.className = 'link-item animate-in';

        item.innerHTML = `
            <div class="link-drag">
                <i data-lucide="grip-vertical" style="width: 16px; color: #ccc;"></i>
            </div>
            <div class="link-inputs">
                <input type="text" name="${col}_text[]" placeholder="Texto del enlace" class="input">
                <input type="text" name="${col}_url[]" placeholder="URL o Ruta" class="input">
            </div>
            <button type="button" class="btn-remove-premium" onclick="this.closest('.link-item').remove()" title="Eliminar enlace">
                <i data-lucide="trash-2" style="width: 16px;"></i>
            </button>
        `;

        container.appendChild(item);
        lucide.createIcons();
    }

    // Initialize Drag and Drop
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Sortable !== 'undefined') {
            new Sortable(document.getElementById('col1-links-container'), {
                animation: 150,
                handle: '.link-drag',
                ghostClass: 'sortable-ghost',
                forceFallback: true // Better compatibility
            });
            new Sortable(document.getElementById('col2-links-container'), {
                animation: 150,
                handle: '.link-drag',
                ghostClass: 'sortable-ghost',
                forceFallback: true
            });
        }
    });
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>