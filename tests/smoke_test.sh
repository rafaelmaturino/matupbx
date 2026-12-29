#!/usr/bin/env bash
# Smoke test for the SNEP 3 recovery environment (Phase 3).
# Usage: tests/smoke_test.sh [base_url]
# Requires the compose stack to be running.

set -u
BASE="${1:-http://localhost:8081}"
ADMIN_PASSWORD="${SNEP_ADMIN_PASSWORD:-CHANGEME_ADMIN_PASSWORD}"
SNEP_SERVICE="${SNEP_SERVICE:-snep}"
COMPOSE_DIR="$(cd "$(dirname "$0")/../docker" && pwd)"
COMPOSE="docker compose -f ${COMPOSE_DIR}/docker-compose.yml"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

pass=0
fail=0

check() {
    local name="$1"; shift
    if "$@" >/dev/null 2>&1; then
        echo "PASS  ${name}"
        pass=$((pass+1))
    else
        echo "FAIL  ${name}"
        fail=$((fail+1))
    fi
}

http_code() { curl -s -o /dev/null -w '%{http_code}' "$1"; }

echo "== containers =="
check "db container running"   bash -c "${COMPOSE} ps --status running | grep -q db"
check "snep container running" bash -c "${COMPOSE} ps --status running | grep -q snep"

echo "== web =="
check "panel answers (200/302)" bash -c "code=\$(curl -s -o /dev/null -w '%{http_code}' '${BASE}/snep/'); [ \"\$code\" = 200 ] || [ \"\$code\" = 302 ]"
check "login page contains form" bash -c "curl -s '${BASE}/snep/index.php/auth/login' | grep -q 'name=\"user\"'"

# Login (admin/CHANGEME_ADMIN_PASSWORD from the original system_data.sql) using the CSRF token
LOGIN_URL="${BASE}/snep/index.php/auth/login"
LOGIN_PAGE=$(curl -s -c "$TMP/cookies" "$LOGIN_URL")
TOKEN=$(printf '%s' "$LOGIN_PAGE" | grep -oE 'name="_csrf" value="[a-f0-9]+"' | head -1 | sed 's/.*value="//;s/"//')
check "login form has CSRF token" test -n "$TOKEN"

curl -s -c "$TMP/cookies" -b "$TMP/cookies" \
     -d "user=admin&password=${ADMIN_PASSWORD}&_csrf=${TOKEN}" \
     -L "$LOGIN_URL" -o "$TMP/after_login.html"
check "login succeeds" bash -c "! grep -qi 'User or password invalid' '$TMP/after_login.html'"
check "authenticated page served" bash -c "grep -qiE 'dashboard|sair|logout|snep' '$TMP/after_login.html'"
check "cross-site POST without token is blocked" bash -c "test \$(curl -s -o /dev/null -w '%{http_code}' -H 'Origin: http://evil.example' -d 'user=admin&password=CHANGEME_ADMIN_PASSWORD' '${LOGIN_URL}') = 403"

echo "== database =="
check "users table populated" bash -c "${COMPOSE} exec -T db mysql -usnep -pCHANGEME_DB_PASSWORD -N snep -e 'select count(*) from users' | grep -qE '[1-9]'"
check "schema has 46+ core tables" bash -c "test \$(${COMPOSE} exec -T db mysql -usnep -pCHANGEME_DB_PASSWORD -N snep -e 'show tables' | wc -l) -ge 46"
check "default admin exists" bash -c "${COMPOSE} exec -T db mysql -usnep -pCHANGEME_DB_PASSWORD -N snep -e \"select name from users where name='admin'\" | grep -q admin"

echo "== version =="
check "SNEP version 3.07 installed" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} sh -c 'cat /var/www/html/snep/configs/snep_version' | grep -q '3.07'"
check "modules present (default+5)" bash -c "test \$(${COMPOSE} exec -T ${SNEP_SERVICE} sh -c 'ls /var/www/html/snep/modules' | wc -l) -ge 6"

echo "== asterisk =="
check "asterisk running" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'core show version' | grep -q 'Asterisk '"
check "chan_sip loaded" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'module show like chan_sip' | grep -q 'chan_sip.so'"
check "app_queue loaded" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'module show like app_queue' | grep -q 'app_queue.so'"
check "cdr_odbc loaded" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'module show like cdr_odbc' | grep -q 'cdr_odbc.so'"
check "res_odbc loaded" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'module show like res_odbc' | grep -q 'res_odbc.so'"
check "ODBC DSN connected" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'odbc show' | grep -q 'Number of active connections: 1'"
check "dialplan loaded" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} asterisk -rx 'dialplan show default' | grep -q 'snep.php'"
check "AGI script syntax ok" bash -c "${COMPOSE} exec -T ${SNEP_SERVICE} php -l /var/www/html/snep/agi/snep.php"

echo
echo "RESULT: ${pass} passed, ${fail} failed"
[ "$fail" -eq 0 ]
