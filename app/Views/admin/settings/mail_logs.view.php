<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1><i data-lucide="mail" style="vertical-align:middle; margin-right:8px;"></i> Logs de Correo</h1>
    <div style="display:flex; gap:10px;">
        <a href="<?php echo URLROOT; ?>/admin/settings/smtp" class="btn btn-outline">← Config SMTP</a>
        <!-- Test Email Form -->
        <form action="<?php echo URLROOT; ?>/admin/mail-logs/test" method="POST" style="display:inline;">
            <?= csrf_field() ?>
            <div style="display:flex; gap:8px; align-items:center;">
                <input type="email" name="test_email" placeholder="correo@destino.com" class="input" style="width:200px; padding:8px 12px; font-size:13px;" value="<?php echo htmlspecialchars($currentUser->email ?? ''); ?>">
                <button type="submit" class="btn btn-primary"><i data-lucide="send" class="u-icon-14"></i> Enviar prueba</button>
            </div>
        </form>
    </div>
</div>

<?php if (isset($_GET['test'])): $testOk = ($_GET['test'] === 'success'); ?>
<div style="background:<?= $testOk?'#f0fdf4':'#fef2f2' ?>; border:1px solid <?= $testOk?'#86efac':'#fca5a5' ?>; border-radius:8px; padding:12px 16px; color:<?= $testOk?'#166534':'#b91c1c' ?>; font-size:13px; margin-bottom:16px;">
    <?= $testOk ? '✅ Correo de prueba enviado correctamente.' : '❌ Error al enviar el correo. Revisa tu configuración SMTP.' ?>
</div>
<?php endif; ?>

<!-- Filters -->
<form method="GET" style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:20px; align-items:end;">
    <select name="status" class="input" style="width:160px; padding:8px 12px; font-size:13px;">
        <option value="">Todos los estados</option>
        <option value="sent" <?php echo ($filters['status']==='sent')?'selected':''; ?>>Enviado</option>
        <option value="failed" <?php echo ($filters['status']==='failed')?'selected':''; ?>>Fallido</option>
    </select>
    <input type="text" name="search" placeholder="Buscar destinatario..." class="input" style="width:220px; padding:8px 12px; font-size:13px;" value="<?php echo htmlspecialchars($filters['search']); ?>">
    <input type="date" name="date_from" class="input" style="padding:8px 12px; font-size:13px;" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
    <input type="date" name="date_to" class="input" style="padding:8px 12px; font-size:13px;" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
    <button type="submit" class="btn btn-primary" style="padding:8px 16px;"><i data-lucide="search" class="u-icon-14"></i> Filtrar</button>
    <a href="<?php echo URLROOT; ?>/admin/mail-logs" class="btn btn-outline" style="padding:8px 16px;">Reset</a>
</form>

<!-- Table -->
<div class="card" style="padding:0; overflow:hidden;">
    <?php if (empty($logs)): ?>
    <div style="padding:60px; text-align:center; color:var(--text-muted);">
        <i data-lucide="inbox" style="width:48px; height:48px; opacity:0.2; display:block; margin:0 auto 16px;"></i>
        <p>No hay registros de correo todavía.</p>
    </div>
    <?php else: ?>
    <table style="width:100%; border-collapse:collapse;">
        <thead>
            <tr style="background:var(--bg-light); border-bottom:2px solid var(--border-color);">
                <th scope="col" style="padding:12px 16px; text-align:left; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Estado</th>
                <th scope="col" style="padding:12px 16px; text-align:left; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Destinatario</th>
                <th scope="col" style="padding:12px 16px; text-align:left; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Asunto</th>
                <th scope="col" style="padding:12px 16px; text-align:center; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Proveedor</th>
                <th scope="col" style="padding:12px 16px; text-align:left; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Error</th>
                <th scope="col" style="padding:12px 16px; text-align:right; font-size:11px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Fecha</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
            <?php $isFailed = $log->status === 'failed'; ?>
            <tr style="border-bottom:1px solid var(--border-color); background:<?php echo $isFailed?'#fffbfb':''; ?>; transition:background .15s;" onmouseover="this.style.background='<?php echo $isFailed?'#fff5f5':'#f8fafc'; ?>'" onmouseout="this.style.background='<?php echo $isFailed?'#fffbfb':''; ?>'">
                <td style="padding:12px 16px;">
                    <span style="background:<?php echo $isFailed?'#fef2f2':'#f0fdf4'; ?>; color:<?php echo $isFailed?'#ef4444':'#16a34a'; ?>; font-size:11px; font-weight:700; padding:3px 10px; border-radius:99px; display:inline-flex; align-items:center; gap:4px;">
                        <?= $isFailed ? '✗' : '✓' ?> <?= e(ucfirst($log->status)) ?>
                    </span>
                </td>
                <td style="padding:12px 16px; font-size:13px; color:var(--brand-navy);"><?= e($log->to_email) ?></td>
                <td style="padding:12px 16px; font-size:13px; color:var(--text-muted); max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?= e($log->subject) ?></td>
                <td style="padding:12px 16px; text-align:center; font-size:12px; color:var(--text-muted);"><?= e(strtoupper($log->provider)) ?></td>
                <td style="padding:12px 16px; font-size:12px; color:#ef4444; max-width:240px;">
                    <?php if ($log->error_message): ?>
                    <span title="<?php echo htmlspecialchars($log->error_message); ?>" style="cursor:help; border-bottom:1px dotted #ef4444;">
                        <?php echo htmlspecialchars(substr($log->error_message, 0, 60)); ?>…
                    </span>
                    <?php endif; ?>
                </td>
                <td style="padding:12px 16px; text-align:right; font-size:12px; color:var(--text-muted); white-space:nowrap;"><?php echo date('d/m/Y H:i', strtotime($log->created_at)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<script nonce="<?= csp_nonce() ?>">lucide.createIcons();</script>
<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
