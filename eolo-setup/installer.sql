-- Database Schema for Eolo CMS - cPanel Installer

-- Stable lock rows make rate-limit check-and-insert atomic even for an empty bucket.
CREATE TABLE rate_limit_buckets (
    bucket VARCHAR(120) NOT NULL PRIMARY KEY,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket VARCHAR(120) NOT NULL,
    hit_at INT UNSIGNED NOT NULL,
    INDEX idx_rl_bucket_time (bucket, hit_at),
    INDEX idx_rl_hit_at (hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Users Table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('SUPER_ADMIN', 'CLIENT_ADMIN', 'EDITOR', 'VIEWER') DEFAULT 'EDITOR',
    language CHAR(2) DEFAULT NULL,
    status ENUM('ACTIVE', 'INACTIVE', 'BANNED') DEFAULT 'ACTIVE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pages Table
CREATE TABLE pages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    status ENUM('DRAFT', 'PUBLISHED', 'SCHEDULED', 'EXPIRED') DEFAULT 'DRAFT',
    layout VARCHAR(50) DEFAULT 'default',
    sort_order INT NOT NULL DEFAULT 0,
    meta_title VARCHAR(255),
    meta_desc TEXT,
    publish_at DATETIME NULL,
    unpublish_at DATETIME NULL,
    deleted_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    edit_version INT UNSIGNED NOT NULL DEFAULT 1,
    INDEX idx_page_slug (slug),
    INDEX idx_page_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Private editor history. Draft/autosave state never changes public status.
CREATE TABLE page_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    user_id INT NULL,
    version INT UNSIGNED NOT NULL,
    kind ENUM('manual', 'autosave', 'restore') NOT NULL DEFAULT 'manual',
    payload_json LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_page_revisions_page (page_id, created_at),
    INDEX idx_page_revisions_version (page_id, version),
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_autosaves (
    page_id INT NOT NULL,
    user_id INT NOT NULL,
    base_version INT UNSIGNED NOT NULL,
    save_version INT UNSIGNED NOT NULL DEFAULT 1,
    payload_json LONGTEXT NOT NULL,
    saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (page_id,user_id),
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_working_versions (
    page_id INT PRIMARY KEY,
    payload_json LONGTEXT NOT NULL,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sections Table
CREATE TABLE sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    parent_section_id INT NULL,
    parent_slot VARCHAR(16) NULL,
    title VARCHAR(200),
    type VARCHAR(64) NOT NULL,
    sort_order INT DEFAULT 0,
    is_enabled BOOLEAN DEFAULT TRUE,
    settings_json JSON,
    content_json JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
    INDEX idx_section_page_order (page_id, sort_order),
    INDEX idx_section_composition_order (page_id, parent_section_id, parent_slot, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_composition_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    page_id INT NOT NULL,
    operation_id CHAR(36) NOT NULL,
    user_id INT NULL,
    before_json LONGTEXT NOT NULL,
    after_json LONGTEXT NOT NULL,
    undone_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_page_composition_operation (page_id, operation_id),
    KEY idx_page_composition_history (page_id, id, undone_at),
    CONSTRAINT fk_page_composition_history_page FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_composition_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(80) NOT NULL DEFAULT 'general',
    description VARCHAR(500) NOT NULL DEFAULT '',
    schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    composition_json JSON NOT NULL,
    archived_at DATETIME NULL,
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_composition_template_listing (archived_at, category, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_composition_template_versions (
    template_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    schema_version SMALLINT UNSIGNED NOT NULL,
    composition_json JSON NOT NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (template_id, version),
    KEY idx_composition_template_version_date (created_at),
    CONSTRAINT fk_composition_template_version FOREIGN KEY (template_id) REFERENCES page_composition_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Media Folders Table
CREATE TABLE media_folders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    parent_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES media_folders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Media Table
CREATE TABLE media (
    id INT AUTO_INCREMENT PRIMARY KEY,
    file_path VARCHAR(255) NOT NULL,
    url VARCHAR(255) NOT NULL,
    alt VARCHAR(255),
    title VARCHAR(255),
    mime VARCHAR(100),
    kind ENUM('image', 'icon', 'video') NOT NULL DEFAULT 'image',
    size INT,
    thumb_url VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    folder_id INT DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_media_kind (kind),
    INDEX idx_media_deleted_at (deleted_at),
    FOREIGN KEY (folder_id) REFERENCES media_folders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Audit Logs Table
CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(50) NOT NULL, 
    entity VARCHAR(50) NOT NULL, 
    entity_id INT,
    diff_json JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_audit_user (user_id),
    INDEX idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Redirects Table
CREATE TABLE redirects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_path VARCHAR(255) NOT NULL UNIQUE,
    to_url VARCHAR(255) NOT NULL,
    status_code INT DEFAULT 301,
    hits INT DEFAULT 0,
    is_enabled BOOLEAN DEFAULT TRUE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mail Logs Table
CREATE TABLE mail_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    to_email VARCHAR(255) NOT NULL,
    subject VARCHAR(255),
    provider VARCHAR(50) DEFAULT 'mail',
    status VARCHAR(20) DEFAULT 'sent',
    error_message TEXT,
    context JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settings Table
CREATE TABLE settings (
    `key` VARCHAR(50) PRIMARY KEY,
    `value` LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Installed Apps registry. Bundled Apps are registered inactive by the
-- installer after config.php is created; existing sites use migrate_apps.php.
CREATE TABLE IF NOT EXISTS apps (
    slug         VARCHAR(100) NOT NULL,
    name         VARCHAR(150) NOT NULL,
    version      VARCHAR(20)  NOT NULL DEFAULT '0.0.0',
    status       ENUM('active','inactive') NOT NULL DEFAULT 'inactive',
    settings     JSON NULL,
    installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (slug),
    KEY ix_apps_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nav Menus Table
CREATE TABLE nav_menus (
    id INT AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    url VARCHAR(255) NOT NULL,
    parent_id INT DEFAULT NULL,
    page_id INT DEFAULT NULL,
    sort_order INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (parent_id) REFERENCES nav_menus(id) ON DELETE CASCADE,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Login Security core tables. Existing installations use the idempotent
-- database/migrate_login_security.php instead of re-importing this file.
CREATE TABLE IF NOT EXISTS user_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, session_token_hash CHAR(64) NOT NULL,
    ip_hash CHAR(64) NOT NULL, user_agent VARCHAR(255), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at TIMESTAMP NULL,
    revoked_at TIMESTAMP NULL, revoked_reason VARCHAR(80) NULL, auth_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_login_security_session_token (session_token_hash), INDEX ix_login_security_user (user_id),
    INDEX ix_login_security_last_seen (last_seen_at), CONSTRAINT fk_login_security_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS user_mfa (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, secret_ciphertext TEXT NOT NULL, enabled_at TIMESTAMP NULL,
    last_used_step BIGINT UNSIGNED NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_security_mfa_user (user_id), CONSTRAINT fk_login_security_mfa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS auth_challenges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL, user_id INT NOT NULL, session_binding_hash CHAR(64) NOT NULL,
    purpose VARCHAR(32) NOT NULL, expires_at TIMESTAMP NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, consumed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_login_security_challenge_token (token_hash), INDEX ix_login_security_challenge_expiry (expires_at),
    CONSTRAINT fk_login_security_challenge_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS user_recovery_codes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, code_hash VARCHAR(255) NOT NULL, consumed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX ix_login_security_recovery_user (user_id),
    CONSTRAINT fk_login_security_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL, user_id INT NOT NULL, expires_at TIMESTAMP NOT NULL,
    consumed_at TIMESTAMP NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_login_security_reset_token (token_hash), INDEX ix_login_security_reset_expiry (expires_at),
    CONSTRAINT fk_login_security_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS auth_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, event VARCHAR(64) NOT NULL, outcome VARCHAR(24) NOT NULL,
    ip_hmac CHAR(64) NULL, user_agent VARCHAR(255) NULL, request_id CHAR(36) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_login_security_events_date (created_at), INDEX ix_login_security_events_user_date (user_id, created_at), CONSTRAINT fk_login_security_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- SEED INITIAL DATA (Modelo Completo)
INSERT INTO pages (title, slug, status, layout) VALUES ('Inicio', 'inicio', 'PUBLISHED', 'default');
SET @home_id = LAST_INSERT_ID();

INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_hero.jpg', '/imag/demo/nissan-350z/nissan_350z_hero.jpg', 'Nissan 350Z', 'Nissan 350Z', 'image/jpeg', 'image', 616064);
SET @nissan_hero = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_showroom.jpg', '/imag/demo/nissan-350z/nissan_350z_showroom.jpg', 'Nissan 350Z en exposición', 'Nissan 350Z en exposición', 'image/jpeg', 'image', 680214);
SET @nissan_showroom = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_drift.jpg', '/imag/demo/nissan-350z/nissan_350z_drift.jpg', 'Nissan 350Z en pista', 'Nissan 350Z en pista', 'image/jpeg', 'image', 726923);
SET @nissan_drift = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_interior.jpg', '/imag/demo/nissan-350z/nissan_350z_interior.jpg', 'Habitáculo', 'Habitáculo', 'image/jpeg', 'image', 807956);
SET @nissan_interior = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_engine.jpg', '/imag/demo/nissan-350z/nissan_350z_engine.jpg', 'Motor', 'Motor', 'image/jpeg', 'image', 928295);
SET @nissan_engine = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_headlight.jpg', '/imag/demo/nissan-350z/nissan_350z_headlight.jpg', 'Faro delantero', 'Faro delantero', 'image/jpeg', 'image', 831740);
SET @nissan_headlight = LAST_INSERT_ID();
INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES
('imag/demo/nissan-350z/nissan_350z_wheels.jpg', '/imag/demo/nissan-350z/nissan_350z_wheels.jpg', 'Llantas', 'Llantas', 'image/jpeg', 'image', 694221);
SET @nissan_wheels = LAST_INSERT_ID();

INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order)
VALUES (@home_id, 'hero', 'Nissan 350Z', JSON_OBJECT('h1', 'Nissan 350Z', 'subtitle', 'Diseño, motor y pista', 'background_media_id', @nissan_hero, 'cta_text', 'Ver galería', 'cta_url', 'galeria'), '{}', 1);

INSERT INTO nav_menus (label, url, sort_order) VALUES 
('Inicio', '/', 0),
('Presentación', '/presentacion', 1),
('Nosotros', '/nosotros', 2),
('Comercialización', '/comercializacion', 3),
('Atención', '/atencion-a-clientes', 4),
('Contacto', '/solicitar-informacion', 5),
('Galería', '/galeria', 6);

INSERT INTO pages (title, slug, status, layout) VALUES 
('Presentación', 'presentacion', 'PUBLISHED', 'default'),
('Nosotros', 'nosotros', 'PUBLISHED', 'default'),
('Comercialización', 'comercializacion', 'PUBLISHED', 'default'),
('Atención a Clientes', 'atencion-a-clientes', 'PUBLISHED', 'default'),
('Contacto', 'solicitar-informacion', 'PUBLISHED', 'default'),
('Galería', 'galeria', 'PUBLISHED', 'default');

-- Example blocks demonstrate editable content beyond the homepage.
INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order)
SELECT id, 'rich_content', title,
       JSON_OBJECT('html', CASE slug
           WHEN 'presentacion' THEN '<h1>Presentación</h1><p>Presenta aquí tu empresa, los proyectos que desarrolla y las personas a las que atiende.</p>'
           WHEN 'nosotros' THEN '<h1>Nosotros</h1><p>Cuenta la historia de tu equipo y explica los valores que guían su trabajo.</p>'
           WHEN 'comercializacion' THEN '<h1>Comercialización</h1><p>Describe tus productos y servicios para que tus clientes puedan comparar sus opciones.</p>'
           WHEN 'atencion-a-clientes' THEN '<h1>Atención a clientes</h1><p>Publica los canales y horarios en los que tu equipo atiende consultas.</p>'
           WHEN 'solicitar-informacion' THEN '<h1>Contacto</h1><p>Agrega un formulario desde el constructor y elige quién recibirá las consultas.</p>'
       END), JSON_OBJECT(), 1
FROM pages WHERE slug IN ('presentacion', 'nosotros', 'comercializacion', 'atencion-a-clientes', 'solicitar-informacion');

INSERT INTO sections (page_id, type, title, content_json, settings_json, sort_order)
SELECT id, 'image_gallery', 'Galería Nissan 350Z',
       JSON_OBJECT('title', 'Galería Nissan 350Z', 'images', JSON_ARRAY(
           JSON_OBJECT('media_id', @nissan_showroom, 'caption', 'Nissan 350Z en exposición'),
           JSON_OBJECT('media_id', @nissan_drift, 'caption', 'Nissan 350Z en pista'),
           JSON_OBJECT('media_id', @nissan_interior, 'caption', 'Habitáculo'),
           JSON_OBJECT('media_id', @nissan_engine, 'caption', 'Motor'),
           JSON_OBJECT('media_id', @nissan_headlight, 'caption', 'Faro delantero'),
           JSON_OBJECT('media_id', @nissan_wheels, 'caption', 'Llantas')
       )), JSON_OBJECT('columns', 3, 'gap', 'medium'), 2
FROM pages WHERE slug IN ('inicio', 'galeria');

-- Initial Settings
INSERT INTO settings (`key`, `value`) VALUES 
('seo', '{"meta_title": "Eolo Web CMS", "meta_desc": "Galería del Nissan 350Z.", "ga4_id": "", "pixel_id": "", "og_image": "/imag/logo-eolo-web-white.svg", "favicon": "/imag/favicon.png"}'),
('footer', '{"company_text": "Nissan 350Z | Galería de referencia.", "contact": {"email": "", "phone": "", "address": ""}, "social": {"linkedin": "", "x": "", "instagram": "", "facebook": "", "youtube": "", "tiktok": ""}, "sections": {"column1": {"title": "Empresa", "links": []}, "column2": {"title": "Soporte", "links": []}}}'),
('whatsapp', '{"enabled": false, "number": "", "message": "Hola, me gustaría información.", "position": "right", "button_text": "WhatsApp", "appearance_delay": 2}'),
('smtp', '{"host": "", "port": "587", "user": "", "pass": "", "auth": true, "encryption": "tls", "from_email": "", "from_name": "Eolo Web"}'),
('maintenance', '{"enabled": false, "message": "Sitio en mantenimiento.", "bypass_user": "", "bypass_pass": ""}'),
('brand_colors', '{"primary":"#0d47a1","secondary":"#1c2234","accent":"#20c997","bg_body":"#f8fbff","bg_section":"#ffffff","bg_card":"#ffffff","border":"#e2e8f0","text_body":"#1a202c","text_muted":"#5a6a82","text_heading":"#1a202c","link":"#0d47a1","link_hover":"#20c997","btn_primary_bg":"#0d47a1","btn_primary_text":"#ffffff","btn_primary_hover_bg":"#0a3a82","btn_secondary_bg":"#ffffff","btn_secondary_text":"#0d47a1","btn_secondary_hover_bg":"#f1f5f9","footer_bg":"#0d47a1","footer_text":"#e6e7ea","footer_btn_bg":"#20c997","footer_btn_hover":"#17a589"}');
