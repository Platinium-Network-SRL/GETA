-- Registratura - schema bazei de date (MariaDB 10.6+)
SET NAMES utf8mb4;

CREATE TABLE departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  code VARCHAR(20) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
  role_id INT UNSIGNED NOT NULL,
  permission VARCHAR(40) NOT NULL,
  PRIMARY KEY (role_id, permission),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  email_notify TINYINT(1) NOT NULL DEFAULT 1,
  totp_secret VARCHAR(255) NULL COMMENT 'criptat cu app_key',
  totp_last_step BIGINT NOT NULL DEFAULT 0,
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (role_id) REFERENCES roles(id),
  FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  at DATETIME NOT NULL,
  KEY (username, at), KEY (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  prefix VARCHAR(12) NOT NULL DEFAULT '' COMMENT 'afisat inaintea numarului, ex. HR-15',
  allow_in TINYINT(1) NOT NULL DEFAULT 1,
  allow_out TINYINT(1) NOT NULL DEFAULT 1,
  allow_int TINYINT(1) NOT NULL DEFAULT 1,
  restricted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = doar utilizatorii din register_access',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE register_access (
  register_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (register_id, user_id),
  FOREIGN KEY (register_id) REFERENCES registers(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE register_years (
  register_id INT UNSIGNED NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  closed_at DATETIME NULL,
  closed_by INT UNSIGNED NULL,
  PRIMARY KEY (register_id, year),
  FOREIGN KEY (register_id) REFERENCES registers(id),
  FOREIGN KEY (closed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE doc_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  due_days SMALLINT UNSIGNED NULL COMMENT 'termen implicit de solutionare',
  retention_years SMALLINT UNSIGNED NULL COMMENT 'NULL = permanent / nestabilit',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE correspondents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  tax_id VARCHAR(20) NOT NULL DEFAULT '',
  kind ENUM('companie','institutie','persoana') NOT NULL DEFAULT 'companie',
  address VARCHAR(255) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  notes VARCHAR(500) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  KEY (name), KEY (tax_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  register_id INT UNSIGNED NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  number INT UNSIGNED NOT NULL,
  direction ENUM('IN','OUT','INT') NOT NULL,
  reg_date DATETIME NOT NULL COMMENT 'momentul inregistrarii, stabilit de server',
  handled_date DATE NULL COMMENT 'data primirii / expedierii',
  doc_type_id INT UNSIGNED NULL,
  correspondent_id INT UNSIGNED NULL,
  correspondent_name VARCHAR(190) NOT NULL DEFAULT '',
  ext_number VARCHAR(60) NOT NULL DEFAULT '',
  ext_date DATE NULL,
  subject VARCHAR(500) NOT NULL,
  description TEXT NOT NULL,
  keywords VARCHAR(500) NOT NULL DEFAULT '',
  channel ENUM('','posta','curier','email','personal','fax','portal') NOT NULL DEFAULT '',
  tracking_no VARCHAR(80) NOT NULL DEFAULT '',
  pages SMALLINT UNSIGNED NULL,
  annexes SMALLINT UNSIGNED NULL,
  confidentiality ENUM('normal','confidential') NOT NULL DEFAULT 'normal',
  status ENUM('inregistrat','repartizat','in_lucru','finalizat','clasat','anulat') NOT NULL DEFAULT 'inregistrat',
  department_id INT UNSIGNED NULL,
  assigned_user_id INT UNSIGNED NULL,
  due_date DATE NULL,
  completed_at DATETIME NULL,
  resolution TEXT NOT NULL,
  dossier VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'indicativ dosar',
  location VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'locul originalului: raft, biblioraft',
  retention_until DATE NULL,
  purged_at DATETIME NULL,
  cancel_reason VARCHAR(500) NOT NULL DEFAULT '',
  search_text MEDIUMTEXT NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_number (register_id, year, number),
  KEY (reg_date), KEY (status, due_date), KEY (assigned_user_id, status), KEY (department_id, status),
  KEY (correspondent_id), KEY (direction, reg_date), KEY (created_by), KEY (retention_until), KEY (ext_number),
  FULLTEXT KEY ft_search (search_text),
  FOREIGN KEY (register_id) REFERENCES registers(id),
  FOREIGN KEY (doc_type_id) REFERENCES doc_types(id),
  FOREIGN KEY (correspondent_id) REFERENCES correspondents(id),
  FOREIGN KEY (department_id) REFERENCES departments(id),
  FOREIGN KEY (assigned_user_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_viewers (
  document_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (document_id, user_id), KEY (user_id),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE document_links (
  document_id INT UNSIGNED NOT NULL,
  related_id INT UNSIGNED NOT NULL,
  kind ENUM('raspuns','conex') NOT NULL DEFAULT 'conex' COMMENT 'raspuns: document_id raspunde la related_id',
  PRIMARY KEY (document_id, related_id), KEY (related_id),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (related_id) REFERENCES documents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_id INT UNSIGNED NOT NULL,
  from_user_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  note VARCHAR(1000) NOT NULL DEFAULT '',
  due_date DATE NULL,
  created_at DATETIME NOT NULL,
  KEY (document_id),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (from_user_id) REFERENCES users(id),
  FOREIGN KEY (department_id) REFERENCES departments(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (document_id),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attachments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_id INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_path VARCHAR(120) NOT NULL,
  mime VARCHAR(120) NOT NULL,
  size BIGINT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  deleted_reason VARCHAR(255) NOT NULL DEFAULT '',
  index_status ENUM('pending','ok','empty','error') NOT NULL DEFAULT 'pending',
  content_raw MEDIUMTEXT NULL,
  content_text MEDIUMTEXT NULL COMMENT 'text normalizat pentru cautare',
  KEY (document_id), KEY (index_status),
  FULLTEXT KEY ft_content (content_text),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  document_id INT UNSIGNED NULL,
  message VARCHAR(500) NOT NULL,
  dedupe VARCHAR(80) NULL,
  created_at DATETIME NOT NULL,
  read_at DATETIME NULL,
  emailed_at DATETIME NULL,
  UNIQUE KEY (user_id, dedupe), KEY (user_id, read_at), KEY (emailed_at),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (document_id) REFERENCES documents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE saved_searches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  query VARCHAR(1500) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  name VARCHAR(60) PRIMARY KEY,
  value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  user_id INT UNSIGNED NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(30) NOT NULL DEFAULT '',
  entity_id INT UNSIGNED NULL,
  details TEXT NOT NULL,
  prev_hash CHAR(64) NOT NULL,
  hash CHAR(64) NOT NULL,
  KEY (entity, entity_id), KEY (at), KEY (user_id), KEY (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_head (
  id TINYINT UNSIGNED PRIMARY KEY,
  last_id BIGINT UNSIGNED NOT NULL,
  last_hash CHAR(64) NOT NULL
) ENGINE=InnoDB;
INSERT INTO audit_head VALUES (1, 0, REPEAT('0', 64));

-- Reguli impuse de baza de date, nu doar de aplicatie. Utilizatorul aplicatiei nu are
-- drept de TRIGGER/ALTER/DROP, deci nu le poate ocoli.
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jurnalul de audit nu poate fi modificat';
CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_log FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jurnalul de audit nu poate fi sters';
CREATE TRIGGER documents_no_delete BEFORE DELETE ON documents FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inregistrarile nu se sterg, se anuleaza';
DELIMITER //
CREATE TRIGGER documents_fixed_number BEFORE UPDATE ON documents FOR EACH ROW
BEGIN
  IF NEW.number <> OLD.number OR NEW.year <> OLD.year OR NEW.register_id <> OLD.register_id
     OR NEW.direction <> OLD.direction OR NEW.reg_date <> OLD.reg_date OR NEW.created_by <> OLD.created_by THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Numarul si data inregistrarii nu pot fi modificate';
  END IF;
END//
DELIMITER ;
