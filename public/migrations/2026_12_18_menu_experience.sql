-- ============================================================
-- DearMenu migration: menu experience (ads, reviews, order types,
-- item descriptions)
-- MySQL 8.0+ | Idempotent: safe to run more than once.
-- ============================================================

-- 1. menu_items.description
SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu_items' AND COLUMN_NAME = 'description'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE menu_items ADD COLUMN description TEXT NULL AFTER portion_info',
    'SELECT ''menu_items.description already exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. restaurants.service_dine_in / service_takeaway / service_delivery / reviews_enabled
SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'restaurants' AND COLUMN_NAME = 'service_dine_in');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE restaurants ADD COLUMN service_dine_in TINYINT(1) NOT NULL DEFAULT 1', 'SELECT ''service_dine_in exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'restaurants' AND COLUMN_NAME = 'service_takeaway');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE restaurants ADD COLUMN service_takeaway TINYINT(1) NOT NULL DEFAULT 1', 'SELECT ''service_takeaway exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'restaurants' AND COLUMN_NAME = 'service_delivery');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE restaurants ADD COLUMN service_delivery TINYINT(1) NOT NULL DEFAULT 1', 'SELECT ''service_delivery exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'restaurants' AND COLUMN_NAME = 'reviews_enabled');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE restaurants ADD COLUMN reviews_enabled TINYINT(1) NOT NULL DEFAULT 1', 'SELECT ''reviews_enabled exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. restaurant_ads
CREATE TABLE IF NOT EXISTS restaurant_ads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    title VARCHAR(120) NULL,
    body VARCHAR(255) NULL,
    image_url VARCHAR(500) NULL,
    link_url VARCHAR(500) NULL,
    button_text VARCHAR(40) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_restaurant_ads_restaurant (restaurant_id),
    CONSTRAINT fk_restaurant_ads_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. restaurant_reviews
CREATE TABLE IF NOT EXISTS restaurant_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    customer_name VARCHAR(60) NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comment VARCHAR(1000) NULL,
    table_number INT UNSIGNED NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_restaurant_reviews_restaurant (restaurant_id, is_hidden),
    CONSTRAINT fk_restaurant_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
