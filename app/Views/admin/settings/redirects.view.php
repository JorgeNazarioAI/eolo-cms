<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1><i data-lucide="arrow-right-left" style="vertical-align:middle; margin-right:8px;"></i> Redirecciones</h1>
    <div style="display:flex; gap:10px;">
        <a href="<?php echo URLROOT; ?>/admin/settings/seo" class="btn btn-outline">← SEO</a>
        <button id="showAddForm" class="btn btn-primary"><i data-lucide="plus"></i> Nueva Redirección</button>
    </div>
</div>

<?php if (isset($_GET['error'])): ?>
<div style="background:#fef2f2; border:1px solid #fca5a5; border-radius:8px; padding:12px 16px; color:#b91c1c; font-size:13px; margin-bottom:16px;">
    <?php echo $_GET['error'] === 'invalid_from' ? 'El campo "De" debe comenzar con "/".' : 'El campo "Hacia" no puede estar vacío.'; ?>
</div>
<?php endif; ?>

<!-- Add Redirect Form (collapsible) -->
<div id="addRedirectForm" style="display:none; margin-bottom:24px;">
    <div class="card" style="padding:24px;">
        <h3 style="margin-bottom:20px;">Crear Redirección</h3>
        <form action="<?php echo URLROOT; ?>/admin/redirects/create" method="POST">
            <?= csrf_field() ?>
            <div style="display:grid; grid-template-columns: 1fr 1fr auto; gap:16px; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label>De (path)</label>
                    <input type="text" name="from_path" placeholder="/slug-antiguo" required class="input">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Hacia (URL)</label>
                    <input type="text" name="to_url" placeholder="/nuevo-slug ó https://..." required class="input">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Código</label>
                    <select name="status_code" class="input">
                        <option value="301">301 (Permanente)</option>
                        <option value="302">302 (Temporal)</option>
                    </select>
                </div>
            </div>
            <div style="margin-top:16px; text-align:right;">
                <button type="button" onclick="document.getElementById('addRedirectForm').style.display='none'" class="btn btn-outline">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-premium" style="margin-left:8px;"><i data-lucide="save"></i> Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card" style="padding:0; overflow:hidden;">
    <?php if (empty($redirects)): ?>
    <div style="padding:60px; text-align:center; color:var(--text-muted);">
        <i data-lucide="arrow-right-left" style="width:48px; height:48px; opacity:0.2; display:block; margin:0 auto 16px;"></i>
        <p>No hay redirecciones configuradas.</p>
        <button onclick="document.getElementById('addRedirectForm').style.display='block'; this.scrollIntoView();" class="btn btn-primary" style="margin-top:12px;">
            <i data-lucide="plus"></i> Añadir primera redirección
        </button>
    </div>
    <?php else: ?>
    <table style="width:100%; border-collapse:collapse;">
        <thead>
            <tr style="background:var(--bg-light); border-bottom:2px solid var(--border-color);">
                <th scope="col" style="padding:12px 20px; text-align:left; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">DE</th>
                <th scope="col" style="padding:12px 20px; text-align:left; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">HACIA</th>
                <th scope="col" style="padding:12px 20px; text-align:center; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">CÓDIGO</th>
                <th scope="col" style="padding:12px 20px; text-align:center; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">HITS</th>
                <th scope="col" style="padding:12px 20px; text-align:center; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">ESTADO</th>
                <th scope="col" style="padding:12px 20px; text-align:right; font-size:12px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:.5px;">ACCIONES</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($redirects as $r): ?>
            <tr style="border-bottom:1px solid var(--border-color); transition:background .15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background=''">
                <td style="padding:14px 20px; font-family:monospace; font-size:13px; color:var(--brand-navy); font-weight:600;"><?php echo htmlspecialchars($r->from_path); ?></td>
                <td style="padding:14px 20px; font-size:13px; color:var(--text-muted);"><?php echo htmlspecialchars($r->to_url); ?></td>
                <td style="padding:14px 20px; text-align:center;">
                    <span style="background:<?php echo $r->status_code==301?'#dbeafe':'#fef3c7'; ?>; color:<?php echo $r->status_code==301?'#1d4ed8':'#92400e'; ?>; font-size:11px; font-weight:700; padding:3px 10px; border-radius:99px;">
                        <?php echo $r->status_code; ?>
                    </span>
                </td>
                <td style="padding:14px 20px; text-align:center; font-size:13px; color:var(--text-muted);"><?php echo number_format($r->hits); ?></td>
                <td style="padding:14px 20px; text-align:center;">
                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/redirects/toggle/<?php echo (int)$r->id; ?>')" title="<?php echo $r->is_enabled?'Desactivar':'Activar'; ?>" style="background:none; border:0; padding:0; cursor:pointer;">
                        <span style="background:<?php echo $r->is_enabled?'#dcfce7':'#f1f5f9'; ?>; color:<?php echo $r->is_enabled?'#16a34a':'#94a3b8'; ?>; font-size:11px; font-weight:700; padding:3px 10px; border-radius:99px;">
                            <?php echo $r->is_enabled ? 'Activo' : 'Inactivo'; ?>
                        </span>
                    </button>
                </td>
                <td style="padding:14px 20px; text-align:right;">
                    <div style="display:flex; justify-content:flex-end; gap:8px;">
                        <a href="<?php echo URLROOT; ?>/admin/redirects/edit/<?php echo (int)$r->id; ?>" class="btn btn-outline" style="padding:6px 12px; font-size:12px;"><i data-lucide="edit-2" style="width:12px;"></i> Editar</a>
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/redirects/delete/<?php echo (int)$r->id; ?>', '¿Eliminar esta redirección?')" class="btn" style="padding:6px 12px; font-size:12px; background:#fef2f2; color:#ef4444; border:1px solid #fca5a5;"><i data-lucide="trash-2" style="width:12px;"></i></button>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<script nonce="<?= csp_nonce() ?>">
    document.getElementById('showAddForm').onclick = () => {
        const f = document.getElementById('addRedirectForm');
        f.style.display = f.style.display === 'none' ? 'block' : 'none';
    };
    lucide.createIcons();
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
