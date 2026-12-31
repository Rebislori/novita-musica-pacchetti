# Download (`Downloads`, sigla DOW)

Fa scaricare a Lidarr gli album scelti e ne riporta lo stato in «Scelti». Le regole, con i casi in numeri, stanno in `docs/specifiche/download.md` e `download-stati.md`.

## Confini

- Non ha pagine: lo stato di un album e com'è andata una lettura li dice alla Lista, con `Inbox::recordStatus()` e `Inbox::recordReading()`. Frasi e avvisi li mostra lei.
- Con Lidarr si parla solo da `Lidarr`, con MusicBrainz solo da `MusicBrainz`. Cosa non si chiede mai a Lidarr lo dice S-DOW-19: nei test, una richiesta che il Lidarr finto non conosce è un errore.

## Come va

Ogni minuto, da `routes/console.php`, prima la lettura (ogni cinque) e poi le consegne:

1. **Consegna** (`Deliverer`): album scelto → codice da MusicBrainz → album in Lidarr, aggiunto se manca. Un tentativo lascia una riga in `deliveries`: quando si riprova, o l'album seguito.
2. **Lettura** (`StatusReader`): coda, storia, poi gli album seguiti uno per uno. Riconosce anche un album «In attesa» arrivato in Lidarr a mano.
3. **Un album** (`Follower`): che sia appena consegnato o riletto, ciò che Lidarr ne dice diventa uno stato e, se tocca a lui, una ricerca.

## Dove sta cosa

| File | Cosa |
|---|---|
| `Rounds` | i due giri: niente se Lidarr non è collegato, avviso se non si può usare |
| `Deliverer`, `Delivery` | le consegne; quando si riprova, e quando si smette |
| `StatusReader`, `Follower` | la lettura degli stati; lo stato di un album |
| `FollowedAlbum` | un album in Lidarr: quando si cerca, quante volte, cosa ha fermato il proprietario |
| `MusicBrainz`, `CatalogEntry` | la domanda al catalogo; quale voce è quella giusta |
| `Lidarr` | le richieste: tempo massimo, chiave, cosa vuol dire ogni risposta |
| `LidarrAlbum`, `QueuedAlbum`, `History` | ciò che Lidarr dice di un album, della coda e di ciò che è successo da poco |
| `LidarrUnavailable`, `LidarrProblem` | Lidarr non si può usare: si ferma tutto |
| `CatalogUnavailable` | MusicBrainz o il catalogo di Lidarr non risponde: si fermano le consegne |
| `AlbumRefused` | Lidarr non vuole un album: si passa agli altri |
| `EntryUnavailable` | Lidarr dà errore cercando un album nel catalogo: se per il resto il catalogo risponde è un rifiuto (`Lidarr::isCatalogUp()`), se no si fermano le consegne |
| `Discography`, `DiscographyAlbum` | i dischi che mancano a un artista, da far scaricare senza che siano stati scelti |
| `RecycleBin` | il cestino di Lidarr: se va bene per cancellare (S-PLA-30) |
| `DeletedAlbum` | i dischi che ha fatto cancellare Playlist: non si riscaricano per completare un artista (S-PLA-29) |
| `Arrival` | quando un album è arrivato, dalla sua storia |
| `Connection`, `ConnectCommand` | indirizzo, chiave e contatto, nel file `storage/app/lidarr.json`; le tre domande di `novita-musica lidarr` |

## Da sapere

- **Come risponde Lidarr**, chiamata per chiamata: `docs/come-risponde-lidarr.md`.
- **Cancellare lo decide Playlist** (`Eraser`): qui ci sono solo le richieste, `Lidarr::unfollow()` e `deleteFiles()`. Un disco cancellato apposta fa ripartire il conto di `Arrival`: se torna, è nuovo.
- **Il collegamento è in un file e non nel database**: `indietro` rimette il database di prima, e con lui una chiave vecchia.
- **Chi crea una `Connection` ne fa coprire indirizzo e chiave nel log**, da lì in poi: vale anche per la chiave sbagliata che si sta provando.
- **Un rinvio non si segue**: la chiave finirebbe a un altro indirizzo. Con una «URL Base» in Lidarr, l'indirizzo si scrive intero, `/lidarr` compreso.
- **Lidarr spento scrive nel log una riga sola**, quando smette: l'avviso in «Scelti» dice il resto.
- **Le consegne non hanno un servizio loro**, come invece i siti: dopo 40 secondi non cominciano un altro album e riprendono al minuto dopo, così gli stati si leggono lo stesso.
- **MusicBrainz è spesso sovraccarico**: il 2026-12-30, per più di mezz'ora, ha risposto a una domanda su dieci o meno. Per questo si riprova a ogni giro, e finché l'album non arriva a Lidarr «Scelti» lo dice (S-DOW-24, S-DOW-28).
- **Se il catalogo di Lidarr va, ma lento**, oltre `CATALOG_CHECK_SECONDS`, risulta giù: un album che dà errore si riprova a ogni giro invece che ogni giorno, e non diventa «Non trovato». Nessuna scelta si perde; se succede per giorni, si alza quel numero.
- **Una ricerca si conta quando finisce** (`lastSearchTime`), chiunque l'abbia chiesta; quella di un album appena aggiunto parte alla lettura dopo, perché prima Lidarr non sa quanto dura e scarta tutto.
- **Un album che dà errore non sta mai davanti agli altri**: si segna provato prima di provare, e al giro dopo passa in fondo (`Delivery::next()`).
- **«Lo hai fermato tu» può comparire per sbaglio**, dopo un riavvio di Lidarr o se il programma che scarica non risponde: la coda è vuota per qualche minuto. Torna giusto da solo quando l'album riappare in coda, arriva o fallisce.
- **Un errore non previsto su un album non è un rifiuto**: si legge solo nel log, l'album resta «In ricerca» e si riprova ogni giorno. Se fosse un errore del programma, contarlo farebbe perdere tutte le scelte in una settimana.
- **Se Lidarr perde tutti gli album e poi se ne sceglie uno nuovo**, alla lettura dopo non mancano più tutti: gli altri diventano «Non trovato», «Non è più in Lidarr», come dice S-DOW-13.
