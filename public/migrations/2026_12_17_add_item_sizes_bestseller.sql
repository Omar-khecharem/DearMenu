-- Menu Builder: inline sizes (Small/Medium/Large) and bestseller flag
ALTER TABLE menu_items
    ADD COLUMN sizes_json LONGTEXT NULL AFTER image_url,
    ADD COLUMN is_bestseller TINYINT(1) NOT NULL DEFAULT 0 AFTER sizes_json;
