-- Builder prerequisites shared by fresh installations and update.sql.
-- This script is additive and does not insert demo content or reset existing data.
-- Block identifiers are validated by SectionSchema. VARCHAR preserves both
-- historic and current identifiers without an ALTER for each new block.


CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(50) PRIMARY KEY,
    `value` LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS csp_violations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_uri VARCHAR(500),
    blocked_uri VARCHAR(500),
    violated_directive VARCHAR(120),
    source_file VARCHAR(500),
    line_number INT,
    column_number INT,
    user_agent VARCHAR(255),
    ip_hash CHAR(64),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_violation_time (created_at),
    INDEX ix_violation_directive (violated_directive)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redirects (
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

CREATE TABLE IF NOT EXISTS nav_menus (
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

CREATE TABLE IF NOT EXISTS media_folders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    parent_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES media_folders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_revisions (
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

CREATE TABLE IF NOT EXISTS page_autosaves (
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

CREATE TABLE IF NOT EXISTS page_working_versions (
    page_id INT PRIMARY KEY,
    payload_json LONGTEXT NOT NULL,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reusable_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    type VARCHAR(64) NOT NULL,
    settings_json JSON,
    content_json JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_categories (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    slug       VARCHAR(100) NOT NULL,
    parent_id  INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_page_cat_slug (slug),
    INDEX ix_page_cat_parent (parent_id),
    CONSTRAINT fk_page_cat_parent
    FOREIGN KEY (parent_id) REFERENCES page_categories(id)
    ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_page_categories (
    page_id     INT NOT NULL,
    category_id INT NOT NULL,
    PRIMARY KEY (page_id, category_id),
    INDEX ix_ppc_category (category_id),
    CONSTRAINT fk_ppc_page
    FOREIGN KEY (page_id) REFERENCES pages(id)
    ON DELETE CASCADE,
    CONSTRAINT fk_ppc_category
    FOREIGN KEY (category_id) REFERENCES page_categories(id)
    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seo_meta (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    entity_type        VARCHAR(32) NOT NULL,
    entity_id          INT NOT NULL,
    meta_title         VARCHAR(255) NULL,
    meta_description   VARCHAR(320) NULL,
    canonical_url      VARCHAR(255) NULL,
    focus_keyword      VARCHAR(120) NULL,
    og_title           VARCHAR(255) NULL,
    og_description     VARCHAR(320) NULL,
    og_image VARCHAR(255) DEFAULT NULL,
    og_image_id        INT NULL,
    robots_index       TINYINT(1) NOT NULL DEFAULT 1,
    robots_follow      TINYINT(1) NOT NULL DEFAULT 1,
    schema_json        JSON NULL,
    sitemap_priority   DECIMAL(2,1) NULL,
    sitemap_changefreq VARCHAR(12) NULL,
    sitemap_exclude    TINYINT(1) NOT NULL DEFAULT 0,
    score              TINYINT NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_entity (entity_type, entity_id),
    INDEX ix_seo_robots (robots_index),
    INDEX ix_seo_sitemap (sitemap_exclude)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_forms (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(150) NOT NULL,
    slug            VARCHAR(80) NOT NULL UNIQUE,
    description     TEXT NULL,
    recipients      TEXT NULL,
    success_message TEXT NULL,
    email_notify    TINYINT(1) NOT NULL DEFAULT 1,
    is_enabled      TINYINT(1) NOT NULL DEFAULT 1,
    retention_days  INT NOT NULL DEFAULT 365,
    theme_json JSON NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_forms_slug (slug),
    INDEX ix_forms_enabled (is_enabled, deleted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_form_fields (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    form_id         INT NOT NULL,
    field_key       VARCHAR(80) NOT NULL,
    label           VARCHAR(200) NOT NULL,
    field_type      ENUM(
    'text','email','tel','url','number','date',
    'textarea','select','checkbox','radio','hidden','consent','static_text'
    ) NOT NULL DEFAULT 'text',
    placeholder     VARCHAR(200) NULL,
    help_text       TEXT NULL,
    is_required     TINYINT(1) NOT NULL DEFAULT 0,
    sort_order      INT NOT NULL DEFAULT 0,
    options_json    JSON NULL,
    validation_json JSON NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_form_field_key (form_id, field_key),
    INDEX ix_field_form (form_id, sort_order),
    CONSTRAINT fk_field_form FOREIGN KEY (form_id) REFERENCES custom_forms(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_form_submissions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    form_id         INT NOT NULL,
    data_json       JSON NOT NULL,
    ip_hash         CHAR(64) NOT NULL,
    status          ENUM('new','read','replied','spam') NOT NULL DEFAULT 'new',
    email_status    ENUM('skipped','pending','sending','sent','failed') NOT NULL DEFAULT 'skipped',
    email_error     TEXT NULL,
    submission_key  CHAR(48) NULL,
    email_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    email_last_attempt_at DATETIME NULL,
    email_next_attempt_at DATETIME NULL,
    email_delivered_to JSON NULL,
    spam_reason     VARCHAR(120) NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_sub_form_time (form_id, created_at),
    INDEX ix_sub_status (status),
    UNIQUE KEY uq_submission_key (submission_key),
    CONSTRAINT fk_sub_form FOREIGN KEY (form_id) REFERENCES custom_forms(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_icons (
    id                INT NOT NULL AUTO_INCREMENT,
    slug              VARCHAR(80)  NOT NULL,
    label             VARCHAR(120) NOT NULL,
    media_id          INT NOT NULL,
    mime              VARCHAR(40)  NOT NULL,
    sanitized_markup  MEDIUMTEXT   NULL,
    width_px          SMALLINT NULL,
    height_px         SMALLINT NULL,
    use_current_color TINYINT(1)   NOT NULL DEFAULT 1,
    created_by        INT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at        TIMESTAMP    NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_custom_icons_slug (slug),
    KEY ix_custom_icons_deleted (deleted_at),
    CONSTRAINT fk_custom_icons_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS templates (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(150) NOT NULL,
    slug            VARCHAR(100) NOT NULL UNIQUE,
    description     TEXT NULL,
    author          VARCHAR(120) NULL,
    version         VARCHAR(20) DEFAULT '1.0.0',
    min_cms_version VARCHAR(20) NULL,
    schema_version  VARCHAR(20) NULL,
    section_types   JSON NULL,
    scope           JSON NULL,
    folder_path     VARCHAR(255) NOT NULL,
    screenshot      VARCHAR(255) NULL,
    last_installed_at TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_templates_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    parent_id INT DEFAULT NULL,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES blog_categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    content LONGTEXT,
    excerpt TEXT,
    featured_image_id INT DEFAULT NULL,
    status ENUM('draft', 'published', 'scheduled') DEFAULT 'draft',
    show_author TINYINT(1) NOT NULL DEFAULT 1,
    allow_comments TINYINT(1) NOT NULL DEFAULT 1,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    author_id INT NOT NULL,
    views INT DEFAULT 0,
    published_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (featured_image_id) REFERENCES media(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_post_categories (
    post_id INT NOT NULL,
    category_id INT NOT NULL,
    PRIMARY KEY (post_id, category_id),
    FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES blog_categories(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_post_tags (
    post_id INT NOT NULL,
    tag_id INT NOT NULL,
    PRIMARY KEY (post_id, tag_id),
    FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES blog_tags(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    parent_id INT NULL,
    author_name VARCHAR(120) NOT NULL,
    author_email VARCHAR(255) NULL,
    content TEXT NOT NULL,
    status ENUM('pending', 'approved', 'spam') NOT NULL DEFAULT 'pending',
    ip VARCHAR(64) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    KEY ix_blog_comments_status (status, deleted_at),
    KEY ix_blog_comments_post_status (post_id, status, deleted_at),
    CONSTRAINT fk_blog_comments_post FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_blog_comments_parent FOREIGN KEY (parent_id) REFERENCES blog_comments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS apps (
    slug VARCHAR(100) PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    version VARCHAR(20) NOT NULL DEFAULT '0.0.0',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'inactive',
    settings JSON NULL,
    installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_apps_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @eolo_ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sections' AND COLUMN_NAME='type' AND DATA_TYPE='enum'), 'ALTER TABLE sections MODIFY COLUMN type VARCHAR(64) NOT NULL', 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reusable_sections' AND COLUMN_NAME='type' AND DATA_TYPE='enum'), 'ALTER TABLE reusable_sections MODIFY COLUMN type VARCHAR(64) NOT NULL', 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='sections' AND COLUMN_NAME='reusable_id'), NULL, 'ADD COLUMN reusable_id INT NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='sections' AND COLUMN_NAME='deleted_at'), NULL, 'ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE sections ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='pages' AND COLUMN_NAME='edit_version'), NULL, 'ADD COLUMN edit_version INT UNSIGNED NOT NULL DEFAULT 1'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='pages' AND COLUMN_NAME='sort_order'), NULL, 'ADD COLUMN sort_order INT NOT NULL DEFAULT 0'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='pages' AND COLUMN_NAME='deleted_at'), NULL, 'ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='pages' AND COLUMN_NAME='publish_at'), NULL, 'ADD COLUMN publish_at DATETIME NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='pages' AND COLUMN_NAME='unpublish_at'), NULL, 'ADD COLUMN unpublish_at DATETIME NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE pages ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='nav_menus' AND COLUMN_NAME='page_id'), NULL, 'ADD COLUMN page_id INT NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='nav_menus' AND COLUMN_NAME='deleted_at'), NULL, 'ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='nav_menus' AND COLUMN_NAME='icon'), NULL, 'ADD COLUMN icon VARCHAR(120) DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='nav_menus' AND COLUMN_NAME='target_blank'), NULL, 'ADD COLUMN target_blank TINYINT(1) NOT NULL DEFAULT 0'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE nav_menus ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='kind'), NULL, 'ADD COLUMN kind ENUM(''image'',''icon'',''video'') NOT NULL DEFAULT ''image'''),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='thumb_url'), NULL, 'ADD COLUMN thumb_url VARCHAR(255) NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='folder_id'), NULL, 'ADD COLUMN folder_id INT NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='deleted_at'), NULL, 'ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='processing_status'), NULL, 'ADD COLUMN processing_status ENUM(''completed'',''processing'',''failed'') NOT NULL DEFAULT ''completed'''),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='media' AND COLUMN_NAME='processing_started_at'), NULL, 'ADD COLUMN processing_started_at DATETIME NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE media ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='seo_meta' AND COLUMN_NAME='og_image'), NULL, 'ADD COLUMN og_image VARCHAR(255) DEFAULT NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE seo_meta ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_forms' AND COLUMN_NAME='theme_json'), NULL, 'ADD COLUMN theme_json JSON NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE custom_forms ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='submission_key'), NULL, 'ADD COLUMN submission_key CHAR(48) NULL, ADD UNIQUE KEY uq_submission_key (submission_key)'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='email_attempts'), NULL, 'ADD COLUMN email_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='email_last_attempt_at'), NULL, 'ADD COLUMN email_last_attempt_at DATETIME NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='email_next_attempt_at'), NULL, 'ADD COLUMN email_next_attempt_at DATETIME NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='email_delivered_to'), NULL, 'ADD COLUMN email_delivered_to JSON NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='spam_reason'), NULL, 'ADD COLUMN spam_reason VARCHAR(120) NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE custom_form_submissions ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='blog_posts' AND COLUMN_NAME='show_author'), NULL, 'ADD COLUMN show_author TINYINT(1) NOT NULL DEFAULT 1'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='blog_posts' AND COLUMN_NAME='allow_comments'), NULL, 'ADD COLUMN allow_comments TINYINT(1) NOT NULL DEFAULT 1'),
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='blog_posts' AND COLUMN_NAME='deleted_at'), NULL, 'ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE blog_posts ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='blog_categories' AND COLUMN_NAME='description'), NULL, 'ADD COLUMN description TEXT NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE blog_categories ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='blog_tags' AND COLUMN_NAME='description'), NULL, 'ADD COLUMN description TEXT NULL'));
SET @eolo_ddl = IF(@eolo_additions <> '', CONCAT('ALTER TABLE blog_tags ', @eolo_additions), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_ddl = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='nav_menus' AND COLUMN_NAME='icon' AND CHARACTER_MAXIMUM_LENGTH<120), 'ALTER TABLE nav_menus MODIFY COLUMN icon VARCHAR(120) DEFAULT NULL', 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


-- Append enum values when needed. Preserve every existing enum member.


SET @eolo_column_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pages' AND COLUMN_NAME='status' AND DATA_TYPE='enum');

SET @eolo_members = CONCAT(IF(LOCATE(QUOTE('SCHEDULED'), @eolo_column_type)=0, CONCAT(',', QUOTE('SCHEDULED')), ''), IF(LOCATE(QUOTE('EXPIRED'), @eolo_column_type)=0, CONCAT(',', QUOTE('EXPIRED')), ''));

SET @eolo_ddl = IF(@eolo_members <> '', CONCAT('ALTER TABLE pages MODIFY COLUMN status ', LEFT(@eolo_column_type, CHAR_LENGTH(@eolo_column_type)-1), @eolo_members, ') DEFAULT ''DRAFT'''), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;

-- Older installers created these links before assigning their page IDs.
-- Keep the stored URL (including the home alias), menu label and visibility.
UPDATE nav_menus AS m
JOIN pages AS p ON (m.url = CONCAT('/', p.slug) OR (m.url = '/' AND p.slug = 'inicio'))
SET m.page_id = p.id
WHERE m.page_id IS NULL AND p.deleted_at IS NULL
  AND p.status = 'PUBLISHED'
  AND p.slug IN ('inicio', 'presentacion', 'nosotros', 'comercializacion', 'atencion-a-clientes', 'solicitar-informacion', 'galeria');


SET @eolo_column_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='media' AND COLUMN_NAME='kind' AND DATA_TYPE='enum');

SET @eolo_members = CONCAT(IF(LOCATE(QUOTE('icon'), @eolo_column_type)=0, CONCAT(',', QUOTE('icon')), ''), IF(LOCATE(QUOTE('video'), @eolo_column_type)=0, CONCAT(',', QUOTE('video')), ''));

SET @eolo_ddl = IF(@eolo_members <> '', CONCAT('ALTER TABLE media MODIFY COLUMN kind ', LEFT(@eolo_column_type, CHAR_LENGTH(@eolo_column_type)-1), @eolo_members, ') NOT NULL DEFAULT ''image'''), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_column_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='blog_posts' AND COLUMN_NAME='status' AND DATA_TYPE='enum');

SET @eolo_members = CONCAT(IF(LOCATE(QUOTE('scheduled'), @eolo_column_type)=0, CONCAT(',', QUOTE('scheduled')), ''), '');

SET @eolo_ddl = IF(@eolo_members <> '', CONCAT('ALTER TABLE blog_posts MODIFY COLUMN status ', LEFT(@eolo_column_type, CHAR_LENGTH(@eolo_column_type)-1), @eolo_members, ') DEFAULT ''draft'''), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_column_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='custom_form_submissions' AND COLUMN_NAME='email_status' AND DATA_TYPE='enum');

SET @eolo_members = CONCAT(IF(LOCATE(QUOTE('sending'), @eolo_column_type)=0, CONCAT(',', QUOTE('sending')), ''), '');

SET @eolo_ddl = IF(@eolo_members <> '', CONCAT('ALTER TABLE custom_form_submissions MODIFY COLUMN email_status ', LEFT(@eolo_column_type, CHAR_LENGTH(@eolo_column_type)-1), @eolo_members, ') NOT NULL DEFAULT ''skipped'''), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


SET @eolo_ddl = IF(NOT EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sections' AND COLUMN_NAME='reusable_id' AND REFERENCED_TABLE_NAME='reusable_sections')
    AND NOT EXISTS (SELECT 1 FROM sections s LEFT JOIN reusable_sections r ON r.id=s.reusable_id WHERE s.reusable_id IS NOT NULL AND r.id IS NULL), 'ALTER TABLE sections ADD CONSTRAINT fk_section_reusable FOREIGN KEY (reusable_id) REFERENCES reusable_sections(id) ON DELETE SET NULL', 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;


-- Adopt the editor's per-user key without deleting owned autosaves.
SET @eolo_legacy_autosaves = NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='page_autosaves' AND COLUMN_NAME='save_version');
DELETE FROM page_autosaves WHERE @eolo_legacy_autosaves AND user_id IS NULL;
SET @eolo_owner_fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='page_autosaves' AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='users' LIMIT 1);
SET @eolo_ddl = IF(@eolo_legacy_autosaves, CONCAT('ALTER TABLE page_autosaves ',
    IF(@eolo_owner_fk IS NULL, '', CONCAT('DROP FOREIGN KEY `', REPLACE(@eolo_owner_fk, '`', '``'), '`, ')),
    'DROP PRIMARY KEY, MODIFY user_id INT NOT NULL, ADD PRIMARY KEY (page_id,user_id), ',
    'ADD save_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER base_version, ',
    'ADD CONSTRAINT fk_page_autosaves_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'), 'DO 0');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;

-- -----------------------------------------------------------------------------
-- Tablas que antes solo creaban migraciones manuales (idempotente).
-- Una instalación limpia ya no depende de ejecutar database/migrate_*.php.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS seo_404_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    path        VARCHAR(255) NOT NULL,
    hits        INT NOT NULL DEFAULT 1,
    referer     VARCHAR(255) NULL,
    resolved    TINYINT(1) NOT NULL DEFAULT 0,
    last_seen   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_404_path (path),
    INDEX ix_404_resolved (resolved, hits)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seo_keywords (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    keyword      VARCHAR(160) NOT NULL,
    target_url   VARCHAR(255) NULL,
    intent       ENUM('informativa','comercial','transaccional','local','marca') NULL,
    priority     ENUM('alta','media','baja') NOT NULL DEFAULT 'media',
    volume       INT NULL,
    difficulty   INT NULL,
    current_pos  INT NULL,
    target_pos   INT NULL,
    review_date  DATE NULL,
    notes        TEXT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_keyword (keyword),
    INDEX ix_kw_priority (priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS license_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    status VARCHAR(32) NULL,
    last_check_at DATETIME NULL,
    last_success_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    updated_at DATETIME NULL,
    CONSTRAINT chk_license_state_single_row CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Media variants (WebP) + intrinsic dimensions (idempotente).
SET @eolo_media_has = EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='media' AND COLUMN_NAME='webp_url');
SET @eolo_ddl = IF(@eolo_media_has, 'DO 0', 'ALTER TABLE media ADD COLUMN webp_url VARCHAR(255) NULL AFTER thumb_url');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;

SET @eolo_media_has = EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='media' AND COLUMN_NAME='width');
SET @eolo_ddl = IF(@eolo_media_has, 'DO 0', 'ALTER TABLE media ADD COLUMN width INT UNSIGNED NULL AFTER webp_url');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;

SET @eolo_media_has = EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='media' AND COLUMN_NAME='height');
SET @eolo_ddl = IF(@eolo_media_has, 'DO 0', 'ALTER TABLE media ADD COLUMN height INT UNSIGNED NULL AFTER width');
PREPARE eolo_builder_stmt FROM @eolo_ddl;
EXECUTE eolo_builder_stmt;
DEALLOCATE PREPARE eolo_builder_stmt;
