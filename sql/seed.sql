SET NAMES utf8mb4;
INSERT INTO departments (id,name,code) VALUES
 (1,'Conducere','CON'),(2,'Secretariat','SEC'),(3,'Financiar-contabil','FIN'),(4,'Juridic','JUR'),
 (5,'Resurse umane','HR'),(6,'Comercial','COM'),(7,'IT','IT');

INSERT INTO roles (id,name,description) VALUES
 (1,'Administrator','Acces complet, inclusiv configurare și utilizatori'),
 (2,'Registrator','Înregistrează și repartizează toată corespondența'),
 (3,'Conducere','Vede tot, inclusiv documentele confidențiale, și repartizează'),
 (4,'Șef departament','Vede și repartizează documentele departamentului său'),
 (5,'Angajat','Vede documentele primite personal; înregistrează ieșiri și interne'),
 (6,'Auditor / DPO','Doar citire: documente, rapoarte și jurnal de audit');

INSERT INTO role_permissions (role_id, permission) VALUES
 (1,'doc.view_all'),(1,'doc.view_dept'),(1,'doc.confidential'),(1,'doc.create_in'),(1,'doc.create_out'),(1,'doc.create_int'),
 (1,'doc.edit'),(1,'doc.assign'),(1,'doc.archive'),(1,'doc.cancel'),(1,'doc.purge'),(1,'report.view'),(1,'report.export'),
 (1,'nomen.manage'),(1,'user.manage'),(1,'settings.manage'),(1,'audit.view'),
 (2,'doc.view_all'),(2,'doc.create_in'),(2,'doc.create_out'),(2,'doc.create_int'),(2,'doc.edit'),(2,'doc.assign'),
 (2,'doc.archive'),(2,'doc.cancel'),(2,'report.view'),(2,'report.export'),(2,'nomen.manage'),
 (3,'doc.view_all'),(3,'doc.confidential'),(3,'doc.create_out'),(3,'doc.create_int'),(3,'doc.assign'),(3,'report.view'),(3,'report.export'),
 (4,'doc.view_dept'),(4,'doc.create_out'),(4,'doc.create_int'),(4,'doc.assign'),(4,'report.view'),
 (5,'doc.create_out'),(5,'doc.create_int'),
 (6,'doc.view_all'),(6,'doc.confidential'),(6,'report.view'),(6,'report.export'),(6,'audit.view');

INSERT INTO registers (id,name,prefix) VALUES (1,'Registru general de intrări-ieșiri','');

INSERT INTO doc_types (name,due_days,retention_years) VALUES
 ('Adresă',30,5),('Cerere',30,5),('Contract',NULL,10),('Factură',NULL,5),('Ofertă',10,3),('Notificare',15,5),
 ('Reclamație',30,5),('Decizie',NULL,10),('Proces-verbal',NULL,10),('Raport',NULL,5),('Citație / act instanță',5,10),
 ('Cerere persoană vizată (GDPR)',30,3),('Altele',NULL,5);

INSERT INTO settings (name,value) VALUES
 ('company_name','Compania mea'),('company_details',''),('require_2fa','0'),('due_warning_days','3'),
 ('session_minutes','60'),('log_all_views','0');
