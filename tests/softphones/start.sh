#!/bin/sh
# Starts two headless SIP UAs (1001, 1002) inside the snep container.
# Control them by writing baresip commands to /tmp/br1001.in or /tmp/br1002.in,
# e.g.: echo "d 1002" > /tmp/br1001.in   (dial)
#       echo "a"      > /tmp/br1002.in   (accept)
#       echo "b"      > /tmp/br1001.in   (hangup)
# Logs: /tmp/br1001.log and /tmp/br1002.log
pkill -f "baresip -f /opt/softphones/" 2>/dev/null

for n in 1001 1002; do
    rm -f "/tmp/br$n.in"
    mkfifo "/tmp/br$n.in"
    nohup sh -c "tail -f /tmp/br$n.in | baresip -f /opt/softphones/$n > /tmp/br$n.log 2>&1" >/dev/null 2>&1 &
done

sleep 3
echo "softphones started (1001:5070, 1002:5071)"
