#!/usr/bin/env bash
# Backup of the SNEP recovery environment: database, Asterisk configuration,
# setup.conf and metadata. Optionally includes call recordings.
#
# Usage: scripts/backup_snep.sh [--with-recordings]
# Output: backups/snep-backup-<timestamp>.tar.gz

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE="docker compose -f ${ROOT}/docker/docker-compose.yml"
TS="$(date +%Y%m%d-%H%M%S)"
WORK="$(mktemp -d)"
OUT="${ROOT}/backups/snep-backup-${TS}.tar.gz"
WITH_RECORDINGS=0
[ "${1:-}" = "--with-recordings" ] && WITH_RECORDINGS=1

cleanup() { rm -rf "$WORK"; }
trap cleanup EXIT

mkdir -p "$WORK" "${ROOT}/backups"

echo "[backup] banco de dados..."
${COMPOSE} exec -T db mariadb-dump -uroot -pCHANGEME_ROOT_PASSWORD --single-transaction --routines --events snep > "$WORK/snep-database.sql"

echo "[backup] configurações do Asterisk..."
${COMPOSE} exec -T snep tar -czf - -C /etc asterisk > "$WORK/asterisk-config.tar.gz"

echo "[backup] setup.conf e configuração do projeto..."
${COMPOSE} exec -T snep cat /etc/snep/setup.conf > "$WORK/setup.conf"
cp "${ROOT}/docker/docker-compose.yml" "$WORK/docker-compose.yml"
cp "${ROOT}/docker/snep/setup.conf" "$WORK/setup.conf.template"

if [ "$WITH_RECORDINGS" = "1" ]; then
    echo "[backup] gravações..."
    ${COMPOSE} exec -T snep tar -czf - -C /var/www/html/snep arquivos > "$WORK/recordings.tar.gz"
fi

{
    echo "project: snep-restore"
    echo "date: $(date -Iseconds)"
    echo "snep_version: $(${COMPOSE} exec -T snep cat /var/www/html/snep/configs/snep_version | tr -d '\r')"
    echo "asterisk_version: $(${COMPOSE} exec -T snep asterisk -rx 'core show version' | head -1 | tr -d '\r')"
    echo "recordings: ${WITH_RECORDINGS}"
    echo "database_dump: $(sha256sum "$WORK/snep-database.sql" | cut -d' ' -f1)"
} > "$WORK/MANIFEST.txt"

tar -czf "$OUT" -C "$WORK" .
chmod 600 "$OUT"
echo "[backup] concluído: $OUT"
