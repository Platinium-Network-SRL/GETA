#!/bin/bash
# Rulat o singură dată, când volumul bazei de date este gol.
set -e
sql() { MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --default-character-set=utf8mb4 -uroot "$@"; }
sql registratura < /sql/schema.sql
sql registratura < /sql/seed.sql
# doar date, ca în producție: fără ALTER, DROP sau TRIGGER
sql <<SQL
CREATE USER 'registratura'@'%' IDENTIFIED BY '$DB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON registratura.* TO 'registratura'@'%';
SQL
