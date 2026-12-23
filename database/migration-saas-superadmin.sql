-- SaaS Super Admin multi-clinic migration for EXISTING live DB (run ONCE in phpMyAdmin).
-- Existing data/users are assigned to clinic 1. Prefer re-running install.php?key=...
-- (idempotent PHP migration + seeds Super Admin) and then deleting install.php.
-- If a statement says "Duplicate column/key", that part is already applied - skip it.
CREATE TABLE IF NOT EXISTS clinics (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, slug VARCHAR(80) NOT NULL UNIQUE,
  owner VARCHAR(160) NULL, phone VARCHAR(40) NULL, email VARCHAR(190) NULL,
  plan_type ENUM('monthly','permanent','trial') NOT NULL DEFAULT 'monthly',
  monthly_fee DECIMAL(10,2) NOT NULL DEFAULT 0, one_time_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('active','paused','expired') NOT NULL DEFAULT 'active',
  billing_start DATE NULL, next_due_date DATE NULL, paid_until DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clinic_payments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, clinic_id BIGINT NOT NULL, amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  method VARCHAR(40) NULL, pay_date DATE NOT NULL, period VARCHAR(80) NULL, note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_cp_clinic(clinic_id, pay_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO clinics (id,name,slug,plan_type,monthly_fee,one_time_fee,status,billing_start,next_due_date,paid_until)
VALUES (1,'City Diagnostic & Clinic','city-diagnostic','monthly',3000,50000,'active',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 MONTH),DATE_ADD(CURDATE(),INTERVAL 1 MONTH))
ON DUPLICATE KEY UPDATE id=id;
ALTER TABLE users MODIFY role ENUM('superadmin','admin','manager','partner','doctor','nurse','reception','lab','patient') NOT NULL DEFAULT 'patient';
ALTER TABLE users ADD COLUMN clinic_id BIGINT NULL;
UPDATE users SET clinic_id=1 WHERE clinic_id IS NULL AND role<>'superadmin';
ALTER TABLE doctors ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE partners ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE patients ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE appointments ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE visits ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE tests ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE lab_reports ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE hard_copy_requests ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE beds ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE admissions ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE nurse_updates ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE tickets ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE invoices ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE invoice_items ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE payments ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE expenses ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE referrals ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE settings ADD COLUMN clinic_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE settings DROP PRIMARY KEY, ADD PRIMARY KEY (clinic_id, setting_key);
ALTER TABLE appointments DROP INDEX uq_serial_per_doctor_day, ADD UNIQUE KEY uq_serial_per_doctor_day (clinic_id, doctor_id, visit_date, serial_no);
-- Then create Super Admin by re-running install.php?key=... (seeds superadmin/super123
-- + paused demo clinic 2) or insert a user with role='superadmin', clinic_id=NULL
-- and a password_hash() value. Change the demo password immediately.
