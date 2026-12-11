<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sitio en Mantenimiento - <?= e(SITENAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <script src="<?php echo URLROOT; ?>/js/vendor/lucide.min.js?v=<?php echo filemtime(APPROOT . '/js/vendor/lucide.min.js'); ?>"></script>
    <style nonce="<?= csp_nonce() ?>">
        :root {
            --brand-navy: #1c2234;
            --brand-orange: #d4752f;
            --white: #ffffff;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { 
            background: var(--brand-navy); 
            color: white; 
            min-height: 100vh; 
            display: flex; 
            flex-direction: column; 
            align-items: center; 
            justify-content: center;
            padding: 20px;
            text-align: center;
        }
        .container { max-width: 600px; width: 100%; animate: fadeIn 1s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .logo { height: 60px; margin-bottom: 40px; }
        h1 { font-size: 42px; font-weight: 800; margin-bottom: 20px; color: var(--brand-orange); }
        p { font-size: 18px; color: rgba(255,255,255,0.8); line-height: 1.6; margin-bottom: 40px; }
        
        .login-trigger {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: rgba(255,255,255,0.4);
            text-decoration: none;
            font-size: 14px;
            margin-top: 50px;
            transition: color 0.3s;
            cursor: pointer;
            border: none;
            background: none;
        }
        .login-trigger:hover { color: var(--brand-orange); }

        .auth-modal {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(5px);
            align-items: center;
            justify-content: center;
            z-index: 100;
        }
        .auth-modal.active { display: flex; }
        .auth-card {
            background: var(--white);
            color: var(--brand-navy);
            padding: 40px;
            border-radius: 16px;
            width: 90%;
            max-width: 400px;
            position: relative;
        }
        .close-modal {
            position: absolute;
            top: 15px; right: 15px;
            cursor: pointer;
            color: #ccc;
        }
        .auth-card h3 { margin-bottom: 25px; text-align: center; }
        .form-group { margin-bottom: 20px; text-align: left; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 14px; }
        .form-group input { 
            width: 100%; padding: 12px; 
            border: 1px solid #ddd; border-radius: 8px; 
            font-size: 16px;
        }
        .btn-submit {
            width: 100%; padding: 14px;
            background: var(--brand-orange);
            color: white; border: none; border-radius: 8px;
            font-weight: 700; cursor: pointer;
            transition: 0.3s;
        }
        .btn-submit:hover { background: #b86226; }
        .error { color: #dc2626; font-size: 14px; margin-bottom: 15px; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <img src="<?php echo URLROOT; ?>/imag/logo-eolo-web-white.svg" alt="Eolo Web" class="logo">
        <h1>Próximamente</h1>
        <p><?= nl2br(e($maintenance->message ?? '')) ?></p>

        <button class="login-trigger" onclick="toggleModal(true)">
            <i data-lucide="lock"></i> Acceso Autorizado
        </button>
    </div>

    <div class="auth-modal" id="authModal">
        <div class="auth-card">
            <span class="close-modal" onclick="toggleModal(false)"><i data-lucide="x"></i></span>
            <h3>Acceso Autorizado</h3>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="error">Credenciales incorrectas</div>
            <?php endif; ?>

            <form action="<?php echo URLROOT; ?>/maintenance-access" method="POST">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label>Usuario</label>
                    <input type="text" name="user" required>
                </div>
                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" name="pass" required>
                </div>
                <button type="submit" class="btn-submit">Entrar</button>
            </form>
        </div>
    </div>

    <script nonce="<?= csp_nonce() ?>">
        lucide.createIcons();
        function toggleModal(show) {
            document.getElementById('authModal').classList.toggle('active', show);
        }
        // Auto show modal if there's an error
        <?php if (isset($_GET['error'])): ?>
            toggleModal(true);
        <?php endif; ?>
    </script>
</body>
</html>
