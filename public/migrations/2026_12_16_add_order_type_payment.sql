-- ============================================================
-- DearMenu migration: add orders.order_type + orders.payment_method
-- MySQL 8.0+ | Idempotent: safe to run more than once.
-- ============================================================

SET @order_type_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'order_type'
);

SET @sql := IF(
    @order_type_exists = 0,
    'ALTER TABLE orders ADD COLUMN order_type VARCHAR(20) NOT NULL DEFAULT ''dine_in'' AFTER table_number',
    'SELECT ''orders.order_type already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @payment_method_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'payment_method'
);

SET @sql := IF(
    @payment_method_exists = 0,
    'ALTER TABLE orders ADD COLUMN payment_method VARCHAR(20) NOT NULL DEFAULT ''cash'' AFTER order_type',
    'SELECT ''orders.payment_method already exists'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
