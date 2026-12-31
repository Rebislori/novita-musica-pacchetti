#!/usr/bin/env -S LC_ALL=C.UTF-8 bash
# Novità musica nel suo container: installa, aggiorna, torna indietro (docs/server.md). Si lancia da root.
#
#   novita-musica aggiorna     scarica l'ultima versione pubblicata e la mette in uso
#   novita-musica indietro     torna alla versione che c'era prima
#   novita-musica stato        dice cosa è installato e cosa non va
#   novita-musica riapri       riapre la pagina rimasta ferma dopo un'interruzione, senza aggiornare
#   novita-musica password     mette o cambia la password della lista
#   novita-musica lidarr       solo nella definitiva: collega Lidarr, o cambia indirizzo, chiave e contatto
#   novita-musica plex         solo nella definitiva: collega Plex per le playlist, o rifà il collegamento
#   novita-musica dati-finti   solo nella prova: riporta i dati finti di partenza
#
# La prima volta: bash novita-musica.sh aggiorna prova   (oppure: aggiorna definitiva)
#
# Ogni versione sta in una cartella sua e il programma usa quella indicata da «attuale». Prima di toccare il
# database se ne fa una copia: se qualcosa va storto, o se la corrente salta a metà, si rimette tutto com'era.
set -Eeuo pipefail
umask 027
export LC_ALL=C.UTF-8 # anche in cima: la console passa la sua lingua, che nel container può mancare
export TZ=Europe/Rome # le ore a schermo e nel registro; il programma tiene le sue in UTC

BASE=/srv/novita-musica
VERSIONS=$BASE/versioni
COPIES=$BASE/copie
DATABASE=$BASE/database/database.sqlite
STORAGE=$BASE/storage
# C'è solo mentre si passa da una versione all'altra. Due righe: la versione a cui tornare se va male e la copia
# del suo database («-» se prima non c'era niente). Toglierlo è il momento in cui il passaggio vale.
MARK=$BASE/passaggio-in-corso
LOG=/var/log/novita-musica.log
APP_USER=novita
PHP=8.4 # come scripts/php e composer.json (D-0005)
JOBS=novita-musica-lavori
KEPT_VERSIONS=3
ID_FORMAT='^[0-9]{8}-[0-9]{6}-[0-9a-f]{7}$'
MIN_FREE_MB=300 # una versione, la copia del database e un po' di margine
# Un altro indirizzo solo per le prove (server/prove/prova.sh).
PACKAGE_URL=${NOVITA_PACCHETTO:-https://codeload.github.com/Rebislori/novita-musica-pacchetti/tar.gz/refs/heads/main}
PACKAGES=(nginx "php$PHP-fpm" "php$PHP-cli" "php$PHP-sqlite3" "php$PHP-mbstring" "php$PHP-xml" "php$PHP-curl"
    sqlite3 curl ca-certificates tzdata unattended-upgrades)

# Lo schermo ha un canale suo: un'interruzione può arrivare mentre l'uscita di un comando va nel registro.
exec 3>&1
# Se la console si chiude a metà, scrivere non deve fermare il ritorno indietro.
say() { echo "$*" 2>/dev/null >&3 || true; echo "$(date '+%F %T') $*" >>"$LOG" || true; }
stop() { say "ERRORE: $*"; exit 1; }

# I comandi del programma girano con il suo utente, mai da root: i file che creano devono restare suoi.
artisan() { (cd "$1" && shift && runuser -u "$APP_USER" -- php artisan "$@" --no-ansi); }

current() { [ -L "$BASE/attuale" ] && basename "$(readlink "$BASE/attuale")" || true; }
# La versione a cui si può tornare da questa: vuoto se non c'è, o se la sua cartella è già stata tolta.
replaced_by() {
    local id
    id=$(cat "$VERSIONS/$1/PRIMA" 2>/dev/null || true)
    [ -n "$id" ] && [ -d "$VERSIONS/$id" ] && echo "$id" || true
}
environment() { sed -n 's/^APP_ENV=//p' "$BASE/.env" 2>/dev/null; }

take_lock() {
    [ -z "${NOVITA_LOCKED:-}" ] || return 0 # la versione nuova eredita quello della vecchia
    exec 9>/run/novita-musica.lock
    flock -n 9 || stop "un altro comando di novita-musica sta lavorando. Aspetta che finisca."
    export NOVITA_LOCKED=1
}

# ── La macchina: programmi, utente, cartelle, impostazioni. Rifatta a ogni aggiornamento, cambia solo ciò che manca.

install_packages() {
    local missing=() name
    for name in "${PACKAGES[@]}"; do
        [ "$(dpkg-query -W -f='${db:Status-Status}' "$name" 2>/dev/null)" = installed ] || missing+=("$name")
    done
    [ ${#missing[@]} -gt 0 ] || return 0
    say "Installo i programmi che mancano: ${missing[*]}"
    export DEBIAN_FRONTEND=noninteractive
    # Se la corrente è saltata durante un'installazione, Debian vuole finire quella prima di farne altre.
    dpkg --configure -a >>"$LOG" 2>&1 || true
    # Appena acceso, il container può stare già scaricando l'elenco per conto suo: si aspetta un minuto.
    local tries=0
    until apt-get update -qq -o APT::Update::Error-Mode=any >>"$LOG" 2>&1; do
        [ $((tries += 1)) -lt 6 ] || stop "l'elenco dei programmi di Debian non si scarica: il container esce su internet? Se sì, aspetta cinque minuti e rilancia."
        sleep 10
    done
    # Fino a cinque minuti, se in quel momento lavorano gli aggiornamenti automatici.
    apt-get install -y -qq --no-install-recommends -o DPkg::Lock::Timeout=300 "${missing[@]}" >>"$LOG" 2>&1 || stop "installazione dei programmi non riuscita: leggi $LOG"
}

prepare_machine() {
    install_packages
    id "$APP_USER" >/dev/null 2>&1 || useradd --system --home-dir "$BASE" --shell /usr/sbin/nologin "$APP_USER"
    # nginx (www-data) attraversa le cartelle e legge solo public/.
    install -d -o root -g "$APP_USER" -m 0751 "$BASE" "$VERSIONS"
    local dir
    for dir in "$BASE/database" "$COPIES" "$STORAGE" "$STORAGE"/{app,framework,logs} "$STORAGE"/framework/{cache,sessions,views}; do
        install -d -o "$APP_USER" -g "$APP_USER" -m 0750 "$dir"
    done
    # Si entra solo dalla console di Proxmox: nessuna porta per l'accesso da fuori.
    systemctl disable --now ssh.service ssh.socket >/dev/null 2>&1 || true
    rm -f /etc/nginx/sites-enabled/default "/etc/php/$PHP/fpm/pool.d/www.conf"
}

write_env() {
    [ ! -e "$BASE/.env" ] || return 0
    local app_env
    case "$1" in
        prova) app_env=staging ;;
        definitiva) app_env=production ;;
        *) stop "la prima volta si dice quale installazione è: «aggiorna prova» oppure «aggiorna definitiva»." ;;
    esac
    cat >"$BASE/.env.nuovo" <<ENV
APP_ENV=$app_env
APP_KEY=base64:$(head -c 32 /dev/urandom | base64)
APP_DEBUG=false
APP_URL=http://localhost
DB_DATABASE=$DATABASE
LOG_LEVEL=warning
ENV
    chown root:"$APP_USER" "$BASE/.env.nuovo"
    chmod 0640 "$BASE/.env.nuovo"
    mv "$BASE/.env.nuovo" "$BASE/.env"
}

# Le impostazioni dei servizi viaggiano con la versione: tornando indietro tornano anche quelle.
configure() {
    local from=$VERSIONS/$1/server
    # Il comando si scrive accanto e poi si sposta: può essere proprio quello che sta girando.
    install -m 0644 "$from/nginx/novita-musica.conf" /etc/nginx/conf.d/novita-musica.conf &&
        install -m 0644 "$from/php/pool.conf" "/etc/php/$PHP/fpm/pool.d/novita-musica.conf" &&
        install -m 0644 "$from/php/novita-musica.ini" "/etc/php/$PHP/fpm/conf.d/99-novita-musica.ini" &&
        install -m 0644 "$from/php/novita-musica.ini" "/etc/php/$PHP/cli/conf.d/99-novita-musica.ini" &&
        install -m 0644 "$from"/systemd/* /etc/systemd/system/ && # i lavori, e i servizi a parte che ha quella versione
        install -m 0644 "$from/apt/20novita-musica" /etc/apt/apt.conf.d/20novita-musica &&
        install -m 0755 "$from/novita-musica.sh" /usr/local/sbin/.novita-musica.nuovo &&
        mv /usr/local/sbin/.novita-musica.nuovo /usr/local/sbin/novita-musica &&
        ln -sf /usr/local/sbin/novita-musica /usr/bin/novita-musica && # «pct exec» non cerca in /usr/local
        nginx -t >>"$LOG" 2>&1 && "php-fpm$PHP" -t >>"$LOG" 2>&1 && systemctl daemon-reload
}

switch_to() {
    ln -sfn "versioni/$1" "$BASE/.attuale-nuovo" && mv -T "$BASE/.attuale-nuovo" "$BASE/attuale" &&
        systemctl enable -q nginx "php$PHP-fpm" && { systemctl reset-failed "php$PHP-fpm" 2>/dev/null || true; } &&
        systemctl restart "php$PHP-fpm" && systemctl reload-or-restart nginx
}

# ── Il database

copy_database() {
    runuser -u "$APP_USER" -- sqlite3 "$DATABASE" ".timeout 5000" ".backup '$1'" &&
        [ "$(runuser -u "$APP_USER" -- sqlite3 "$1" 'PRAGMA integrity_check')" = ok ]
}

# A programma fermo. La copia resta dov'è: se la corrente salta qui, si rifà da capo.
restore_database() {
    install -o "$APP_USER" -g "$APP_USER" -m 0640 "$1" "$DATABASE.nuovo"
    rm -f "$DATABASE-wal" "$DATABASE-shm"
    mv "$DATABASE.nuovo" "$DATABASE"
}

# ── Il passaggio da una versione all'altra

close_page() { artisan "$1" down --retry=60 --refresh=15 >>"$LOG" 2>&1; }

pause_service() {
    # Il giro dei lavori in corso ha due minuti per finire: usa il codice e il database di prima. La lettura dei
    # siti e le playlist invece si fermano con i lavori (PartOf) e riprendono dopo.
    systemctl stop "$JOBS.timer" 2>/dev/null || true
    local seconds=0
    while [ "$(systemctl is-active "$JOBS.service")" = activating ] && [ "$seconds" -lt 120 ]; do
        sleep 1
        seconds=$((seconds + 1))
    done
    systemctl stop "$JOBS.service" 2>/dev/null || true
    close_page "$1"
}

resume_service() {
    artisan "$BASE/attuale" up >>"$LOG" 2>&1 && systemctl enable -q --now "$JOBS.timer" ||
        stop "la versione $(current) è in uso, ma la pagina o i lavori non ripartono. Lancia «novita-musica stato»."
}

# La versione giusta risponde, e legge il database? Si chiede a manutenzione accesa: nessuno ha ancora scritto.
is_healthy() {
    local try
    for try in 1 2 3 4 5; do
        curl -fsS --max-time 10 http://127.0.0.1/salute 2>>"$LOG" | grep -qF "\"version\":\"$1\"" && return 0
        sleep "$try"
    done
    return 1
}

write_mark() { printf '%s\n' "$@" >"$MARK.nuovo" && sync "$MARK.nuovo" && mv "$MARK.nuovo" "$MARK"; }
# Prima tutto sul disco: se la corrente salta subito dopo, senza il segno nessuno rimedierebbe a file rimasti a metà.
remove_mark() { sync; rm -f "$MARK"; }

stuck() { # la copia del database di prima
    say "ERRORE: non riesco a rimettere tutto com'era, e la pagina resta ferma. I dati ci sono: la copia è $1."
    say "Lancia «novita-musica riapri». Se si ferma ancora, manda a Claude quello che scrive e le ultime righe di $LOG."
}

# Rimette versione, impostazioni e database di prima. Si può rifare quante volte si vuole.
undo() {
    trap '' INT TERM HUP
    trap - ERR
    local old copy
    { read -r old && read -r copy; } <"$MARK"
    # Un passo che non riesce qui ferma il comando: la persona deve sapere che cosa è rimasto.
    # shellcheck disable=SC2064
    trap "stuck '$copy'" EXIT
    systemctl stop "$JOBS.timer" "$JOBS.service" "php$PHP-fpm" 2>/dev/null || true
    if [ "$old" = - ]; then
        # Era la prima installazione: non c'è niente a cui tornare.
        rm -f "$BASE/attuale" "$DATABASE" "$DATABASE-wal" "$DATABASE-shm"
        remove_mark
        trap - EXIT
        say "L'installazione non è riuscita: si può rilanciare da capo."
    else
        restore_database "$copy"
        configure "$old"
        switch_to "$old"
        remove_mark
        trap - EXIT
        resume_service
        say "Rimesso tutto com'era prima: in uso la versione $old."
    fi
    trap - INT TERM HUP
}

fail() {
    trap - ERR
    say "ERRORE: $1. I dettagli sono in $LOG."
    if [ -e "$MARK" ]; then
        undo
    elif [ -n "$(current)" ]; then
        # Il database non è ancora stato toccato: basta togliere la manutenzione.
        resume_service
        say "Non è cambiato niente: in uso la versione $(current)."
    fi
    exit 1
}

guard() {
    trap 'fail "errore inatteso alla riga $LINENO"' ERR
    trap 'fail "comando interrotto"' INT TERM HUP
}

# L'ultimo tratto, uguale in avanti e indietro. Tolto il segno, il passaggio vale: da lì non si torna più indietro
# da soli.
put_in_use() { # versione, come si chiama nell'errore
    configure "$1" || fail "le impostazioni dei servizi non sono valide"
    switch_to "$1" || fail "i servizi non ripartono"
    is_healthy "$1" || fail "la versione $2 non risponde come deve"
    # Un Ctrl+C qui lascerebbe la pagina chiusa con la versione giusta: aspetta un attimo.
    trap - ERR
    trap '' INT TERM HUP
    remove_mark
    resume_service
    trap - INT TERM HUP
}

# Un passaggio interrotto dalla corrente o da una chiusura forzata: prima si torna al punto di partenza.
recover() {
    [ -e "$MARK" ] || return 0
    say "Il passaggio di prima si è interrotto a metà."
    undo
}

# Un disco pieno a metà ferma anche il ritorno indietro: si guarda prima di cominciare.
check_space() {
    local free
    free=$(df -m --output=avail "$BASE" | tail -n1 | tr -d ' ')
    [ "$free" -ge "$MIN_FREE_MB" ] || stop "restano solo $free MB liberi e ne servono $MIN_FREE_MB: non è cambiato niente. Il disco del container si allarga dal Proxmox."
}

# ── I comandi

update() {
    local work=$BASE/scarico id
    mkdir -p "$BASE"
    recover
    check_space
    rm -rf "${work:?}"
    mkdir -m 0700 "$work"
    say "Scarico l'ultima versione."
    command -v curl >/dev/null || install_packages
    curl -fsSL --retry 3 --max-time 300 -o "$work.tar.gz" "$PACKAGE_URL" || stop "la versione non si scarica: il container esce su internet?"
    tar -xzf "$work.tar.gz" -C "$work" --strip-components=1 --no-same-owner --no-same-permissions || stop "il pacchetto scaricato è rovinato: riprova."
    rm -f "$work.tar.gz"
    id=$(cat "$work/VERSIONE" 2>/dev/null || true)
    [[ "$id" =~ $ID_FORMAT ]] && [ -f "$work/vendor/autoload.php" ] && [ -f "$work/server/novita-musica.sh" ] || stop "nel pacchetto manca il programma."
    if [ "$id" = "$(current)" ]; then
        rm -rf "${work:?}"
        resume_service
        say "Hai già l'ultima versione: $id."
        return 0
    fi
    # Da qui lavora il comando della versione nuova: sa cosa le serve.
    exec bash "$work/server/novita-musica.sh" attiva "$work" "${1:-}"
}

place_version() {
    local work=$1 dest=$2
    rm -rf "${dest:?}"
    ln -s "$STORAGE" "$work/storage"
    ln -s "$BASE/.env" "$work/.env"
    install -d "$work/bootstrap/cache"
    # I file sono di root: il programma si legge ma non si riscrive, nemmeno se qualcuno lo ingannasse.
    chown -hR root:"$APP_USER" "$work"
    find "$work" -type d -exec chmod 0750 {} +
    find "$work" -type f -exec chmod 0640 {} +
    chmod 0751 "$work"
    find "$work/public" -type d -exec chmod 0755 {} +
    find "$work/public" -type f -exec chmod 0644 {} +
    mv -T "$work" "$dest"
}

# Impostazioni, indirizzi e pagine già pronti: si scrivono ora, poi la cartella si richiude.
warm_up() {
    chown "$APP_USER" "$1/bootstrap/cache" &&
        artisan "$1" optimize >>"$LOG" 2>&1 &&
        chown -R root:"$APP_USER" "$1/bootstrap/cache"
}

activate() {
    local work=$1 id old dest copy=-
    id=$(cat "$work/VERSIONE")
    old=$(current)
    dest=$VERSIONS/$id
    # Un database senza una versione in uso non lo ha lasciato questo comando: non si tocca.
    [ -n "$old" ] || [ ! -s "$DATABASE" ] || stop "c'è già un database in $DATABASE, ma nessuna versione in uso."
    prepare_machine
    write_env "${2:-}"
    guard
    place_version "$work" "$dest"
    echo "$old" >"$dest/PRIMA"
    warm_up "$dest" || fail "la versione nuova non si prepara"

    say "Metto in uso la versione $id."
    if [ -n "$old" ]; then
        pause_service "$dest" || fail "la manutenzione non si accende"
        copy=$COPIES/prima-di-$id.sqlite
        copy_database "$copy" || fail "la copia del database non riesce"
    fi
    write_mark "${old:--}" "$copy"
    if [ -z "$old" ]; then
        install -o "$APP_USER" -g "$APP_USER" -m 0640 /dev/null "$DATABASE"
        close_page "$dest" || fail "la manutenzione non si accende"
    fi
    artisan "$dest" migrate --force >>"$LOG" 2>&1 || fail "il database non si aggiorna"
    if [ -z "$old" ] && [ "$(environment)" = staging ]; then
        artisan "$dest" db:seed --force >>"$LOG" 2>&1 || fail "i dati finti non si scrivono"
    fi
    put_in_use "$id" nuova

    # Un giro subito: si vede se funziona, e la lista non apre con l'avviso dei lavori fermi.
    systemctl start "$JOBS.service" || say "ATTENZIONE: i lavori pianificati non partono. Lancia «novita-musica stato»."
    prune "$id"
    say "Fatto: in uso la versione $id."
    [ -n "$old" ] || welcome
}

# Restano la versione in uso e quelle a cui si può tornare, una dopo l'altra, con le loro copie del database.
prune() {
    local kept=() id=$1 path name
    while [ -n "$id" ] && [ ${#kept[@]} -lt "$KEPT_VERSIONS" ]; do
        kept+=("$id")
        id=$(replaced_by "$id")
    done
    for path in "$VERSIONS"/* "$COPIES"/*; do
        # Una copia ha in coda il nome della sua versione: «prima-di-…» o «prima-di-tornare-da-…».
        name=$(basename "$path" .sqlite)
        name=${name##*-di-}
        name=${name##*-da-}
        [[ " ${kept[*]} " == *" $name "* ]] || rm -rf "${path:?}"
    done
}

welcome() {
    say "La lista si apre dalla rete di casa, scrivendo nel browser anche «http://»: http://$(hostname -I | tr ' ' '\n' | grep -m1 -F . || true)/"
    if [ "$(environment)" = staging ]; then
        say "È la prova: si entra con la password «dati-finti»."
    elif [ -t 0 ]; then
        say "Scegli la password della lista. In casa viaggia in chiaro: usane una diversa da tutte le altre."
        set_password || say "Il programma è installato, ma manca la password della lista. Lancia: novita-musica password"
    else
        say "Manca la password della lista. Lancia: novita-musica password"
    fi
}

roll_back() {
    # Dopo un passaggio interrotto «indietro» vuol dire al punto di partenza, non una versione ancora prima.
    if [ -e "$MARK" ]; then
        recover
        return 0
    fi
    [ ! -e "$STORAGE/framework/down" ] || stop "la pagina è ferma per un passaggio interrotto. Lancia prima: novita-musica riapri"
    check_space
    local now target new_migrations copy safety
    now=$(current)
    [ -n "$now" ] || stop "non c'è nessuna versione installata."
    target=$(replaced_by "$now")
    [ -n "$target" ] || stop "non c'è una versione prima di $now."
    copy=$COPIES/prima-di-$now.sqlite
    new_migrations=$(comm -13 <(ls "$VERSIONS/$target/database/migrations") <(ls "$VERSIONS/$now/database/migrations"))
    if [ -n "$new_migrations" ]; then
        [ -f "$copy" ] || stop "la versione $now ha cambiato il database e la copia di prima non c'è: non si può tornare indietro."
        say "La versione $now ha cambiato il database. Tornando indietro si riprende la copia del $(date -r "$copy" '+%d-%m-%Y %H:%M'):"
        say "ciò che è successo dopo si perde, e torna anche la password di allora. Per continuare scrivi sì e premi Invio."
        local answer=
        read -r answer || true
        case "$answer" in sì | si | Sì | Si | SI | SÌ) ;; *) stop "non hai scritto sì: non è cambiato niente." ;; esac
    fi

    say "Torno dalla versione $now alla $target."
    guard
    safety=$COPIES/prima-di-tornare-da-$now.sqlite
    pause_service "$BASE/attuale" || fail "la manutenzione non si accende"
    copy_database "$safety" || fail "la copia del database non riesce"
    write_mark "$now" "$safety"
    if [ -n "$new_migrations" ]; then
        systemctl stop "php$PHP-fpm"
        restore_database "$copy"
    fi
    put_in_use "$target" "di prima"
    say "Fatto: in uso la versione $target. Con «novita-musica aggiorna» si torna all'ultima."
}

show_status() {
    local id jobs
    id=$(current)
    [ -n "$id" ] || stop "non c'è nessuna versione installata."
    jobs=$(systemctl is-active "$JOBS.timer" || true)
    [ "$jobs" = active ] || jobs="FERMI. Lancia: novita-musica riapri"
    echo "Versione:      $id"
    echo "Installazione: $([ "$(environment)" = production ] && echo definitiva || echo "prova, con dati finti")"
    echo "Si può tornare a: $(replaced_by "$id" | grep . || echo "nessuna")"
    if [ -e "$MARK" ]; then
        echo "Pagina:        FERMA, un passaggio si è interrotto. Lancia: novita-musica riapri"
    elif [ -e "$STORAGE/framework/down" ]; then
        echo "Pagina:        FERMA per manutenzione. Lancia: novita-musica riapri"
    elif is_healthy "$id"; then
        echo "Pagina:        risponde"
    else
        echo "Pagina:        NON risponde. Servizi: nginx $(systemctl is-active nginx || true), PHP $(systemctl is-active "php$PHP-fpm" || true)"
    fi
    echo "Lavori:        $jobs, ultimo giro: $(systemctl show -P Result "$JOBS.service") $(systemctl show -P ExecMainExitTimestamp "$JOBS.service")"
    echo "Disco libero:  $(df -h --output=avail "$BASE" | tail -n1 | tr -d ' ')"
    echo "Database:      $(du -h "$DATABASE" | cut -f1)"
    echo "Ultimi errori del programma (chiavi e indirizzi sono coperti):"
    cat "$STORAGE"/logs/novita-musica-*.log 2>/dev/null | grep -E '^\[[0-9-]+ [0-9:]+\]' | tail -n 5 | cut -c1-300 | grep . || echo "  nessuno"
}

# Per una pagina rimasta ferma: finisce il passaggio interrotto, o toglie la manutenzione, senza aggiornare.
reopen() {
    recover
    [ -n "$(current)" ] || stop "non c'è nessuna versione installata: rilancia il comando di installazione."
    resume_service
    say "La pagina è aperta: in uso la versione $(current)."
}

set_password() { artisan "$BASE/attuale" access:password; }
connect_lidarr() { artisan "$BASE/attuale" downloads:connect; }
connect_plex() { artisan "$BASE/attuale" playlists:connect; }

reset_fake_data() {
    [ "$(environment)" = staging ] || stop "i dati finti ci sono solo nella prova."
    artisan "$BASE/attuale" migrate:fresh --seed --force >>"$LOG" 2>&1 || stop "i dati finti non si scrivono: leggi $LOG"
    say "I dati finti sono quelli di partenza. Si entra con la password «dati-finti»."
}

[ "$(id -u)" = 0 ] || { echo "Va lanciato da root, dalla console del container." >&2; exit 1; }
case "${1:-}" in
    aggiorna) take_lock; update "${2:-}" ;;
    attiva) take_lock; activate "$2" "${3:-}" ;; # la chiama solo «aggiorna», dalla versione nuova
    indietro) take_lock; roll_back ;;
    stato) show_status ;;
    riapri) take_lock; reopen ;;
    password) take_lock; set_password ;;
    lidarr) take_lock; connect_lidarr ;;
    plex) take_lock; connect_plex ;;
    dati-finti) take_lock; reset_fake_data ;;
    *) sed -n '2,13s/^# \{0,1\}//p' "$0"; exit 2 ;;
esac
