-- ============================================================
-- DearMenu migration: add menu_items.is_recommended
-- MySQL 8.0+ | Idempotent: safe to run more than once.
-- ============================================================

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu_items' AND COLUMN_NAME = 'is_recommended'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE menu_items ADD COLUMN is_recommended TINYINT(1) NOT NULL DEFAULT 0 AFTER is_bestseller',
    'SELECT ''menu_items.is_recommended already exists'' AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
