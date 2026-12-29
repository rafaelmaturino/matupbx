#!/bin/bash
# MatuPBX: abre o terminal do sngrep (captura SIP) dentro do container.
# Uso:
#   scripts/sngrep.sh [extra args do sngrep...]
# Exemplos:
#   scripts/sngrep.sh                       -> lo + porta 5060 (telas/descoberta local)
#   scripts/sngrep.sh -d enp3s0            -> interface do provedor/LAN
#   scripts/sngrep.sh -d any <numero>     -> qualquer interface, filtro por número
# No sngrep: Enter = detalhe da chamada, Esc = voltar/sair, F2 = salvar pcap, F3 = buscar.
set -e
DEV="${SNGREP_DEV:-lo}"
if [ $# -eq 0 ]; then
  exec docker exec -it docker-MatuPBX env TERM="${TERM:-xterm-256color}" sngrep -d "$DEV" 'port 5060'
else
  exec docker exec -it docker-MatuPBX env TERM="${TERM:-xterm-256color}" sngrep "$@"
fi
