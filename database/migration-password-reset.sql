-- Migration: forgot / reset password (run ONCE on a live DB that was
-- installed before this feature; fresh installs via install.php already
-- include everything from database/schema.sql).
-- Run in hPanel -> phpMyAdmin -> select the hospital database -> SQL tab.
-- Note: api/password.php also creates password_resets automatically if it
-- is missing; the ALTER below is what enables session invalidation on reset.
-- If the ALTER says "Duplicate column name 'auth_version'", it has already
-- been applied - that is fine, skip it.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS password_resets (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id VARCHAR(40) NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL,
  used_at DATETIME NULL, requested_ip VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pr_user (user_id, created_at), KEY idx_pr_ip (requested_ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE users ADD COLUMN auth_version INT NOT NULL DEFAULT 1;
