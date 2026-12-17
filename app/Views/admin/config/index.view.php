<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1><i data-lucide="settings" style="vertical-align: middle; margin-right: 10px;"></i> <?php echo __('settings'); ?></h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 25px; border: 1px solid #10b981; display: flex; align-items: center; gap: 10px;">
        <i data-lucide="check-circle" style="width: 20px;"></i> <?php echo __('Configuración guardada exitosamente.'); ?>
    </div>
<?php endif; ?>

<div class="config-container">
    <div class="config-sidebar">
        <button class="config-tab active" onclick="showTab('general')">
            <i data-lucide="monitor"></i> <?php echo __('general'); ?>
        </button>
        <button class="config-tab" onclick="showTab('idioma')">
            <i data-lucide="languages"></i> <?php echo __('language'); ?>
        </button>
        <button class="config-tab" onclick="showTab('preferencias')">
            <i data-lucide="sliders"></i> <?php echo __('panel_preferences'); ?>
        </button>
    </div>

    <div class="config-content">
        <!-- Bloque: General -->
        <div id="tab-general" class="tab-pane active">
            <div class="card">
                <h3 style="margin-bottom: 20px; font-size: 18px;"><i data-lucide="info" style="width: 18px; vertical-align: middle; margin-right: 8px;"></i> <?php echo __('general'); ?></h3>
                <form action="<?php echo URLROOT; ?>/admin/config/update-general" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label><?php echo __('site_name'); ?></label>
                        <input type="text" name="site_name" value="<?= e($general->site_name ?? '') ?>" required class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label><?php echo __('main_url'); ?></label>
                        <input type="url" name="site_url" value="<?= e($general->site_url ?? '') ?>" required class="form-control">
                    </div>
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label><?php echo __('timezone'); ?></label>
                            <select name="timezone" class="form-control">
                                <?php 
                                $timezones = DateTimeZone::listIdentifiers();
                                foreach ($timezones as $tz): ?>
                                    <option value="<?php echo $tz; ?>" <?php echo ($general->timezone == $tz) ? 'selected' : ''; ?>><?php echo $tz; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label><?php echo __('date_format'); ?></label>
                            <input type="text" name="date_format" value="<?php echo $general->date_format; ?>" placeholder="d/m/Y" class="form-control">
                        </div>
                        <div class="form-group">
                            <label><?php echo __('time_format'); ?></label>
                            <input type="text" name="time_format" value="<?php echo $general->time_format; ?>" placeholder="H:i" class="form-control">
                        </div>
                    </div>
                    <div style="text-align: right; margin-top: 30px;">
                        <button type="submit" class="btn btn-primary"><?php echo __('save_changes'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bloque: Idioma -->
        <div id="tab-idioma" class="tab-pane">
            <div class="card">
                <h3 style="margin-bottom: 20px; font-size: 18px;"><i data-lucide="languages" style="width: 18px; vertical-align: middle; margin-right: 8px;"></i> <?php echo __('language'); ?></h3>
                <form action="<?php echo URLROOT; ?>/admin/config/update-language" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label><?php echo __('language_global'); ?></label>
                        <select name="default_lang" class="form-control">
                            <?php foreach ($available_langs as $code => $name): ?>
                                <option value="<?php echo $code; ?>" <?php echo ($lang_global->default_lang == $code) ? 'selected' : ''; ?>><?php echo $name; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 30px;">
                        <label><?php echo __('language_user'); ?></label>
                        <select name="user_lang" class="form-control">
                            <?php foreach ($available_langs as $code => $name): ?>
                                <option value="<?php echo $code; ?>" <?php echo ($_SESSION['user_lang'] == $code) ? 'selected' : ''; ?>><?php echo $name; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: #666; margin-top: 5px; display: block;">Este ajuste afecta solo a tu perfil actual.</small>
                    </div>

                    <div style="text-align: right; margin-bottom: 40px;">
                        <button type="submit" class="btn btn-primary"><?php echo __('save_changes'); ?></button>
                    </div>
                </form>

                <hr style="border: 0; border-top: 1px solid #eee; margin-bottom: 30px;">

                <h4 style="margin-bottom: 15px;"><?php echo __('import_translations'); ?> / <?php echo __('export_translations'); ?></h4>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div style="background: var(--bg-light); padding: 20px; border-radius: 8px;">
                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <a href="<?php echo URLROOT; ?>/admin/config/translations/download-template" class="btn btn-outline" style="justify-content: center;">
                                <i data-lucide="download"></i> <?php echo __('download_template'); ?>
                            </a>
                            <div style="display: flex; gap: 10px;">
                                <select id="export_lang" class="form-control" style="flex: 1;">
                                    <?php foreach ($available_langs as $code => $name): ?>
                                        <option value="<?php echo $code; ?>"><?php echo $name; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button onclick="exportLang()" class="btn btn-outline">
                                    <i data-lucide="file-output"></i> <?php echo __('export_translations'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div style="background: var(--bg-light); padding: 20px; border-radius: 8px;">
                        <form action="<?php echo URLROOT; ?>/admin/config/translations/import" method="POST" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                                <select name="lang" class="form-control" style="flex: 1;">
                                    <?php foreach ($available_langs as $code => $name): ?>
                                        <option value="<?php echo $code; ?>"><?php echo $name; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="file" name="csv_file" accept=".csv" required style="display: none;" id="csvFile">
                                <label for="csvFile" class="btn btn-outline" style="cursor:pointer;">
                                    <i data-lucide="upload"></i> <?php echo __('Seleccionar CSV'); ?>
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">
                                <?php echo __('import_translations'); ?>
                            </button>
                        </form>
                    </div>
                </div>
                <div style="text-align: center; margin-top: 20px;">
                    <form method="POST" action="<?php echo URLROOT; ?>/admin/config/translations/restore" style="display:inline;" onsubmit="return confirm('¿Estás seguro? Las traducciones actuales se sobreescribirán');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="lang" value="es">
                        <button type="submit" style="background:none; border:0; padding:0; cursor:pointer; color:#666; font-size:13px; text-decoration:none;">
                            <i data-lucide="rotate-ccw" style="width: 14px; vertical-align: middle;"></i> <?php echo __('restore_defaults'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Bloque: Preferencias -->
        <div id="tab-preferencias" class="tab-pane">
            <div class="card">
                <h3 style="margin-bottom: 20px; font-size: 18px;"><i data-lucide="sliders" style="width: 18px; vertical-align: middle; margin-right: 8px;"></i> <?php echo __('panel_preferences'); ?></h3>
                <form action="<?php echo URLROOT; ?>/admin/config/update-ui" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group" style="margin-bottom: 25px;">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="sidebar_collapsed_default" <?php echo ($ui_prefs->sidebar_collapsed_default) ? 'checked' : ''; ?> style="width: 18px; height: 18px;">
                            <span><?php echo __('sidebar_state'); ?>: **<?php echo __('collapsed'); ?>** por defecto</span>
                        </label>
                    </div>
                    <div class="form-group" style="margin-bottom: 25px;">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="sidebar_remember_state" <?php echo ($ui_prefs->sidebar_remember_state) ? 'checked' : ''; ?> style="width: 18px; height: 18px;">
                            <span>Recordar estado del menú lateral (Sesión)</span>
                        </label>
                    </div>
                    <div class="form-group" style="margin-bottom: 25px;">
                        <label><?php echo __('visual_density'); ?></label>
                        <div style="display: flex; gap: 20px; margin-top: 10px;">
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                <input type="radio" name="visual_density" value="comfortable" <?php echo ($ui_prefs->visual_density == 'comfortable') ? 'checked' : ''; ?>>
                                <span><?php echo __('comfortable'); ?></span>
                            </label>
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                <input type="radio" name="visual_density" value="compact" <?php echo ($ui_prefs->visual_density == 'compact') ? 'checked' : ''; ?>>
                                <span><?php echo __('compact'); ?></span>
                            </label>
                        </div>
                    </div>
                    <div style="text-align: right; margin-top: 40px;">
                        <button type="submit" class="btn btn-primary"><?php echo __('save_changes'); ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style nonce="<?= csp_nonce() ?>">
.config-container {
    display: flex;
    gap: 30px;
    align-items: flex-start;
}
.config-sidebar {
    width: 240px;
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.config-tab {
    background: transparent;
    border: none;
    padding: 15px 20px;
    border-radius: 8px;
    text-align: left;
    font-weight: 600;
    color: var(--text-muted);
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 12px;
}
.config-tab i {
    width: 18px;
}
.config-tab:hover {
    background: #f1f5f9;
    color: var(--text-main);
}
.config-tab.active {
    background: white;
    box-shadow: var(--shadow);
    color: var(--brand-orange);
    border: 1px solid var(--border-color);
}
.config-content {
    flex: 1;
}
.tab-pane {
    display: none;
}
.tab-pane.active {
    display: block;
}
.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    font-size: 14px;
    color: var(--text-main);
}
.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    color: var(--text-main);
    transition: border-color 0.2s;
    background: white;
}
.form-control:focus {
    outline: none;
    border-color: var(--brand-orange);
}
</style>

<script nonce="<?= csp_nonce() ?>">
function showTab(tabId) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.config-tab').forEach(t => t.classList.remove('active'));
    
    document.getElementById('tab-' + tabId).classList.add('active');
    event.currentTarget.classList.add('active');
}

function exportLang() {
    const lang = document.getElementById('export_lang').value;
    window.location.href = '<?php echo URLROOT; ?>/admin/config/translations/export?lang=' + lang;
}
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
