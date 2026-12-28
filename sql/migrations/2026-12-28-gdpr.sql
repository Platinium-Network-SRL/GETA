-- Date personale: ștergere definitivă, anonimizare, termene de păstrare. Poate fi rulată de mai multe ori.
ALTER TABLE audit_log ADD COLUMN IF NOT EXISTS ip_mac CHAR(64) NOT NULL DEFAULT '' COMMENT 'HMAC al IP-ului; IP-ul se poate șterge fără a rupe lanțul' AFTER ip;
ALTER TABLE attachments ADD COLUMN IF NOT EXISTS purged_at DATETIME NULL COMMENT 'fișier șters definitiv de pe disc' AFTER deleted_reason;
ALTER TABLE contract_files ADD COLUMN IF NOT EXISTS purged_at DATETIME NULL AFTER deleted_reason;
ALTER TABLE users ADD COLUMN IF NOT EXISTS anonymized_at DATETIME NULL;
ALTER TABLE correspondents ADD COLUMN IF NOT EXISTS anonymized_at DATETIME NULL;
ALTER TABLE contracts ADD COLUMN IF NOT EXISTS purged_at DATETIME NULL COMMENT 'fișierele eliminate la expirarea termenului de păstrare' AFTER closed_date;
ALTER TABLE notifications ADD KEY IF NOT EXISTS k_read (read_at);
INSERT IGNORE INTO settings (name, value) VALUES ('audit_ip_months', '12'), ('notif_keep_months', '6'), ('contract_retention_years', '10');
INSERT IGNORE INTO role_permissions (role_id, permission) SELECT role_id, 'gdpr.manage' FROM role_permissions WHERE permission = 'settings.manage';
-- Jurnalul rămâne neschimbabil ca conținut. Se permit doar: ștergerea IP-ului (amprenta lui rămâne în semnătură)
-- și refacerea semnăturilor fără schimbarea conținutului (trecerea rândurilor vechi la amprenta IP-ului).
DROP TRIGGER IF EXISTS audit_no_update;
DELIMITER //
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log FOR EACH ROW
BEGIN
  IF NOT (NEW.id = OLD.id AND NEW.at <=> OLD.at AND NEW.user_id <=> OLD.user_id AND NEW.username <=> OLD.username
      AND NEW.action <=> OLD.action AND NEW.entity <=> OLD.entity AND NEW.entity_id <=> OLD.entity_id AND NEW.details <=> OLD.details
      AND (NEW.ip_mac <=> OLD.ip_mac OR (OLD.ip_mac = '' AND NEW.ip <=> OLD.ip))
      AND (NEW.ip <=> OLD.ip OR (NEW.ip = '' AND OLD.ip_mac <> '' AND NEW.ip_mac <=> OLD.ip_mac))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jurnalul de audit nu poate fi modificat';
  END IF;
END//
DELIMITER ;
