ALTER TABLE users
  ADD COLUMN role VARCHAR(24) NOT NULL DEFAULT 'user' AFTER password_hash,
  ADD COLUMN status VARCHAR(24) NOT NULL DEFAULT 'active' AFTER role,
  ADD COLUMN last_login_at DATETIME NULL AFTER terms_accepted_user_agent;

CREATE INDEX users_role_status_index ON users (role, status);

UPDATE users
SET role = 'admin', status = 'active'
WHERE LOWER(email) = 'paulogayo@proton.me';

CREATE TABLE IF NOT EXISTS site_pageviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_path VARCHAR(160) NOT NULL,
  page_title VARCHAR(190) NULL,
  referrer_host VARCHAR(120) NULL,
  device_type VARCHAR(16) NOT NULL DEFAULT 'desktop',
  visitor_hash CHAR(64) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY site_pageviews_created_index (created_at),
  KEY site_pageviews_path_created_index (page_path, created_at),
  KEY site_pageviews_visitor_created_index (visitor_hash, created_at),
  CONSTRAINT site_pageviews_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
