-- ============================================================================
-- SAS Announcements & Information CMS — MySQL schema (XAMPP / phpMyAdmin)
-- Import this file into a database named `sas_cms`.
-- For demo content, open install.php in the browser instead.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS sas_units (
  id INT AUTO_INCREMENT PRIMARY KEY,
  unit_name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  description TEXT NULL,
  contact_details VARCHAR(190) NULL,
  location VARCHAR(190) NULL,
  office_hours VARCHAR(190) NULL,
  services TEXT NULL,
  color VARCHAR(20) DEFAULT '#5eead4',
  icon VARCHAR(40) DEFAULT 'building',
  sort_order INT DEFAULT 0,
  status VARCHAR(20) DEFAULT 'active',
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  email VARCHAR(150) NULL,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'manager',
  unit_id INT NULL,
  status VARCHAR(20) DEFAULT 'active',
  last_login DATETIME NULL,
  created_at DATETIME NULL,
  CONSTRAINT fk_user_unit FOREIGN KEY (unit_id) REFERENCES sas_units(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcement_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  color VARCHAR(20) DEFAULT '#8b5cf6',
  icon VARCHAR(40) DEFAULT 'tags',
  is_active TINYINT(1) DEFAULT 1,
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  unit_id INT NULL,
  category_id INT NULL,
  user_id INT NULL,
  title VARCHAR(220) NOT NULL,
  slug VARCHAR(240) NOT NULL UNIQUE,
  summary VARCHAR(255) NULL,
  content LONGTEXT NOT NULL,
  priority VARCHAR(20) DEFAULT 'normal',
  status VARCHAR(20) DEFAULT 'draft',
  event_date DATE NULL,
  deadline DATE NULL,
  location VARCHAR(190) NULL,
  publish_date DATE NULL,
  expiry_date DATE NULL,
  is_featured TINYINT(1) DEFAULT 0,
  views INT DEFAULT 0,
  published_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_status (status),
  INDEX idx_unit (unit_id),
  INDEX idx_publish (publish_date),
  CONSTRAINT fk_ann_unit FOREIGN KEY (unit_id) REFERENCES sas_units(id) ON DELETE SET NULL,
  CONSTRAINT fk_ann_category FOREIGN KEY (category_id) REFERENCES announcement_categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_ann_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcement_attachments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_id INT NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  file_type VARCHAR(120) NULL,
  file_size INT DEFAULT 0,
  uploaded_at DATETIME NULL,
  CONSTRAINT fk_att_ann FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcement_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_id INT NOT NULL,
  reviewer_id INT NULL,
  decision VARCHAR(20) NOT NULL,
  comments TEXT NULL,
  review_date DATETIME NULL,
  CONSTRAINT fk_rev_ann FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_user FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_id INT NULL,
  title VARCHAR(220) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  start_time VARCHAR(10) NULL,
  end_time VARCHAR(10) NULL,
  location VARCHAR(190) NULL,
  created_at DATETIME NULL,
  CONSTRAINT fk_event_ann FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message VARCHAR(255) NOT NULL,
  link VARCHAR(190) NULL,
  type VARCHAR(20) DEFAULT 'info',
  is_read TINYINT(1) DEFAULT 0,
  created_at DATETIME NULL,
  INDEX idx_notif_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NULL,
  entity_id INT NULL,
  description VARCHAR(255) NULL,
  ip_address VARCHAR(60) NULL,
  created_at DATETIME NULL,
  INDEX idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(80) PRIMARY KEY,
  svalue TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcement_media (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_id INT NOT NULL,
  media_type VARCHAR(10) NOT NULL DEFAULT 'image',
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NULL,
  file_size INT DEFAULT 0,
  sort_order INT DEFAULT 0,
  created_at DATETIME NULL,
  INDEX idx_media_ann (announcement_id),
  CONSTRAINT fk_media_ann FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
