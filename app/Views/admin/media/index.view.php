<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <div>
        <h1><?= e($data['title']) ?></h1>
        <p style="color: var(--text-muted); font-size: 14px;">Administra imágenes, videos y documentos para tu sitio.</p>
    </div>
    <div style="display: flex; gap: 10px;">
        <button id="showFolderBtn" class="btn btn-outline" style="border-color: var(--text-main); color: var(--text-main);">+ Nueva Carpeta</button>
        <button id="showUploadBtn" class="btn btn-primary" style="background: var(--brand-orange);">+ Subir Archivo</button>
    </div>
</div>

<!-- Folder Form (Hidden by default) -->
<div id="folderSection" class="card" style="display: none; margin-bottom: 20px; border-left: 5px solid var(--brand-navy);">
    <form action="<?php echo URLROOT; ?>/admin/media/createFolder" method="POST" style="display: flex; gap: 15px; align-items: flex-end;">
        <?= csrf_field() ?>
        <div class="form-group" style="flex: 1; margin: 0 !important;">
            <label>Nombre de la Carpeta</label>
            <input type="text" name="name" placeholder="Ej: Productos, Eventos, Logo..." required>
        </div>
        <button type="submit" class="btn btn-primary" style="background: var(--brand-navy);">Crear Carpeta</button>
        <button type="button" id="cancelFolder" class="btn btn-outline">Cancelar</button>
    </form>
</div>

<!-- Upload Form (Hidden by default) -->
<div id="uploadSection" class="card" style="display: none; margin-bottom: 30px; border-left: 5px solid var(--brand-orange);">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
        <h3 style="margin: 0;">Subir Nuevo Recurso</h3>
        <div style="background: #fff3e0; border: 1px solid #ffe0b2; padding: 10px 15px; border-radius: 8px; max-width: 400px; font-size: 13px; color: #6d4c41;">
            <div style="display: flex; gap: 8px; align-items: center; font-weight: 700; margin-bottom: 5px; color: var(--brand-orange);">
                <i data-lucide="info" class="u-icon-16"></i> Mejores Prácticas
            </div>
            <ul style="margin: 0; padding-left: 18px;">
                <li><strong>Tamaño Máximo:</strong> 5MB por archivo.</li>
                <li><strong>Enfoque:</strong> El archivo se subirá a la carpeta actual.</li>
            </ul>
        </div>
    </div>
    <form action="<?php echo URLROOT; ?>/admin/media/upload" method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="folder_id" value="<?php echo $current_folder; ?>">
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
            <div class="form-group">
                <label>Seleccionar Archivo (Max 5MB)</label>
                <input type="file" name="file" id="fileInput" required>
            </div>
            <div class="form-group">
                <label>Título / Nombre</label>
                <input type="text" name="title" placeholder="Ej: Logo Eolo Web">
            </div>
        </div>
        <div class="form-group">
            <label>Texto Alternativo (ALT) - <small>Para SEO y accesibilidad (Recomendado)</small></label>
            <input type="text" name="alt" placeholder="Describa la imagen para buscadores..." required>
        </div>
        <div style="margin-top: 10px; display: flex; gap: 10px;">
            <button type="submit" class="btn btn-primary">Iniciar Subida</button>
            <button type="button" id="cancelUpload" class="btn btn-outline">Cancelar</button>
        </div>
    </form>
</div>

<!-- Breadcrumbs & Navigation -->
<div style="margin-bottom: 15px; display: flex; align-items: center; gap: 10px; font-size: 14px;">
    <a href="<?php echo URLROOT; ?>/admin/media" style="color: var(--text-main); text-decoration: none; display: flex; align-items: center; gap: 5px;">
        <i data-lucide="home" class="u-icon-16"></i> Raíz
    </a>
    <?php if ($data['current_folder_obj']): ?>
        <i data-lucide="chevron-right" style="width: 14px; color: #999;"></i>
        <span style="font-weight: 700; color: var(--brand-orange);"><?php echo htmlspecialchars($data['current_folder_obj']->name, ENT_QUOTES, 'UTF-8'); ?></span>
    <?php endif; ?>
</div>

<!-- Folders Grid -->
<?php if (!$search && !empty($folders)): ?>
<div class="folder-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 15px; margin-bottom: 30px;">
    <?php foreach ($folders as $folder): ?>
        <div class="card folder-item" style="padding: 15px; display: flex; align-items: center; gap: 12px; cursor: pointer; position: relative;">
            <div onclick="window.location='<?php echo URLROOT; ?>/admin/media?folder=<?= (int)$folder->id ?>'" style="display: flex; align-items: center; gap: 12px; flex: 1;">
                <i data-lucide="folder" style="width: 28px; color: #f59e0b; fill: #fef3c7;"></i>
                <span style="font-weight: 600; font-size: 14px;"><?= e($folder->name) ?></span>
            </div>
            <button type="button" onclick="event.stopPropagation(); postWithCsrf('<?php echo URLROOT; ?>/admin/media/deleteFolder/<?php echo (int)$folder->id; ?>', '¿Borrar carpeta?')" style="background:none; border:0; padding:0; cursor:pointer; color:#ef4444; opacity:0.3;" title="Borrar carpeta">
                <i data-lucide="x-circle" class="u-icon-16"></i>
            </button>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Search & Filter Bar -->
<div class="card" style="padding: 15px; margin-bottom: 20px; background: var(--bg-light);">
    <form action="<?php echo URLROOT; ?>/admin/media" method="GET" style="display: flex; gap: 10px;">
        <div style="flex-grow: 1; position: relative;">
            <i data-lucide="search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 16px; color: #999;"></i>
            <input type="text" name="search" value="<?php echo htmlspecialchars($data['search'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Buscar por título o etiqueta alt..." style="width: 100%; padding: 10px 10px 10px 40px; border: 1px solid var(--border-color); border-radius: 6px;">
        </div>
        <button type="submit" class="btn btn-primary" style="background: var(--brand-navy);">Filtrar</button>
        <?php if (!empty($data['search'])): ?>
            <a href="<?php echo URLROOT; ?>/admin/media" class="btn btn-outline">Limpiar</a>
        <?php endif; ?>
    </form>
</div>

<?php if (empty($data['files'])): ?>
    <div style="text-align: center; padding: 60px; background: var(--bg-light); border: 2px dashed var(--border-color); border-radius: 8px;">
        <i data-lucide="image" style="width: 48px; height: 48px; color: #ccc; margin-bottom: 15px;"></i>
        <p style="color: var(--text-muted);">Esta carpeta está vacía.</p>
    </div>
<?php else: ?>
    <div class="media-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px;">
        <?php foreach ($data['files'] as $file): ?>
            <div class="card media-item" style="padding: 0; position: relative; overflow: hidden; border: 1px solid var(--border-color); transition: transform 0.2s;">
                <div style="height: 150px; background: #f1f1f1; display: flex; align-items: center; justify-content: center; overflow: hidden;">
                    <?php if (strpos($file->mime, 'image') !== false): ?>
                        <img src="<?= e(URLROOT . (!empty($file->thumb_url) ? $file->thumb_url : $file->url)) ?>" alt="<?= e($file->alt) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                        <i data-lucide="file" style="width: 40px; color: #999;"></i>
                    <?php endif; ?>
                </div>
                <div style="padding: 12px;">
                    <h4 style="font-size: 13px; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($file->title) ?></h4>
                    <p style="font-size: 11px; color: #999; margin-top: 4px;"><?= (int)round($file->size / 1024, 0) ?> KB</p>

                    <div style="margin-top: 10px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 5px;">
                        <button onclick='copyToClipboard(<?= json_encode(URLROOT . $file->url) ?>)' class="btn btn-outline" style="padding: 6px; font-size: 10px;" title="Copiar URL">
                            <i data-lucide="copy" style="width: 12px;"></i>
                        </button>

                        <button onclick='openMoveModal(<?= (int)$file->id ?>, <?= json_encode($file->title) ?>)' class="btn btn-outline" style="padding: 6px; font-size: 10px; color: var(--brand-orange); border-color: #ffe0b2;" title="Mover a carpeta">
                            <i data-lucide="folder-input" class="u-icon-14"></i>
                        </button>

                        <form action="<?php echo URLROOT; ?>/admin/media/delete/<?= (int)$file->id ?>" method="POST" onsubmit="return confirm('¿Eliminar archivo?');">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-outline" style="padding: 6px; color: #ef4444; border-color: #fecaca; background: #fef2f2; width: 100%;">
                                <i data-lucide="trash-2" class="u-icon-14"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Move Modal (Simple) -->
<div id="moveModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div class="card" style="width: 400px; padding: 30px;">
        <h3>Mover Archivo</h3>
        <p id="moveFileName" style="font-weight: 700; margin-bottom: 20px; font-size: 14px;"></p>
        <form action="<?php echo URLROOT; ?>/admin/media/move" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="file_id" id="moveFileId">
            <div class="form-group">
                <label>Seleccionar Carpeta Destino</label>
                <select name="folder_id" style="width: 100%; padding: 10px;">
                    <option value="root">Raíz (Sin carpeta)</option>
                    <?php foreach ($folders as $f): ?>
                        <option value="<?= (int)$f->id ?>"><?= e($f->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin-top: 20px; display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary">Mover Ahora</button>
                <button type="button" onclick="document.getElementById('moveModal').style.display='none'" class="btn btn-outline">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<style nonce="<?= csp_nonce() ?>">
    .media-item:hover, .folder-item:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
        border-color: var(--brand-orange);
    }
    .folder-item:hover a { opacity: 1 !important; }
</style>

<script nonce="<?= csp_nonce() ?>">
    document.getElementById('showUploadBtn').onclick = () => document.getElementById('uploadSection').style.display = 'block';
    document.getElementById('cancelUpload').onclick = () => document.getElementById('uploadSection').style.display = 'none';
    document.getElementById('showFolderBtn').onclick = () => document.getElementById('folderSection').style.display = 'block';
    document.getElementById('cancelFolder').onclick = () => document.getElementById('folderSection').style.display = 'none';

    function openMoveModal(id, title) {
        document.getElementById('moveFileId').value = id;
        document.getElementById('moveFileName').innerText = title;
        document.getElementById('moveModal').style.display = 'flex';
    }

    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => alert('URL copiada')).catch(err => console.error(err));
    }
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
