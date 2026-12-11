<?php
$content = $section->content;
$settings = $section->settings;

if (!empty($settings->background_color)) {
    $bg_color = $settings->background_color;
} else {
    $bg_color = ($settings->dark_mode ?? false) ? 'var(--brand-navy)' : 'var(--bg-light, #f9fafb)';
}

$text_color = ($settings->dark_mode ?? false) ? '#fff' : 'var(--brand-navy)';
$muted_color = ($settings->dark_mode ?? false) ? '#cbd5e1' : '#64748b';
?>

<section class="section contact-section" style="background-color: <?php echo $bg_color; ?> !important; color: <?php echo $text_color; ?>; padding: 100px 0;">
    <div class="container">
        <?php if (!empty($content->title)): ?>
            <div class="section-title text-center" style="margin-bottom: 60px;">
                <h2 style="color: <?php echo ($settings->dark_mode ?? false) ? 'var(--brand-orange)' : 'var(--brand-navy)'; ?>;"><?= e($content->title) ?></h2>
                <?php if (!empty($content->subtitle)): ?>
                    <p style="color: <?php echo $muted_color; ?>; max-width: 600px; margin: 20px auto 0;"><?= e($content->subtitle) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="contact-grid" style="display: grid; grid-template-columns: 1fr 1.2fr; gap: 60px; align-items: start; direction: <?php echo ($settings->swap_columns ?? false) ? 'rtl' : 'ltr'; ?>;">
            <!-- Info Column -->
            <div class="contact-info" style="direction: ltr;">
                <?php if (!empty($content->address)): ?>
                    <div class="info-item" style="margin-bottom: 40px; display: flex; gap: 20px;">
                        <div class="icon-box" style="background: var(--brand-orange); color: white; width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <i data-lucide="map-pin"></i>
                        </div>
                        <div>
                            <h4 style="margin-bottom: 10px; font-size: 18px;">Nuestra Oficina</h4>
                            <p style="color: <?php echo $muted_color; ?>; line-height: 1.6;"><?php echo nl2br(e($content->address)); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($content->phone)): ?>
                    <div class="info-item" style="margin-bottom: 40px; display: flex; gap: 20px;">
                        <div class="icon-box" style="background: var(--brand-orange); color: white; width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <i data-lucide="phone"></i>
                        </div>
                        <div>
                            <h4 style="margin-bottom: 10px; font-size: 18px;">Teléfono</h4>
                            <p style="color: <?php echo $muted_color; ?>; line-height: 1.6;"><?= e($content->phone) ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($content->email_public)): ?>
                    <div class="info-item" style="margin-bottom: 40px; display: flex; gap: 20px;">
                        <div class="icon-box" style="background: var(--brand-orange); color: white; width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <i data-lucide="mail"></i>
                        </div>
                        <div>
                            <h4 style="margin-bottom: 10px; font-size: 18px;">Correo Electrónico</h4>
                            <p style="color: <?php echo $muted_color; ?>; line-height: 1.6;"><?= e($content->email_public) ?></p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Form Column -->
            <div class="contact-form-card" style="background: white; padding: 40px; border-radius: 20px; box-shadow: 0 20px 50px rgba(0,0,0,0.1); color: var(--brand-navy); direction: ltr;">
                <form id="web-contact-form" action="<?php echo URLROOT; ?>/contact/submit" method="POST">
                    <input type="hidden" name="section_id" value="<?= (int)$section->id ?>">
                    <?= csrf_field() ?>
                    
                    <!-- Honeypot -->
                    <div style="display:none;">
                        <label>Si eres humano deja esto vacío</label>
                        <input type="text" name="hp_phone" value="">
                    </div>

                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label style="display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600;">Nombre Completo</label>
                            <input type="text" name="name" required style="width: 100%; padding: 12px 15px; border: 1px solid #e2e8f0; border-radius: 10px; outline: none; transition: 0.3s;">
                        </div>
                        <div class="form-group">
                            <label style="display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600;">Empresa</label>
                            <input type="text" name="company" style="width: 100%; padding: 12px 15px; border: 1px solid #e2e8f0; border-radius: 10px; outline: none; transition: 0.3s;">
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 20px;">
                        <label style="display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600;">Correo Electrónico</label>
                        <input type="email" name="email" required style="width: 100%; padding: 12px 15px; border: 1px solid #e2e8f0; border-radius: 10px; outline: none; transition: 0.3s;">
                    </div>

                    <div class="form-group" style="margin-bottom: 30px;">
                        <label style="display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600;">Mensaje</label>
                        <textarea name="message" required style="width: 100%; height: 120px; padding: 12px 15px; border: 1px solid #e2e8f0; border-radius: 10px; outline: none; transition: 0.3s; resize: none;"></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 15px; border-radius: 12px; font-weight: 700; font-size: 16px; background: var(--brand-navy); color: white; border: none; cursor: pointer; transition: 0.3s; display: flex; align-items: center; justify-content: center; gap: 10px;">
                        Enviar Mensaje <i data-lucide="send" style="width: 18px;"></i>
                    </button>

                    <div id="form-message" style="margin-top: 20px; display: none; padding: 15px; border-radius: 10px; text-align: center; font-size: 14px;"></div>
                </form>
            </div>
        </div>
    </div>
</section>

<style nonce="<?= csp_nonce() ?>">
    .contact-form-card input:focus, 
    .contact-form-card textarea:focus {
        border-color: var(--brand-orange) !important;
        box-shadow: 0 0 0 4px rgba(212, 117, 47, 0.1);
    }

    @media (max-width: 992px) {
        .contact-grid {
            grid-template-columns: 1fr !important;
            gap: 40px !important;
        }
        .contact-section {
            padding: 60px 0 !important;
        }
    }
</style>

<script nonce="<?= csp_nonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('web-contact-form');
    const msgDiv = document.getElementById('form-message');

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const btn = form.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="spin"></i> Enviando...';
            lucide.createIcons();

            const formData = new FormData(form);

            fetch(form.action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                msgDiv.style.display = 'block';
                // Use textContent (not innerHTML) — server message is treated as plain text.
                msgDiv.textContent = data.message;

                if (data.status === 'success') {
                    msgDiv.style.background = '#f0fdf4';
                    msgDiv.style.color = '#166534';
                    msgDiv.style.border = '1px solid #bbf7d0';
                    form.reset();
                } else {
                    msgDiv.style.background = '#fef2f2';
                    msgDiv.style.color = '#991b1b';
                    msgDiv.style.border = '1px solid #fecaca';
                }
            })
            .catch(error => {
                msgDiv.style.display = 'block';
                msgDiv.textContent = 'Error de conexión. Inténtalo de nuevo.';
                msgDiv.style.background = '#fef2f2';
                msgDiv.style.color = '#991b1b';
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = originalText;
                lucide.createIcons();
            });
        });
    }
});
</script>
