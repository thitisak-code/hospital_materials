CREATE TABLE IF NOT EXISTS hm_warehouse_admin (
 user_id INT PRIMARY KEY, warehouse_id INT NOT NULL,
 FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE CASCADE,
 FOREIGN KEY(warehouse_id) REFERENCES hm_warehouses(warehouse_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hm_root_account (
 slot TINYINT PRIMARY KEY, user_id INT NOT NULL UNIQUE,
 FOREIGN KEY(user_id) REFERENCES users(user_id)
) ENGINE=InnoDB;
