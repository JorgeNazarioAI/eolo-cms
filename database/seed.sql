-- Eolo Web CMS Seed Data (Stitch Fidelity Version)

-- Clear existing data (if any)
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE sections;
TRUNCATE TABLE pages;
TRUNCATE TABLE users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Create SUPER_ADMIN
INSERT INTO users (name, email, password_hash, role) 
VALUES ('admin', 'admin@eoloweb.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'SUPER_ADMIN');

-- 2. Create Home Page
INSERT INTO pages (title, slug, status, layout) 
VALUES ('Inicio', 'inicio', 'PUBLISHED', 'default');

SET @home_id = LAST_INSERT_ID();

-- 3. Sections for Home Page

-- HERO
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order) 
VALUES (@home_id, 'hero', 'Hero Section', 
'{
    "h1": "EOLO WEB",
    "subtitle": "Líderes en la comercialización de energía y combustible automotriz de alta calidad, impulsando soluciones con eficiencia y enfoque global.",
    "cta_text": "Nuestra Empresa",
    "cta_url": "/nosotros"
}',
'{}', 1);

-- CULTURA (Two Column Stacked)
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order) 
VALUES (@home_id, 'two_column', 'Nuestra Cultura', 
'{
    "eyebrow": "NUESTRA EMPRESA",
    "title": "Nuestra Cultura Organizacional",
    "text": "En Eolo Web, nuestra cultura es el pilar de nuestra excelencia. Impulsamos un ambiente de trabajo comprometido con la calidad, buscando constantemente optimizar cada proceso en el mercado de energía.",
    "image": "/imag/culture-photo.webp"
}', 
'{"layout": "stacked", "align": "center"}', 2);

-- ESTRATEGIA (Cards Grid)
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order) 
VALUES (@home_id, 'cards_grid', 'Marco Estratégico', 
'{
    "title": "Nuestro Marco Estratégico",
    "subtitle": "Definimos el futuro de la energía a través de una visión clara y objetivos compartidos.",
    "cards": [
        {"icon": "target", "title": "Visión", "text": "Ser el referente líder en la distribución de energía sostenible a nivel regional."},
        {"icon": "zap", "title": "Propósito", "text": "Impulsar el desarrollo industrial mediante soluciones energéticas de alta eficiencia."},
        {"icon": "shield-check", "title": "Seguridad", "text": "Mantener estándares rigurosos de seguridad operacional en todos nuestros procesos."},
        {"icon": "users", "title": "Valores", "text": "Integridad, compromiso y trabajo en equipo como ejes de nuestra gestión."}
    ]
}', 
'{"bg": "light"}', 3);

-- CAPITAL HUMANO (People Two Column)
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order) 
VALUES (@home_id, 'people_two_column', 'Capital Humano', 
'{
    "eyebrow": "TALENTO",
    "title": "Nuestro Capital Humano",
    "text": "Contamos con mentes brillantes y profesionales dedicados que transforman los desafíos en oportunidades. Nuestro equipo es la fuerza que impulsa nuestra innovación.",
    "image": "/imag/team-group.webp",
    "features": ["Liderazgo Estratégico", "Excelencia Técnica", "Compromiso Ético", "Enfoque en Resultados"]
}', 
'{"reverse": false}', 4);

-- NOTICIAS (News Grid)
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order) 
VALUES (@home_id, 'news_grid', 'Noticias Recientes', 
'{
    "title": "Noticias Recientes",
    "viewMoreLink": "/noticias"
}', 
'{"bg": "light", "limit": 3}', 5);

-- 4. Create placeholders for other pages
INSERT INTO pages (title, slug, status, layout) VALUES ('Presentación', 'presentacion', 'PUBLISHED', 'default');
INSERT INTO pages (title, slug, status, layout) VALUES ('Nosotros', 'nosotros', 'PUBLISHED', 'default');
INSERT INTO pages (title, slug, status, layout) VALUES ('Comercialización', 'comercializacion', 'PUBLISHED', 'default');
INSERT INTO pages (title, slug, status, layout) VALUES ('Atención a Clientes', 'atencion-a-clientes', 'PUBLISHED', 'default');
INSERT INTO pages (title, slug, status, layout) VALUES ('Contacto', 'solicitar-informacion', 'PUBLISHED', 'default');
