-- Data de expirare inițială: prelungirile automate se calculează de la ea, ca ziua să nu alunece de la o prelungire la alta.
ALTER TABLE contracts ADD COLUMN IF NOT EXISTS end_date_initial DATE NULL COMMENT 'data de expirare de la care se calculeaza prelungirile automate' AFTER end_date;
UPDATE contracts SET end_date_initial=end_date WHERE end_date_initial IS NULL;
