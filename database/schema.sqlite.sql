-- SQLite schema used by install.php for the zero-setup preview.
CREATE TABLE IF NOT EXISTS sas_units (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  unit_name TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  description TEXT,
  contact_details TEXT,
  location TEXT,
  office_hours TEXT,
  services TEXT,
  color TEXT DEFAULT '#5eead4',
  icon TEXT DEFAULT 'building',
  sort_order INTEGER DEFAULT 0,
  status TEXT DEFAULT 'active',
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  full_name TEXT NOT NULL,
  username TEXT NOT NULL UNIQUE,
  email TEXT,
  password TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'manager',
  unit_id INTEGER REFERENCES sas_units(id) ON DELETE SET NULL,
  status TEXT DEFAULT 'active',
  last_login TEXT,
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS announcement_categories (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  category_name TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  description TEXT,
  color TEXT DEFAULT '#8b5cf6',
  icon TEXT DEFAULT 'tags',
  is_active INTEGER DEFAULT 1,
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  unit_id INTEGER REFERENCES sas_units(id) ON DELETE SET NULL,
  category_id INTEGER REFERENCES announcement_categories(id) ON DELETE SET NULL,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  title TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  summary TEXT,
  content TEXT NOT NULL,
  priority TEXT DEFAULT 'normal',
  status TEXT DEFAULT 'draft',
  event_date TEXT,
  deadline TEXT,
  location TEXT,
  publish_date TEXT,
  expiry_date TEXT,
  is_featured INTEGER DEFAULT 0,
  views INTEGER DEFAULT 0,
  published_at TEXT,
  created_at TEXT,
  updated_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_status ON announcements(status);
CREATE INDEX IF NOT EXISTS idx_unit ON announcements(unit_id);
CREATE INDEX IF NOT EXISTS idx_publish ON announcements(publish_date);

CREATE TABLE IF NOT EXISTS announcement_attachments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER NOT NULL REFERENCES announcements(id) ON DELETE CASCADE,
  file_name TEXT NOT NULL,
  file_path TEXT NOT NULL,
  file_type TEXT,
  file_size INTEGER DEFAULT 0,
  uploaded_at TEXT
);

CREATE TABLE IF NOT EXISTS announcement_reviews (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER NOT NULL REFERENCES announcements(id) ON DELETE CASCADE,
  reviewer_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  decision TEXT NOT NULL,
  comments TEXT,
  review_date TEXT
);

CREATE TABLE IF NOT EXISTS events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER REFERENCES announcements(id) ON DELETE CASCADE,
  title TEXT NOT NULL,
  start_date TEXT NOT NULL,
  end_date TEXT,
  start_time TEXT,
  end_time TEXT,
  location TEXT,
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  message TEXT NOT NULL,
  link TEXT,
  type TEXT DEFAULT 'info',
  is_read INTEGER DEFAULT 0,
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER,
  action TEXT NOT NULL,
  entity TEXT,
  entity_id INTEGER,
  description TEXT,
  ip_address TEXT,
  created_at TEXT
);

CREATE TABLE IF NOT EXISTS settings (
  skey TEXT PRIMARY KEY,
  svalue TEXT
);

CREATE TABLE IF NOT EXISTS announcement_media (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER NOT NULL,
  media_type TEXT NOT NULL DEFAULT 'image',
  file_name TEXT NOT NULL,
  file_path TEXT NOT NULL,
  mime_type TEXT,
  file_size INTEGER DEFAULT 0,
  sort_order INTEGER DEFAULT 0,
  created_at TEXT,
  FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_media_ann ON announcement_media(announcement_id);
