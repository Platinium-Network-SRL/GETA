#!/bin/bash
# Copie de siguranță: bază de date + fișiere + configurație. Rulat zilnic de cron ca root.
# Restaurare: vezi docs/ADMINISTRARE.md
set -euo pipefail
APP="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${BACKUP_DIR:-/var/backups/registratura}"; KEEP="${BACKUP_KEEP_DAYS:-30}"; DB="${DB_NAME:-registratura}"
umask 077; mkdir -p "$DEST"
TS=$(date +%Y%m%d-%H%M%S); TMP=$(mktemp -d "$DEST/.tmp.XXXXXX"); trap 'rm -rf "$TMP"' EXIT
# întâi baza, apoi fișierele: orice fișier din bază există sigur în arhivă
mariadb-dump --single-transaction --triggers --routines --hex-blob "$DB" | gzip > "$TMP/db.sql.gz"
tar -C "$APP" -cf "$TMP/files.tar" storage/files config/config.php
( cd "$TMP" && sha256sum db.sql.gz files.tar > SHA256SUMS )
mv "$TMP" "$DEST/$TS"; trap - EXIT
find "$DEST" -mindepth 1 -maxdepth 1 -type d -name '20*' -mtime +"$KEEP" -exec rm -rf {} +
echo "Backup: $DEST/$TS ($(du -sh "$DEST/$TS" | cut -f1))"
