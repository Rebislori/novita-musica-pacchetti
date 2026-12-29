#!/bin/bash
# Crea sul Proxmox di casa il container di Novità musica e ci installa il programma (docs/server.md, D-0004).
# Si lancia una volta per container, da root, nella console del Proxmox:
#
#   bash novita-container.sh prova          oppure: definitiva
#
# Non tocca gli altri container. Se si ferma a metà si rilancia: riprende da dove era.
set -euo pipefail
export LC_ALL=C.UTF-8 # passa ai comandi nel container, dove la lingua del Proxmox può mancare

# Un altro indirizzo solo per le prove (server/prove/scene.sh).
REPOSITORY=${NOVITA_ORIGINE:-https://raw.githubusercontent.com/Rebislori/novita-musica-pacchetti/main}
DISK_GB=8 # Debian, tre versioni del programma e i registri: circa 2
MEMORY_MB=512
BRIDGE=vmbr0

stop() { echo "ERRORE: $*" >&2; exit 1; }

case "${1:-}" in
    prova) name=novita-musica-prova ;;
    definitiva) name=novita-musica ;;
    *) stop "scrivi quale container: «prova» oppure «definitiva»." ;;
esac
[ "$(id -u)" = 0 ] && command -v pct >/dev/null || stop "va lanciato da root nella console del Proxmox, non dentro un container."
create_container() {
    ip link show "$BRIDGE" >/dev/null 2>&1 || stop "manca la rete $BRIDGE."
    active_storages() { pvesm status --content "$1" --enabled 1 | awk 'NR > 1 && $3 == "active" { print $1 }'; }
    disk=$(active_storages rootdir | grep -x local-lvm || active_storages rootdir | head -n1)
    models=$(active_storages vztmpl | head -n1)
    [ -n "$disk" ] && [ -n "$models" ] || stop "non trovo uno spazio per il disco o per i modelli. Mandami l'uscita di: pvesm status"

    echo "Cerco il modello di Debian 13."
    pveam update >/dev/null || true
    model=$(pveam available --section system | awk '$2 ~ /^debian-13-standard_.*amd64/ { print $2 }' | sort -V | tail -n1)
    [ -n "$model" ] || stop "il modello di Debian 13 non è nell'elenco del Proxmox."
    pveam list "$models" | grep -qF "$model" || pveam download "$models" "$model" >/dev/null || stop "il modello di Debian 13 non si scarica."

    id=$(pvesh get /cluster/nextid)
    echo "Creo il container $id, «$name»."
    # Senza privilegi sul Proxmox; nesting serve a systemd di Debian 13. Nessuna password: si entra solo da questa console.
    pct create "$id" "$models:vztmpl/$model" --hostname "$name" --unprivileged 1 --features nesting=1 \
        --cores 1 --memory "$MEMORY_MB" --swap 0 --rootfs "$disk:$DISK_GB" \
        --net0 "name=eth0,bridge=$BRIDGE,ip=dhcp" --onboot 1 --tags novita-musica >/dev/null
}

id=$(pct list | awk -v name="$name" 'NR > 1 && $NF == name { print $1 }')
found=$id
case "$found" in
    '') create_container ;;
    *$'\n'*) stop "ci sono più container di nome «$name»: ${found//$'\n'/, }. Ne può restare uno solo." ;;
    # L'etichetta la mette create_container: senza, è un container di altri.
    *) pct config "$id" | grep -q '^tags:.*novita-musica' || stop "il container $id si chiama già «$name», ma non l'ho creato io: non lo tocco. Cambiagli nome e rilancia." ;;
esac
pct status "$id" | grep -q running || pct start "$id"
if [ -n "$found" ]; then
    ! pct exec "$id" -- test -L /srv/novita-musica/attuale ||
        stop "il container «$name» c'è già: è il numero $id. Per aggiornarlo: pct exec $id -- novita-musica aggiorna"
    echo "Il container $id, «$name», c'è già ma l'installazione non era finita: riprendo da lì."
fi

echo "Aspetto che il container abbia la rete."
tries=0
until pct exec "$id" -- getent hosts deb.debian.org >/dev/null 2>&1; do
    [ $((tries += 1)) -lt 60 ] || stop "il container $id non esce su internet. Controlla la rete e rilancia lo stesso comando: riprende da qui."
    sleep 1
done

echo "Installo il programma: due o tre minuti."
script=$(mktemp)
curl -fsSL -o "$script" "$REPOSITORY/server/novita-musica.sh" || stop "il programma non si scarica."
pct push "$id" "$script" /root/novita-musica.sh
rm -f "$script"
pct exec "$id" -- bash /root/novita-musica.sh aggiorna "$1" || stop "l'installazione nel container $id non è riuscita. Puoi rilanciare lo stesso comando; se si ferma ancora, mandami: pct exec $id -- tail -n 30 /var/log/novita-musica.log"
pct exec "$id" -- rm -f /root/novita-musica.sh
echo
echo "Da ora in poi, da questa console:"
echo "  pct exec $id -- novita-musica aggiorna    (oppure: indietro, stato, riapri, password)"
