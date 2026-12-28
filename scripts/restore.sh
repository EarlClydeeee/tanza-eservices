#!/usr/bin/env bash
# Restores a backup into an EMPTY database. It refuses to touch a database that has tables.
# Usage: BACKUP_PASSPHRASE=... DB_DATABASE=name scripts/restore.sh file.tar.enc folder-for-documents
set -euo pipefail
cd "$(dirname "$0")/.."
: "${BACKUP_PASSPHRASE:?Set BACKUP_PASSPHRASE.}"
: "${DB_DATABASE:?Set DB_DATABASE to an empty database.}"
export BACKUP_PASSPHRASE
FILE="${1:?Give the backup file.}"
DOCS="${2:?Give an empty folder for the documents.}"
PG_RUN="${PG_RUN-docker compose exec -T -e PGUSER=tanza db}"
TABLES="$($PG_RUN psql -At -d "$DB_DATABASE" -c "select count(*) from pg_tables where schemaname = 'public'" | tr -d '\r')"
[ "$TABLES" = "0" ] || { echo "Stopped: $DB_DATABASE has $TABLES tables. Restore only into an empty database." >&2; exit 1; }
mkdir -p "$DOCS"
[ -z "$(ls -A "$DOCS")" ] || { echo "Stopped: $DOCS is not empty." >&2; exit 1; }
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_PASSPHRASE -in "$FILE" | tar -C "$WORK" -xf -
$PG_RUN pg_restore --exit-on-error --single-transaction --no-owner -d "$DB_DATABASE" < "$WORK/database.dump"
tar -C "$DOCS" -xzf "$WORK/documents.tar.gz"
echo "Restored into $DB_DATABASE. Documents are in $DOCS/documents."
