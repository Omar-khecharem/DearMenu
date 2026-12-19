-- ============================================================
-- DearMenu SaaS - Database Schema
-- MySQL 8.0+ | Engine: InnoDB
-- ============================================================

CREATE DATABASE IF NOT EXISTS dearmenu
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE dearmenu;

-- ------------------------------------------------------------
-- 1. USERS
-- ------------------------------------------------------------
CREATE TABLE users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    google_id    VARCHAR(255) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. RESTAURANTS
-- ------------------------------------------------------------
CREATE TABLE restaurants (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    name            VARCHAR(150) NOT NULL,
    slug            VARCHAR(150) NOT NULL,
    address         TEXT NOT NULL,
    google_maps_url VARCHAR(1000) NULL DEFAULT NULL,
    country         VARCHAR(50) NOT NULL DEFAULT 'India',
    region          VARCHAR(100) NULL DEFAULT NULL,
    currency_code   VARCHAR(10) NOT NULL DEFAULT 'INR',
    currency_symbol VARCHAR(5) NOT NULL DEFAULT '₹',
    language        VARCHAR(10) NOT NULL DEFAULT 'en',
    order_channel   ENUM('whatsapp','telegram') NOT NULL DEFAULT 'whatsapp',
    phone_number    VARCHAR(20) NOT NULL,
    place_type      ENUM('cafe','restaurant','hotel','bar','ice_cream','juice_corner') NOT NULL,
    menu_preference ENUM('pure_veg','non_veg','both') NOT NULL DEFAULT 'both',
    theme_color     ENUM('forest','terracotta','charcoal','wine','ocean','amber') NOT NULL DEFAULT 'wine',
    promo_active    BOOLEAN NOT NULL DEFAULT TRUE,
    promo_text      TEXT NULL,
    auto_load       BOOLEAN NOT NULL DEFAULT TRUE,
    service_dine_in  TINYINT(1) NOT NULL DEFAULT 1,
    service_takeaway TINYINT(1) NOT NULL DEFAULT 1,
    service_delivery TINYINT(1) NOT NULL DEFAULT 1,
    reviews_enabled  TINYINT(1) NOT NULL DEFAULT 1,
    logo_url        VARCHAR(500) NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_restaurants_slug (slug),
    CONSTRAINT fk_restaurants_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. CATEGORIES
-- ------------------------------------------------------------
CREATE TABLE categories (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    name          VARCHAR(100) NOT NULL,
    sort_order    INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_categories_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. MENU ITEMS
-- ------------------------------------------------------------
CREATE TABLE menu_items (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id   INT UNSIGNED NOT NULL,
    restaurant_id INT UNSIGNED NOT NULL,
    name          VARCHAR(150) NOT NULL,
    portion_info  VARCHAR(100) NULL,
    description   TEXT NULL,
    price         DECIMAL(10,2) NOT NULL,
    is_veg        BOOLEAN NOT NULL DEFAULT TRUE,
    is_available  BOOLEAN NOT NULL DEFAULT TRUE,
    image_url     VARCHAR(500) NULL,
    sizes_json    LONGTEXT NULL,
    is_bestseller TINYINT(1) NOT NULL DEFAULT 0,
    is_recommended TINYINT(1) NOT NULL DEFAULT 0,
    sort_order    INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_menu_items_category
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    CONSTRAINT fk_menu_items_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 5. TABLES (QR-linked physical tables)
-- ------------------------------------------------------------
CREATE TABLE tables (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    table_number  INT UNSIGNED NOT NULL,
    CONSTRAINT fk_tables_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
    UNIQUE KEY uq_tables_restaurant_number (restaurant_id, table_number)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6. ORDERS
-- ------------------------------------------------------------
CREATE TABLE orders (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    table_number  INT UNSIGNED NULL,
    order_type    VARCHAR(20) NOT NULL DEFAULT 'dine_in',
    payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',
    source        VARCHAR(20) NOT NULL DEFAULT 'pos',
    items         JSON NOT NULL,
    total         DECIMAL(10,2) NOT NULL DEFAULT 0,
    status        ENUM('pending','confirmed','preparing','ready','completed','cancelled') NOT NULL DEFAULT 'pending',
    notes         TEXT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 7. RESTAURANT ADS
-- ------------------------------------------------------------
CREATE TABLE restaurant_ads (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id  INT UNSIGNED NOT NULL,
    title          VARCHAR(120) NULL,
    body           VARCHAR(255) NULL,
    image_url      VARCHAR(500) NULL,
    link_url       VARCHAR(500) NULL,
    button_text    VARCHAR(40) NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    sort_order     INT NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_restaurant_ads_restaurant (restaurant_id),
    CONSTRAINT fk_restaurant_ads_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 8. RESTAURANT REVIEWS
-- ------------------------------------------------------------
CREATE TABLE restaurant_reviews (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id  INT UNSIGNED NOT NULL,
    customer_name  VARCHAR(60) NULL,
    rating         TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comment        VARCHAR(1000) NULL,
    table_number   INT UNSIGNED NULL,
    is_hidden      TINYINT(1) NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_restaurant_reviews_restaurant (restaurant_id, is_hidden),
    CONSTRAINT fk_restaurant_reviews_restaurant
        FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- INDEXES (performance)
-- ------------------------------------------------------------
CREATE INDEX idx_categories_restaurant   ON categories(restaurant_id);
CREATE INDEX idx_menu_items_restaurant   ON menu_items(restaurant_id);
CREATE INDEX idx_menu_items_category     ON menu_items(category_id);
CREATE INDEX idx_menu_items_available    ON menu_items(restaurant_id, is_available);
CREATE INDEX idx_restaurants_user        ON restaurants(user_id);
CREATE INDEX idx_orders_restaurant       ON orders(restaurant_id);
CREATE INDEX idx_orders_status           ON orders(status);
