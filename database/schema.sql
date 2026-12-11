-- Database Schema for Eolo Web CMS
SET FOREIGN_KEY_CHECKS = 0;

-- Stable lock rows make rate-limit check-and-insert atomic even for an empty bucket.
DROP TABLE IF EXISTS rate_limit_buckets;
CREATE TABLE rate_limit_buckets (
    bucket VARCHAR(120) NOT NULL PRIMARY KEY,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS rate_limits;
CREATE TABLE rate_limits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket VARCHAR(120) NOT NULL,
    hit_at INT UNSIGNED NOT NULL,
    INDEX idx_rl_bucket_time (bucket, hit_at),
    INDEX idx_rl_hit_at (hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Users Table
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('SUPER_ADMIN', 'CLIENT_ADMIN', 'EDITOR', 'VIEWER') DEFAULT 'EDITOR',
    status ENUM('ACTIVE', 'INACTIVE', 'BANNED') DEFAULT 'ACTIVE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pages Table
DROP TABLE IF EXISTS pages;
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
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    edit_version INT UNSIGNED NOT NULL DEFAULT 1,
    INDEX idx_page_slug (slug),
    INDEX idx_page_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Private editor history and autosaves.
DROP TABLE IF EXISTS page_working_versions;
DROP TABLE IF EXISTS page_autosaves;
DROP TABLE IF EXISTS page_revisions;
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
DROP TABLE IF EXISTS sections;
CREATE TABLE sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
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
    INDEX idx_section_page_order (page_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Media Folders Table
DROP TABLE IF EXISTS media_folders;
CREATE TABLE media_folders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    parent_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES media_folders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Media Table
DROP TABLE IF EXISTS media;
CREATE TABLE media (
    id INT AUTO_INCREMENT PRIMARY KEY,
    file_path VARCHAR(255) NOT NULL,
    url VARCHAR(255) NOT NULL,
    alt VARCHAR(255),
    title VARCHAR(255),
    mime VARCHAR(100),
    kind ENUM('image', 'icon', 'video') NOT NULL DEFAULT 'image',
    processing_status ENUM('completed', 'processing', 'failed') NOT NULL DEFAULT 'completed',
    processing_started_at TIMESTAMP NULL DEFAULT NULL,
    size INT,
    thumb_url VARCHAR(255) DEFAULT NULL,
    webp_url VARCHAR(255) DEFAULT NULL,
    width INT UNSIGNED DEFAULT NULL,
    height INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    folder_id INT DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_media_kind (kind),
    INDEX idx_media_deleted_at (deleted_at),
    FOREIGN KEY (folder_id) REFERENCES media_folders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Audit Logs Table
DROP TABLE IF EXISTS audit_logs;
CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(50) NOT NULL, -- CREATE, UPDATE, DELETE, LOGIN
    entity VARCHAR(50) NOT NULL, -- pages, sections, users
    entity_id INT,
    diff_json JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_audit_user (user_id),
    INDEX idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Core Login Security tables (also created idempotently by
-- database/migrate_login_security.php for existing installations).
CREATE TABLE IF NOT EXISTS user_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
    session_token_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL,
    user_agent VARCHAR(255), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at TIMESTAMP NULL,
    revoked_at TIMESTAMP NULL, revoked_reason VARCHAR(80) NULL,
    auth_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_login_security_session_token (session_token_hash),
    INDEX ix_login_security_user (user_id), INDEX ix_login_security_last_seen (last_seen_at),
    CONSTRAINT fk_login_security_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_mfa (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, secret_ciphertext TEXT NOT NULL,
    enabled_at TIMESTAMP NULL, last_used_step BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_security_mfa_user (user_id),
    CONSTRAINT fk_login_security_mfa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_challenges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL, user_id INT NOT NULL,
    session_binding_hash CHAR(64) NOT NULL, purpose VARCHAR(32) NOT NULL, expires_at TIMESTAMP NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, consumed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_security_challenge_token (token_hash), INDEX ix_login_security_challenge_expiry (expires_at),
    CONSTRAINT fk_login_security_challenge_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_recovery_codes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, code_hash VARCHAR(255) NOT NULL,
    consumed_at TIMESTAMP NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_login_security_recovery_user (user_id),
    CONSTRAINT fk_login_security_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL, user_id INT NOT NULL,
    expires_at TIMESTAMP NOT NULL, consumed_at TIMESTAMP NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_security_reset_token (token_hash), INDEX ix_login_security_reset_expiry (expires_at),
    CONSTRAINT fk_login_security_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, event VARCHAR(64) NOT NULL,
    outcome VARCHAR(24) NOT NULL, ip_hmac CHAR(64) NULL, user_agent VARCHAR(255) NULL,
    request_id CHAR(36) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_login_security_events_date (created_at), INDEX ix_login_security_events_user_date (user_id, created_at),
    CONSTRAINT fk_login_security_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
