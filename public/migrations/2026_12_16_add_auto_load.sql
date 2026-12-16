-- ============================================================
-- DearMenu migration: add restaurants.auto_load (Auto Load option)
-- MySQL 8.0+ | Idempotent: safe to run more than once.
--
-- Existing restaurants default to Auto Load enabled (TRUE), which
-- matches the public menu's initial fully-rendered behavior.
-- ============================================================

SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'restaurants'
      AND COLUMN_NAME = 'auto_load'
);

SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE restaurants ADD COLUMN auto_load BOOLEAN NOT NULL DEFAULT TRUE AFTER promo_text',
    'SELECT ''restaurants.auto_load already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
