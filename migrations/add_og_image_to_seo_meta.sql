-- Migration: Add og_image column to seo_meta table
-- Required by the per-entity OG image selector feature.
-- Safe to run multiple times (uses IF NOT EXISTS pattern via INFORMATION_SCHEMA check).

SET @dbname = DATABASE();

-- Add og_image column after schema_json if it doesn't exist
SELECT COUNT(*) INTO @col_exists
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = @dbname
  AND TABLE_NAME   = 'seo_meta'
  AND COLUMN_NAME  = 'og_image';

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE seo_meta ADD COLUMN og_image VARCHAR(255) DEFAULT NULL AFTER schema_json',
    'SELECT "Column og_image already exists — skipping." AS info');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
