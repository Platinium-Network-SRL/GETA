-- Evidența contractelor. Se poate rula de mai multe ori: nu modifică ce există deja.
CREATE TABLE IF NOT EXISTS contracts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(60) NOT NULL DEFAULT '' COMMENT 'numarul intern al contractului',
  partner_number VARCHAR(60) NOT NULL DEFAULT '' COMMENT 'numarul contractului la partener',
  correspondent_id INT UNSIGNED NULL,
  partner_name VARCHAR(200) NOT NULL,
  side ENUM('furnizor','client','altul') NOT NULL DEFAULT 'furnizor' COMMENT 'rolul partenerului',
  subject VARCHAR(500) NOT NULL COMMENT 'obiectul contractului',
  sign_date DATE NULL,
  start_date DATE NULL,
  end_date DATE NULL COMMENT 'NULL = durata nedeterminata',
  auto_renew TINYINT(1) NOT NULL DEFAULT 0,
  renew_months SMALLINT UNSIGNED NULL,
  notice_days SMALLINT UNSIGNED NULL COMMENT 'termenul de denuntare, in zile inainte de expirare',
  alert_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  value DECIMAL(15,2) NULL,
  currency CHAR(3) NOT NULL DEFAULT 'RON',
  billing VARCHAR(20) NOT NULL DEFAULT '',
  guarantees TEXT NOT NULL,
  department_id INT UNSIGNED NULL,
  responsible_id INT UNSIGNED NULL,
  status ENUM('activ','incetat','reziliat') NOT NULL DEFAULT 'activ',
  closed_date DATE NULL,
  notes TEXT NOT NULL,
  custom LONGTEXT NOT NULL COMMENT 'campurile definite de administrator, JSON',
  search_text TEXT NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY (status, end_date), KEY (responsible_id), KEY (department_id), KEY (correspondent_id),
  FULLTEXT KEY ft_search (search_text),
  FOREIGN KEY (correspondent_id) REFERENCES correspondents(id),
  FOREIGN KEY (department_id) REFERENCES departments(id),
  FOREIGN KEY (responsible_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contract_fields (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(80) NOT NULL,
  kind ENUM('text','textarea','number','date','select','checkbox') NOT NULL DEFAULT 'text',
  options TEXT NOT NULL COMMENT 'variantele pentru select, cate una pe rand',
  required TINYINT(1) NOT NULL DEFAULT 0,
  sort SMALLINT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contract_documents (
  contract_id INT UNSIGNED NOT NULL,
  document_id INT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'altul',
  added_by INT UNSIGNED NOT NULL,
  added_at DATETIME NOT NULL,
  PRIMARY KEY (contract_id, document_id), KEY (document_id),
  FOREIGN KEY (contract_id) REFERENCES contracts(id),
  FOREIGN KEY (document_id) REFERENCES documents(id),
  FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contract_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contract_id INT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'altul',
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
  content_text MEDIUMTEXT NULL,
  KEY (contract_id), KEY (index_status),
  FULLTEXT KEY ft_content (content_text),
  FOREIGN KEY (contract_id) REFERENCES contracts(id),
  FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE notifications ADD COLUMN IF NOT EXISTS contract_id INT UNSIGNED NULL AFTER document_id;

-- drepturile noi: le primesc rolurile care administrează setările
INSERT IGNORE INTO role_permissions (role_id, permission) SELECT role_id, 'contract.view' FROM role_permissions WHERE permission='settings.manage';
INSERT IGNORE INTO role_permissions (role_id, permission) SELECT role_id, 'contract.manage' FROM role_permissions WHERE permission='settings.manage';
