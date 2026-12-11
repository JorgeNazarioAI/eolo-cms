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

use App\Core\Database;

class NewsModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get recent news
     */
    public function getRecent($limit = 3)
    {
        $this->db->query("SELECT * FROM media WHERE mime LIKE 'image/%' LIMIT 1"); // Dummy media for now

        // In a real scenario, we'd have a 'news' table. 
        // For this demo, let's return some mock objects if the table doesn't exist yet, 
        // or just hardcoded data from the model.

        return [
            (object)[
                'title' => 'Optimización de infraestructura de almacenamiento',
                'category' => 'Industria',
                'date' => '04 Mar, 2026',
                'image' => '/imag/news-thumb-1.webp'
            ],
            (object)[
                'title' => 'Nuevas estrategias en la red de distribución',
                'category' => 'Energía',
                'date' => '28 Feb, 2026',
                'image' => '/imag/news-thumb-2.webp'
            ],
            (object)[
                'title' => 'Compromiso ambiental: Metas 2030',
                'category' => 'Sostenibilidad',
                'date' => '15 Feb, 2026',
                'image' => 'https://images.unsplash.com/photo-1542338106-25f00e936746?auto=format&fit=crop&w=800&q=80'
            ]
        ];
    }
}