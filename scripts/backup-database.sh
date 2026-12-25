#!/usr/bin/env bash
#
# Writes an encrypted backup of the One System database.
#
#   BACKUP_PUBLIC_KEY=age1... scripts/backup-database.sh /var/backups/one-system
#
# Create the key pair once, on another computer, and keep the file there:
#
#   age-keygen -o one-system-backup.key
#
# This server only knows the public key. Whoever breaks into it can delete
# backups, but not read them. So also copy them to another place.
#
# Restore into an empty database:
#
#   age --decrypt -i one-system-backup.key FILE | pg_restore --no-owner --exit-on-error -d DATABASE
#
# Two-factor secrets in the database are encrypted with APP_KEY. Keep a copy of
# APP_KEY with the private key, never with the backups.
#
# Needs pg_dump, at least as new as the server, and age. DB_* are taken from the
# environment or from .env. Backups older than BACKUP_KEEP_DAYS (default: 14) are
# deleted.

set -euo pipefail
umask 077

folder=${1:?Usage: BACKUP_PUBLIC_KEY=age1... $0 FOLDER}
: "${BACKUP_PUBLIC_KEY:?Set BACKUP_PUBLIC_KEY to the public key from age-keygen}"
env_file="$(dirname "$0")/../.env"

setting() {
    local value=${!1:-}
    if [ -z "$value" ] && [ -r "$env_file" ]; then
        value=$(sed -n "s/^$1=//p" "$env_file" | tail -1)
        case $value in
            \'*) value=${value#\'}; value=${value%%\'*} ;;
            \"*) value=${value#\"}; value=${value%%\"*} ;;
            # A comment starts with a blank and "#".
            *) value=${value%%[[:space:]]#*}; value=${value%"${value##*[![:space:]]}"} ;;
        esac
    fi
    printf '%s' "${value:-${2:-}}"
}

export PGHOST PGPORT PGDATABASE PGUSER PGPASSWORD PGSSLMODE PGSSLROOTCERT
PGHOST=$(setting DB_HOST 127.0.0.1)
PGPORT=$(setting DB_PORT 5432)
PGDATABASE=$(setting DB_DATABASE one_system)
PGUSER=$(setting DB_USERNAME)
PGPASSWORD=$(setting DB_PASSWORD)
PGSSLMODE=$(setting DB_SSLMODE prefer)
PGSSLROOTCERT=$(setting DB_SSL_ROOT_CERT)

mkdir -p "$folder"
file="$folder/one-system-$(date -u +%Y%m%dT%H%M%SZ).dump.age"

# Written under another name first, so an interrupted backup never looks like a
# complete one.
trap 'rm -f "$file.part"' EXIT
pg_dump --format=custom --no-owner | age --recipient "$BACKUP_PUBLIC_KEY" > "$file.part"
mv "$file.part" "$file"

find "$folder" -maxdepth 1 -name 'one-system-*.dump.age' -mtime "+${BACKUP_KEEP_DAYS:-14}" -delete

echo "Wrote $file ($(du -h "$file" | cut -f1 | tr -d ' '))"
