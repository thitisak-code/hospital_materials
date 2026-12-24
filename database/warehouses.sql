CREATE TABLE IF NOT EXISTS hm_warehouses (
 warehouse_id INT AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(50) NOT NULL UNIQUE, name VARCHAR(150) NOT NULL,
 location VARCHAR(150) NOT NULL DEFAULT '', phone VARCHAR(50) NOT NULL DEFAULT '',
 active TINYINT NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO hm_warehouses (warehouse_id,code,name,location,phone)
 SELECT 1,unit_code,unit_name,COALESCE(location,''),COALESCE(phone,'') FROM units WHERE unit_id=1
 ON DUPLICATE KEY UPDATE warehouse_id=hm_warehouses.warehouse_id;
CREATE TABLE IF NOT EXISTS hm_warehouse_units (
 unit_id INT PRIMARY KEY, warehouse_id INT NOT NULL,
 FOREIGN KEY (unit_id) REFERENCES units(unit_id) ON DELETE CASCADE,
 FOREIGN KEY (warehouse_id) REFERENCES hm_warehouses(warehouse_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hm_request_source (
 requisition_id INT PRIMARY KEY, warehouse_id INT NOT NULL,
 FOREIGN KEY (requisition_id) REFERENCES requisitions(requisition_id),
 FOREIGN KEY (warehouse_id) REFERENCES hm_warehouses(warehouse_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hm_warehouse_stock (
 warehouse_id INT NOT NULL, material_id INT NOT NULL, quantity INT NOT NULL DEFAULT 0,
 PRIMARY KEY(warehouse_id,material_id),
 FOREIGN KEY (warehouse_id) REFERENCES hm_warehouses(warehouse_id),
 FOREIGN KEY (material_id) REFERENCES materials(material_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hm_warehouse_log (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,warehouse_id INT NOT NULL,material_id INT NOT NULL,
 change_qty INT NOT NULL,balance INT NOT NULL,unit_price DECIMAL(12,2) NOT NULL,
 reference_no VARCHAR(100) NOT NULL,reason VARCHAR(255) NOT NULL,actor INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(warehouse_id,reference_no,material_id),
 FOREIGN KEY (warehouse_id) REFERENCES hm_warehouses(warehouse_id),
 FOREIGN KEY (material_id) REFERENCES materials(material_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS hm_account_state (
 user_id INT PRIMARY KEY,active TINYINT NOT NULL DEFAULT 1,revision INT NOT NULL DEFAULT 0,
 FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hm_admin_audit (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,actor INT NOT NULL,action_name VARCHAR(60) NOT NULL,
 detail VARCHAR(500) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
