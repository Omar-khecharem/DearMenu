-- ============================================================
-- DearMenu migration: add menu_items.sort_order
-- MySQL 8.0+ | Idempotent: safe to run more than once.
--
-- Required to preserve saved item sorting in the public menu API.
-- Existing items receive sort_order = 0 and keep id ordering.
-- ============================================================

SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'menu_items'
      AND COLUMN_NAME = 'sort_order'
);

SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE menu_items ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER image_url',
    'SELECT ''menu_items.sort_order already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
