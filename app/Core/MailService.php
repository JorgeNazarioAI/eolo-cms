<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;
use App\Models\SettingsModel;

// PHPMailer is now loaded via Composer (vendor/autoload.php).
// If for some reason vendor/ is missing (legacy bootstrap), fall back to the
// in-repo copy. Once /vendor exists this fallback is a no-op.
if (!class_exists(PHPMailer::class)) {
    $legacy = APPROOT . '/app/Libraries/PHPMailer';
    if (is_file($legacy . '/Exception.php')) {
        require_once $legacy . '/Exception.php';
        require_once $legacy . '/PHPMailer.php';
        require_once $legacy . '/SMTP.php';
    }
}

class MailService
{
    private $settings;

    public function __construct()
    {
        $settingsModel = new SettingsModel();
        $this->settings = $settingsModel->get('smtp');
    }

    public function send($to, $subject, $body, $fromName = SITENAME)
    {
        $mail = new PHPMailer(true);
        $provider = 'mail';

        try {
            if ($this->settings && !empty($this->settings->host)) {
                $provider = 'smtp';
                $mail->isSMTP();
                $mail->Host       = $this->settings->host;
                $mail->SMTPAuth   = true;
                $mail->Username   = $this->settings->user;
                $mail->Password   = $this->settings->pass;
                $mail->SMTPSecure = $this->settings->encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $this->settings->port;
                $mail->CharSet    = 'UTF-8';
            } else {
                $mail->isMail();
            }

            $siteHost = parse_url(URLROOT, PHP_URL_HOST);
            $defaultSender = 'webmaster@' . ($siteHost && str_contains($siteHost, '.') ? $siteHost : 'localhost.localdomain');
            $mail->setFrom($this->settings->from_email ?? $defaultSender, $fromName);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->AltBody = strip_tags($body);

            $result = $mail->send();
            (new \App\Models\MailLogModel())->log($to, $subject, 'sent', null, null, $provider);
            return $result;

        } catch (\Exception $e) {
            $errorMsg = $mail->ErrorInfo ?: $e->getMessage();
            error_log("Mail Error: " . $errorMsg);
            (new \App\Models\MailLogModel())->log($to, $subject, 'failed', $errorMsg, ['body_preview' => substr(strip_tags($body), 0, 200)], $provider);
            return false;
        }
    }

    /**
     * Send a test email to verify SMTP config
     */
    public function test($to)
    {
        return $this->send(
            $to,
            'Test de Correo — ' . SITENAME,
            '<h2>Correo de prueba</h2><p>Si recibes este mensaje, tu configuración SMTP funciona correctamente.</p>'
        );
    }
}
