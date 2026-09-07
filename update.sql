UPDATE users SET password_hash='$2y$12$R4l8Q15Uelh05BSd9JPkc..QujpwinW81W7NgtoEGGhhWJBSWTv3G' WHERE email='demo@dearmenu.com';

-- Add sort_order to menu_items for drag & drop reordering
ALTER TABLE menu_items ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER is_available;
CREATE INDEX idx_menu_items_sort ON menu_items(restaurant_id, category_id, sort_order);
