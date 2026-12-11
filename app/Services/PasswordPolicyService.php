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
declare(strict_types=1);

namespace App\Services;

use App\Models\SettingsModel;

/**
 * Password strength validator + common-password blocklist.
 *
 *   - Rules are loaded from settings.security_policy so an admin can tune
 *     them without code changes. Defaults are conservative.
 *   - The common-list is a curated top-100 — covers the long-tail of
 *     "admin123", "password1", etc. without bloating the codebase. Anything
 *     stronger would need a real Pwned-Passwords integration (out of scope).
 *
 * Pure logic, no IO except a single settings read on construct. Easy to
 * unit-test.
 */
final class PasswordPolicyService
{
    public const DEFAULT_MIN_LENGTH = 10;

    /**
     * Top-100 most common passwords drawn from leaked credential dumps.
     * Kept lowercase — we normalize the candidate before comparison so
     * "Password1" still gets caught.
     */
    private const COMMON_PASSWORDS = [
        '123456','password','12345678','qwerty','123456789','12345','1234',
        '111111','1234567','dragon','123123','baseball','abc123','football',
        'monkey','letmein','696969','shadow','master','666666','qwertyuiop',
        '123321','mustang','1234567890','michael','654321','pussy','superman',
        '1qaz2wsx','7777777','fuckyou','121212','000000','qazwsx','123qwe',
        'killer','trustno1','jordan','jennifer','zxcvbnm','asdfgh','hunter',
        'buster','soccer','harley','batman','andrew','tigger','sunshine',
        'iloveyou','fuckme','2000','charlie','robert','thomas','hockey',
        'ranger','daniel','starwars','klaster','112233','george','asshole',
        'computer','michelle','jessica','pepper','1111','zxcvbn','555555',
        '11111111','131313','freedom','777777','pass','maggie','159753',
        'aaaaaa','ginger','princess','joshua','cheese','amanda','summer',
        'love','ashley','6969','nicole','chelsea','biteme','matthew','access',
        'yankees','987654321','dallas','austin','thunder','taylor','matrix',
        'admin','admin123','administrator','root','toor','user','guest',
        'welcome','password1','password123','letmein123','qwerty123',
        'changeme','default','test','test123','demo','sample','temp',
        'eolo','eoloweb','website','cms','wordpress','joomla','drupal',
    ];

    private int  $minLength;
    private bool $requireUpper;
    private bool $requireDigit;
    private bool $blockCommon;

    public function __construct(?SettingsModel $settings = null)
    {
        $settings = $settings ?? new SettingsModel();
        $policy = $settings->get('security_policy');

        $this->minLength    = (int)  ($policy->password_min_length    ?? self::DEFAULT_MIN_LENGTH);
        $this->requireUpper = (bool) ($policy->password_require_upper ?? true);
        $this->requireDigit = (bool) ($policy->password_require_digit ?? true);
        $this->blockCommon  = (bool) ($policy->password_block_common  ?? true);
    }

    /**
     * Validate a candidate password. Returns an empty array on success or
     * an ordered list of human-readable error messages (most actionable
     * first). Caller never has to call multiple methods.
     *
     * @return string[]
     */
    public function validate(string $password, ?string $email = null): array
    {
        $errors = [];

        $len = mb_strlen($password);
        if ($len < $this->minLength) {
            $errors[] = sprintf('Mínimo %d caracteres (actual: %d).', $this->minLength, $len);
        }
        if ($this->requireUpper && !preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Debe incluir al menos una letra mayúscula.';
        }
        if ($this->requireDigit && !preg_match('/\d/', $password)) {
            $errors[] = 'Debe incluir al menos un número.';
        }
        if ($this->blockCommon && self::isCommon($password)) {
            $errors[] = 'Esta contraseña aparece en listas de credenciales filtradas.';
        }
        // Cheap email-as-password check: if the user's email local-part is
        // contained verbatim in the password, refuse.
        if ($email !== null && $email !== '') {
            $local = explode('@', $email)[0] ?? '';
            if ($local !== '' && mb_strlen($local) >= 4 && stripos($password, $local) !== false) {
                $errors[] = 'No uses tu correo (o parte de él) como contraseña.';
            }
        }
        return $errors;
    }

    /** Test helper — surface the active config so the dashboard can render it. */
    public function describe(): array
    {
        return [
            'min_length'     => $this->minLength,
            'require_upper'  => $this->requireUpper,
            'require_digit'  => $this->requireDigit,
            'block_common'   => $this->blockCommon,
            'blocklist_size' => count(self::COMMON_PASSWORDS),
        ];
    }

    private static function isCommon(string $password): bool
    {
        return in_array(strtolower($password), self::COMMON_PASSWORDS, true);
    }
}
