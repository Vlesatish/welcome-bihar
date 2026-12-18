CREATE TABLE IF NOT EXISTS distributor_rates (
 user_id INT PRIMARY KEY, amount DECIMAL(10,2) NOT NULL,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS distributor_requests (
 id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token CHAR(32) NOT NULL UNIQUE,
 amount DECIMAL(10,2) NOT NULL, destination VARCHAR(120) NOT NULL,
 state ENUM('PENDING','PAID','REJECTED','TRANSFERRED') NOT NULL DEFAULT 'PENDING',
 receipt VARCHAR(80) UNIQUE, reviewed_by INT, reviewed_at DATETIME,
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX(user_id,state),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
-- Run once after PAN setup
UPDATE data_types SET distributor_commission=5 WHERE code='pan_card';
