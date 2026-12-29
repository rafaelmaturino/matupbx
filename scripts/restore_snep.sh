#!/usr/bin/env bash
# Restore of a SNEP backup created by scripts/backup_snep.sh.
#
# Usage: scripts/restore_snep.sh <backup.tar.gz> [--yes]
#   --yes   do not ask for confirmation
#
# WARNING: replaces the current database and Asterisk configuration.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE="docker compose -f ${ROOT}/docker/docker-compose.yml"
BACKUP="${1:-}"
CONFIRM="${2:-}"

if [ -z "$BACKUP" ] || [ ! -f "$BACKUP" ]; then
    echo "uso: $0 <backup.tar.gz> [--yes]" >&2
    exit 1
fi

if [ "$CONFIRM" != "--yes" ]; then
    read -r -p "Isso substitui o banco e as configurações atuais. Continuar? [s/N] " answer
    [ "$answer" = "s" ] || { echo "cancelado"; exit 1; }
fi

WORK="$(mktemp -d)"
cleanup() { rm -rf "$WORK"; }
trap cleanup EXIT

tar -xzf "$BACKUP" -C "$WORK"
[ -f "$WORK/snep-database.sql" ] || { echo "backup inválido: dump do banco ausente" >&2; exit 1; }

echo "[restore] parando aplicação..."
${COMPOSE} stop snep

echo "[restore] banco de dados..."
${COMPOSE} exec -T db mariadb -uroot -pCHANGEME_ROOT_PASSWORD -e "DROP DATABASE IF EXISTS snep; CREATE DATABASE snep;"
${COMPOSE} exec -T db mariadb -uroot -pCHANGEME_ROOT_PASSWORD snep < "$WORK/snep-database.sql"

echo "[restore] configurações do Asterisk..."
if [ -f "$WORK/asterisk-config.tar.gz" ]; then
    ${COMPOSE} start snep
    ${COMPOSE} cp "$WORK/asterisk-config.tar.gz" snep:/tmp/asterisk-config.tar.gz
    ${COMPOSE} exec -T snep sh -c 'find /etc/asterisk -mindepth 1 -delete && tar -xzf /tmp/asterisk-config.tar.gz -C /etc && rm -f /tmp/asterisk-config.tar.gz'
fi

echo "[restore] setup.conf..."
if [ -f "$WORK/setup.conf" ]; then
    ${COMPOSE} cp "$WORK/setup.conf" snep:/etc/snep/setup.conf
    ${COMPOSE} exec -T snep sh -c 'chown www-data:www-data /etc/snep/setup.conf && chmod 640 /etc/snep/setup.conf'
fi

echo "[restore] gravações..."
if [ -f "$WORK/recordings.tar.gz" ]; then
    ${COMPOSE} cp "$WORK/recordings.tar.gz" snep:/tmp/recordings.tar.gz
    ${COMPOSE} exec -T snep sh -c 'tar -xzf /tmp/recordings.tar.gz -C /var/www/html/snep && rm -f /tmp/recordings.tar.gz'
fi

echo "[restore] reiniciando..."
${COMPOSE} restart snep
echo "[restore] concluído"
