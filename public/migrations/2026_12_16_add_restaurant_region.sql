-- ============================================================
-- DearMenu migration: add restaurants.region (destination/region)
-- MySQL 8.0+ | Idempotent: safe to run more than once.
--
-- Existing restaurants keep their country/currency/language and
-- receive region = NULL (sensible default, no data loss).
-- ============================================================

SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'restaurants'
      AND COLUMN_NAME = 'region'
);

SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE restaurants ADD COLUMN region VARCHAR(100) NULL DEFAULT NULL AFTER country',
    'SELECT ''restaurants.region already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
