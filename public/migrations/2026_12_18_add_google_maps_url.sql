-- ============================================================
-- DearMenu migration: add restaurants.google_maps_url
-- MySQL 8.0+ | Idempotent: safe to run more than once.
--
-- Stores the Google Maps link pasted by the restaurant owner in
-- Settings. NULL means fallback to the address-based Maps URL.
-- ============================================================

SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'restaurants'
      AND COLUMN_NAME = 'google_maps_url'
);

SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE restaurants ADD COLUMN google_maps_url VARCHAR(1000) NULL DEFAULT NULL AFTER address',
    'SELECT ''restaurants.google_maps_url already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
