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
namespace App\Controllers;

use App\Core\Controller;
use App\Models\PageModel;
use App\Core\Security;
use App\Core\MailService;

class ContactController extends Controller
{
    private $pageModel;
    private $mailService;

    public function __construct()
    {
        $this->pageModel = new PageModel();
        $this->mailService = new MailService();
    }

    public function submit()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . URLROOT);
            exit;
        }

        // 1. Verify Honeypot (Bot protection)
        if (!empty($_POST['hp_phone'])) {
            // Likely a bot
            echo json_encode(['status' => 'error', 'message' => 'Spam detectado.']);
            exit;
        }

        // 2. Verify CSRF (constant-time)
        if (!csrf_check($_POST['csrf_token'] ?? '')) {
            echo json_encode(['status' => 'error', 'message' => 'Error de seguridad (CSRF).']);
            exit;
        }

        // 2b. Rate-limit contact submissions per IP
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (!Security::checkRateLimit('contact_' . $ip, 5, 600)) {
            echo json_encode(['status' => 'error', 'message' => 'Demasiados envíos. Inténtalo en unos minutos.']);
            exit;
        }

        // 3. Get Section Config
        $sectionId = $_POST['section_id'] ?? null;
        if (!$sectionId) {
            echo json_encode(['status' => 'error', 'message' => 'Configuración no encontrada.']);
            exit;
        }

        $section = $this->pageModel->getSectionById($sectionId);
        if (!$section || $section->type !== 'contact_form') {
            echo json_encode(['status' => 'error', 'message' => 'Tipo de sección inválido.']);
            exit;
        }

        $config = $section->content;

        // 4. Sanitize Inputs
        $name = strip_tags(trim($_POST['name'] ?? ''));
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
        $company = strip_tags(trim($_POST['company'] ?? ''));
        $message = strip_tags(trim($_POST['message'] ?? ''));

        // 5. Validation
        if (empty($name) || empty($email) || empty($message)) {
            echo json_encode(['status' => 'error', 'message' => 'Por favor completa los campos obligatorios.']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Email inválido.']);
            exit;
        }

        // 6. Send Email
        $to = $config->email_recipient ?? '';
        if (empty($to)) {
            echo json_encode(['status' => 'error', 'message' => 'El destinatario no está configurado.']);
            exit;
        }

        $subject = $config->email_subject ?? 'Nuevo contacto desde la web';
        
        $emailBodyHtml = "<h3>Has recibido un nuevo mensaje desde el sitio web:</h3>";
        $emailBodyHtml .= "<p><strong>Nombre:</strong> $name</p>";
        $emailBodyHtml .= "<p><strong>Email:</strong> $email</p>";
        $emailBodyHtml .= "<p><strong>Empresa:</strong> " . (!empty($company) ? $company : 'No especificada') . "</p>";
        $emailBodyHtml .= "<p><strong>Mensaje:</strong><br>$message</p>";
        $emailBodyHtml .= "<hr><p>Enviado desde el sistema Eolo Web.</p>";

        if ($this->mailService->send($to, $subject, $emailBodyHtml, $name)) {
            echo json_encode([
                'status' => 'success', 
                'message' => $config->success_message ?? '¡Gracias! Tu mensaje ha sido enviado.'
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Hubo un error al enviar tu mensaje. Por favor intenta más tarde.']);
        }
    }
}
