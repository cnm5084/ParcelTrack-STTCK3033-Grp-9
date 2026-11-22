CREATE DATABASE IF NOT EXISTS parceltrack
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE parceltrack;

CREATE TABLE IF NOT EXISTS users (
  user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(254) NOT NULL UNIQUE,
  phone VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('seller','rider','admin') NOT NULL DEFAULT 'seller',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  must_change_pwd TINYINT(1) NOT NULL DEFAULT 0,
  password_changed_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  INDEX idx_users_role_active(role, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rate_limits (
  limit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('login','tracking') NOT NULL,
  identifier VARCHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rate_window(scope, identifier, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parcels (
  parcel_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tracking_no CHAR(14) NOT NULL UNIQUE,
  seller_id INT UNSIGNED NOT NULL,
  rider_id INT UNSIGNED NULL,
  assigned_by INT UNSIGNED NULL,
  assigned_at DATETIME NULL,
  recipient_name VARCHAR(100) NOT NULL,
  recipient_phone VARCHAR(20) NOT NULL,
  recipient_address VARCHAR(255) NOT NULL,
  weight_kg DECIMAL(5,2) NOT NULL,
  current_status ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed')
    NOT NULL DEFAULT 'Registered',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivered_at DATETIME NULL,
  anonymised_at DATETIME NULL,
  CONSTRAINT fk_parcels_seller FOREIGN KEY(seller_id) REFERENCES users(user_id),
  CONSTRAINT fk_parcels_rider FOREIGN KEY(rider_id) REFERENCES users(user_id),
  CONSTRAINT fk_parcels_assigned_by FOREIGN KEY(assigned_by) REFERENCES users(user_id),
  CONSTRAINT chk_parcel_weight CHECK(weight_kg > 0 AND weight_kg <= 999.99),
  INDEX idx_parcels_seller_created(seller_id, created_at),
  INDEX idx_parcels_status(current_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parcel_status_history (
  history_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parcel_id INT UNSIGNED NOT NULL,
  status ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed') NOT NULL,
  changed_by INT UNSIGNED NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_history_parcel FOREIGN KEY(parcel_id)
    REFERENCES parcels(parcel_id) ON DELETE CASCADE,
  CONSTRAINT fk_history_user FOREIGN KEY(changed_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  INDEX idx_history_parcel_time(parcel_id, changed_at, history_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  event_type ENUM(
    'LOGIN_SUCCESS','LOGIN_FAILED','LOGIN_LOCKED','LOGOUT','PASSWORD_CHANGE',
    'USER_CREATED','USER_DISABLED','PARCEL_REGISTERED','TRACKING_RATE_LIMITED',
    'ACCESS_DENIED','DATA_ANONYMISED','PARCEL_ASSIGNED','STATUS_CHANGE',
    'UPLOAD_ACCEPTED','UPLOAD_REJECTED'
  ) NOT NULL,
  description VARCHAR(255) NULL,
  parcel_id INT UNSIGNED NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY(user_id)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_audit_parcel FOREIGN KEY(parcel_id)
    REFERENCES parcels(parcel_id) ON DELETE SET NULL,
  INDEX idx_audit_created(created_at),
  INDEX idx_audit_event(event_type)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_proofs (
  proof_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parcel_id INT UNSIGNED NOT NULL UNIQUE,
  stored_filename CHAR(36) NOT NULL,
  mime_type ENUM('image/jpeg','image/png') NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_proof_parcel FOREIGN KEY(parcel_id)
    REFERENCES parcels(parcel_id) ON DELETE CASCADE,
  CONSTRAINT fk_proof_user FOREIGN KEY(uploaded_by)
    REFERENCES users(user_id),
  CONSTRAINT chk_proof_size CHECK(file_size > 0 AND file_size <= 5242880)
) ENGINE=InnoDB;

CREATE OR REPLACE VIEW v_public_tracking AS
  SELECT p.tracking_no, h.status, h.changed_at
  FROM parcels p
  JOIN parcel_status_history h ON h.parcel_id = p.parcel_id;

CREATE OR REPLACE VIEW v_dashboard_counts AS
  SELECT current_status AS status, COUNT(*) AS total
  FROM parcels
  GROUP BY current_status;

SHOW FULL TABLES;