#!/usr/bin/env bash
# Makes one encrypted backup of the database and locally stored documents.
# Usage: BACKUP_PASSPHRASE=... scripts/backup.sh [folder]
# PG_RUN sets how to reach the PostgreSQL tools. The default uses the local Docker database.
# In production, set PG_RUN="" and use the PGHOST, PGUSER, and PGPASSWORD variables.
set -euo pipefail
cd "$(dirname "$0")/.."
: "${BACKUP_PASSPHRASE:?Set BACKUP_PASSPHRASE. Keep it away from the backup files.}"
export BACKUP_PASSPHRASE
PG_RUN="${PG_RUN-docker compose exec -T -e PGUSER=tanza db}"
DB="${DB_DATABASE:-tanza}"
OUT="${1:-backups}"
umask 077
mkdir -p "$OUT" storage/app/private/documents
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
$PG_RUN pg_dump --format=custom --no-owner "$DB" > "$WORK/database.dump"
tar -C storage/app/private -czf "$WORK/documents.tar.gz" documents
FILE="$OUT/tanza-$(date +%Y%m%d-%H%M%S).tar.enc"
tar -C "$WORK" -cf - database.dump documents.tar.gz | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_PASSPHRASE -out "$FILE.partial"
mv "$FILE.partial" "$FILE"
echo "$FILE"
