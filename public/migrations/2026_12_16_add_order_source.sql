-- ============================================================
-- DearMenu migration: add orders.source (pos, whatsapp, telegram...)
-- MySQL 8.0+ | Idempotent: safe to run more than once.
-- ============================================================

SET @source_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'source'
);

SET @sql := IF(
    @source_exists = 0,
    'ALTER TABLE orders ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT ''pos'' AFTER payment_method',
    'SELECT ''orders.source already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
