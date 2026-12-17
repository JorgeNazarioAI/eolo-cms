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
namespace App\Models;

use App\Core\Crypto;
use App\Core\Database;

class SettingsModel
{
    private $db;

    /**
     * Fields that are encrypted at-rest. Map keyed by settings.key →
     * list of JSON sub-fields whose value goes through Crypto.
     */
    private const ENCRYPTED_FIELDS = [
        'smtp'        => ['pass'],
        'maintenance' => ['bypass_pass'],
        'editorial_ai' => ['provider_api_key'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Read a setting by key. Sensitive sub-fields are decrypted transparently
     * before being returned, so controllers always see plaintext.
     */
    public function get($key)
    {
        return $this->read($key, false);
    }

    /** Read and lock the setting for the caller's active transaction. */
    public function getForUpdate(string $key)
    {
        return $this->read($key, true);
    }

    private function read($key, bool $forUpdate)
    {
        $this->db->query("SELECT value FROM settings WHERE `key` = :key" . ($forUpdate ? ' FOR UPDATE' : ''));
        $this->db->bind(':key', $key);
        $row = $this->db->single();

        if (!$row) return null;

        $value = json_decode($row->value);

        if (isset(self::ENCRYPTED_FIELDS[$key]) && is_object($value)) {
            foreach (self::ENCRYPTED_FIELDS[$key] as $field) {
                if (isset($value->{$field}) && is_string($value->{$field}) && $value->{$field} !== '') {
                    $plain = Crypto::ensureDecrypted($value->{$field});
                    // If decryption fails (e.g. wrong key), expose empty rather
                    // than leak ciphertext through the UI.
                    $value->{$field} = $plain === null ? '' : $plain;
                }
            }
        }

        return $value;
    }

    /** Merge just the fields owned by this form into the current settings row. */
    public function patch(string $key, array $fields): bool
    {
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $current = (array) $this->getForUpdate($key);
            if (!$this->set($key, array_replace($current, $fields))) {
                $pdo->rollBack();
                return false;
            }
            return $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /**
     * Persist a setting. Sensitive sub-fields are encrypted before storage.
     * Empty sensitive fields are stored as empty strings (no ciphertext leak).
     */
    public function set($key, $value)
    {
        if (isset(self::ENCRYPTED_FIELDS[$key])) {
            $value = $this->encryptFields($value, self::ENCRYPTED_FIELDS[$key]);
        }

        $jsonValue = json_encode($value);

        $this->db->query("REPLACE INTO settings (`key`, `value`) VALUES (:key, :value)");
        $this->db->bind(':key', $key);
        $this->db->bind(':value', $jsonValue);

        return $this->db->execute();
    }

    /**
     * Re-encrypt only the fields named in $fields. Accepts arrays or objects
     * (controllers happen to use both shapes). Other fields are untouched.
     */
    private function encryptFields($value, array $fields)
    {
        if (is_array($value)) {
            foreach ($fields as $f) {
                if (array_key_exists($f, $value) && is_string($value[$f]) && $value[$f] !== '') {
                    // Avoid double-encrypting a value that came back round-trip
                    if (!Crypto::looksEncrypted($value[$f])) {
                        $value[$f] = Crypto::encrypt($value[$f]);
                    }
                }
            }
        } elseif (is_object($value)) {
            foreach ($fields as $f) {
                if (isset($value->{$f}) && is_string($value->{$f}) && $value->{$f} !== '') {
                    if (!Crypto::looksEncrypted($value->{$f})) {
                        $value->{$f} = Crypto::encrypt($value->{$f});
                    }
                }
            }
        }
        return $value;
    }
}
