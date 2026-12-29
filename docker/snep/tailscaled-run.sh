#!/bin/bash
# Embedded tailscaled for MatuPBX.
#
# MATUPBX_TAILSCALE_MODE:
#   auto (default) - waits until no host tailscaled socket is present
#                    (/run/tailscale/tailscaled.sock bind-mounted from the
#                    host), then starts the embedded daemon. On his
#                    development PC the host daemon owns the tailnet and
#                    this waits idle; if the host daemon ever stops, the
#                    embedded daemon takes over within seconds. On a fresh
#                    dedicated server (no host tailscaled at all) it starts
#                    immediately and the node appears with the container
#                    hostname (docker-MatuPBX).
#   host           - never start embedded (force host mode)
#   embedded       - always start embedded daemon (dedicated server)
MODE="${MATUPBX_TAILSCALE_MODE:-auto}"

if [ "$MODE" = "host" ]; then
    exec sleep infinity
fi

if [ "$MODE" = "auto" ]; then
    while [ -S /run/tailscale/tailscaled.sock ]; do
        sleep 5
    done
fi

mkdir -p /var/lib/tailscale /run/tailscale-matupbx
exec /usr/sbin/tailscaled \
    --state=/var/lib/tailscale/tailscaled.state \
    --socket=/run/tailscale-matupbx/tailscaled.sock \
    --tun=ts-matupbx
