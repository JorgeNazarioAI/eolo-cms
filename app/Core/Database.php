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

use PDO;
use PDOException;

/**
 * Database Class (Singleton)
 * PDO Connection & Prepared Statement Helpers
 */
class Database
{
    private static $instance = null;
    private $dbh;
    private $stmt;
    private $error;

    private function __construct()
    {
        // Set DSN
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

        $options = [
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        ];

        // Create PDO instance
        try {
            $this->dbh = new PDO($dsn, DB_USER, DB_PASS, $options);
        }
        catch (PDOException $e) {
            $this->error = $e->getMessage();
            app_log("Database Connection Error: " . $this->error);
            if (PHP_SAPI === 'cli') {
                throw new \RuntimeException('No se pudo conectar con MySQL.', 0, $e);
            }
            if (APP_DEBUG) {
                die("Error de conexión: " . $this->error);
            }
            else {
                die("Lo sentimos, hay un problema con la base de datos.");
            }
        }
    }

    /**
     * Get instance of Database
     */
    public static function getInstance()
    {
        if (self::$instance == null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    /**
     * Prepare statement with query
     */
    public function query($sql)
    {
        $this->stmt = $this->dbh->prepare($sql);
    }

    /**
     * Bind values to prepared statement
     */
    public function bind($param, $value, $type = null)
    {
        if (is_null($type)) {
            switch (true) {
                case is_int($value):
                    $type = PDO::PARAM_INT;
                    break;
                case is_bool($value):
                    $type = PDO::PARAM_BOOL;
                    break;
                case is_null($value):
                    $type = PDO::PARAM_NULL;
                    break;
                default:
                    $type = PDO::PARAM_STR;
            }
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    /**
     * Execute the prepared statement
     */
    public function execute()
    {
        try {
            return $this->stmt->execute();
        }
        catch (PDOException $e) {
            $this->error = $e->getMessage();
            app_log("Query Execution Error: " . $this->error);
            return false;
        }
    }

    /**
     * Get result set as array of objects
     */
    public function resultSet()
    {
        if ($this->execute()) {
            return $this->stmt->fetchAll();
        }
        return false;
    }

    /**
     * Get single record as object
     */
    public function single()
    {
        if ($this->execute()) {
            return $this->stmt->fetch();
        }
        return false;
    }

    /**
     * Get row count
     */
    public function rowCount()
    {
        return $this->stmt->rowCount();
    }

    /**
     * Returns the last ID inserted
     */
    public function lastInsertId()
    {
        return $this->dbh->lastInsertId();
    }

    /**
     * Direct PDO handle. Reserved for callers that need transaction control
     * (beginTransaction / commit / rollBack) or prepared-statement execution
     * outside this singleton's query()/bind()/execute() pipeline — notably
     * the template installer, which must roll back atomically on failure.
     *
     * Avoid in normal model code; prefer query/bind/execute so PDOExceptions
     * are funneled through app_log.
     */
    public function getPdo(): \PDO
    {
        return $this->dbh;
    }
}
