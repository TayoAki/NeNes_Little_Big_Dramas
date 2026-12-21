#!/usr/bin/env bash
# Run on a private runner with pg_service.conf + .pgpass and an encrypted offsite destination.
set -euo pipefail
umask 077
: "${PGSERVICE:?set a dedicated read-only backup service}" "${AGE_RECIPIENT:?set backup public key}" "${BACKUP_DIR:?mount private backup storage}"
export PGSERVICE
tmp=$(mktemp "$BACKUP_DIR/.partial-XXXXXXXX")
trap 'rm -f "$tmp"' EXIT
pg_dump -Fc --no-owner --no-privileges --no-password | age -r "$AGE_RECIPIENT" -o "$tmp"
test -s "$tmp"
mv "$tmp" "$BACKUP_DIR/nenes-$(date -u +%Y%m%dT%H%M%SZ)-$$.dump.age"
