<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <div style="display: flex; align-items: center; gap: 10px;">
        <h1>Usuarios del Sistema</h1>
        <i data-lucide="help-circle" size="20" style="color: var(--text-muted); cursor: help;"
            data-tooltip="Desde aquí puedes invitar, editar o suspender el acceso a los usuarios administrativos de la plataforma."></i>
    </div>
    <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN' || $_SESSION['user_role'] === 'CLIENT_ADMIN'): ?>
    <a href="<?php echo URLROOT; ?>/admin/users/create" class="btn btn-primary" data-tooltip="Crea un nuevo acceso directo al CMS.">
        <i data-lucide="plus"></i> Invitar Usuario
    </a>
    <?php endif; ?>
</div>

<div class="card">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 15px 10px;">Nombre</th>
                <th scope="col" style="padding: 15px 10px;">Email</th>
                <th scope="col" style="padding: 15px 10px;">Rol</th>
                <th scope="col" style="padding: 15px 10px;">Estado</th>
                <th scope="col" style="padding: 15px 10px; text-align: right;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $user): ?>
            <tr style="border-bottom: 1px solid var(--border-color);">
                <td style="padding: 15px 10px; font-weight: 600;">
                    <?= e($user->name) ?>
                </td>
                <td style="padding: 15px 10px; color: var(--text-muted);">
                    <?= e($user->email) ?>
                </td>
                <td style="padding: 15px 10px;">
                    <span
                        style="font-size: 11px; font-weight: 700; background: #fef3c7; color: #92400e; padding: 4px 8px; border-radius: 4px;">
                        <?= e($user->role) ?>
                    </span>
                </td>
                <td style="padding: 15px 10px;">
                    <span class="tag tag-success">
                        <?= e($user->status) ?>
                    </span>
                </td>
                <td style="padding: 15px 10px; text-align: right;">
                    <div style="display: flex; gap: 10px; justify-content: flex-end;">
                        <a href="<?php echo URLROOT; ?>/admin/users/edit/<?= (int)$user->id ?>" style="color: var(--brand-navy);" data-tooltip="Configurar perfil, rol y credenciales."><i data-lucide="edit" class="u-icon-18"></i></a>
                        <?php 
                        $userModel = new \App\Models\UserModel();
                        $isManageable = $userModel->canManage($_SESSION['user_role'], $user->role);
                        $isNotSelf = $user->id !== $_SESSION['user_id'];
                        
                        if ($isManageable && $isNotSelf): ?>
                        <form method="POST" action="<?php echo URLROOT; ?>/admin/users/delete/<?php echo (int)$user->id; ?>"
                              style="display:inline;"
                              onsubmit="return confirm('¿Estás seguro de que deseas eliminar permanentemente a este usuario?');">
                            <?= csrf_field() ?>
                            <button type="submit" style="background:none; border:0; padding:0; cursor:pointer; color:#ef4444;" data-tooltip="Eliminar permanentemente (Acción irreversible).">
                                <i data-lucide="trash-2" class="u-icon-18"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php
endforeach; ?>
        </tbody>
    </table>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>