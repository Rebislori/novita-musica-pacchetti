# Playlist (`Playlists`, sigla PLA)

Tiene in Plex quattro playlist da ascoltare con Symfonium: «Novità», «Album col cuore», «Artisti da decidere» e «Da cancellare», che dopo sette giorni fa cancellare i suoi dischi a Lidarr. Le regole, con i casi in numeri, stanno in `docs/specifiche/playlist.md`, `playlist-plex.md`, `playlist-artisti.md` e `playlist-cancellare.md`.

## Confini

- Non ha pagine: ciò che non va lo dice con gli avvisi (`App\Support\Notices`).
- Con Plex si parla solo da `Plex`, con plex.tv solo da `PlexAccount`. Nei test, una richiesta che il Plex finto non conosce è un errore, e una scrittura fuori dalle playlist anche (S-PLA-12).
- Da Download usa `Lidarr` per leggere e, solo da `Eraser`, per far cancellare un disco; `Discography` per chiedere i dischi che mancano: a scaricarli pensa lui.

## Come va

`playlists:update` parte ogni minuto in un servizio suo e lavora una volta all'ora. Un giro (`Round`):

1. **Guarda** (`Keeper::observe`): cosa manca dalle playlist, e se lo ha tolto il proprietario o è sparito da sé. Poi (`Keeper::check`) se gli album che un cuore sta per spostare hanno ancora il loro numero.
2. **Faccine tristi** (`Verdicts`): cosa entra in «Da cancellare» e cosa se ne salva. Prima degli artisti, se no un cuore vecchio farebbe scaricare dei dischi.
3. **Arrivi** (`Arrivals`): i download finiti in Lidarr, e in quali playlist va ogni album.
4. **File** (`Matcher`): gli album in attesa, quando Plex ne ha tutti i file, diventano brani da mettere.
5. **Artisti** (`Artists`): il cuore a un album porta dentro tutto l'artista; se ne entra uno, si cercano i file dei suoi album.
6. **Cuori** (`Promoter`): cosa passa da una playlist all'altra, e cosa esce.
7. **Scrive** (`Keeper::write`): la differenza tra ciò che si vuole e ciò che c'è. «Da cancellare» per prima e «Novità» per ultima: un album esce da dov'era quando di là Plex lo ha preso.
8. **Cancella** (`Eraser`): i dischi arrivati al loro giorno, uno alla volta e dopo aver riletto tutto.

Tutto ciò che si decide sta nel database, e a Plex si scrive solo alla fine: se si spegne a metà, il giro dopo riparte dalla differenza.

## Dove sta cosa

| File | Cosa |
|---|---|
| `UpdatePlaylistsCommand`, `Round` | il giro: quando tocca, mai due insieme, l'avviso se Plex non va |
| `ConnectCommand`, `PlexAccount`, `PlexConnection` | «novita-musica plex»: il codice, quale Plex, il file `storage/app/plex.json` |
| `Plex`, `PlexTrack` | le richieste, e un brano com'è in Plex |
| `PlexUnavailable`, `PlexProblem` | Plex non si può usare: si ferma il giro |
| `Finder`, `TrackPairs` | quale brano di Plex è un file di Lidarr; quale brano nuovo prende il posto di uno vecchio |
| `Hearts` | i cuori che ci sono adesso, e quali contano |
| `SadFaces` | le facce tristi che ci sono adesso, e quali contano |
| `Verdicts` | tra un cuore e una faccina chi vince: cosa entra in «Da cancellare», cosa si salva, quando sono troppe |
| `Deletion`, `Obstacle` | un disco in «Da cancellare»: il suo giorno, e cosa lo ferma |
| `Absence` | se il programma è stato fermo, o è tornato a una copia di prima: i giorni ripartono |
| `Eraser` | la cancellazione, con tutti i controlli prima |
| `DeletionNotices` | l'avviso con i dischi e i giorni, e gli avvisi su ciò che li ferma |
| `Samples` | i due brani di «Novità» |
| `PlaylistOrder` | dove va ogni brano, con le mosse che servono |
| `LibraryAlbum`, `LibraryTrack` | un album e i suoi brani, come li conosce il programma |
| `Playlist`, `Placement`, `PlacedTrack` | una playlist, gli album che ci sono entrati, i brani voluti e quelli messi |
| `JudgedArtist` | gli artisti passati da «Artisti da decidere» |

## Da sapere

- **Come risponde Plex**, chiamata per chiamata, e cosa non è mai stato provato: `docs/come-risponde-plex.md`.
- **`is_wanted` è ciò che si vuole, `placed_as` ciò che in Plex c'è**: il numero del brano com'era quando si è visto nella playlist. Un brano mai visto lì non può averlo tolto il proprietario.
- **Un album in attesa (`waiting_since`) non si tocca**: i suoi numeri in Plex possono non valere più, o essere di un'altra musica. Vale anche per i suoi cuori, che aspettano; non in «Da cancellare», dove un cuore o una faccina tolta salvano il disco anche allora: quando Plex trova i file nuovi cambia i numeri, e quel gesto non si vede più.
- **Una faccina su un album in attesa** lo segna subito, ma in «Da cancellare» entra quando Plex ne ha trovato i file: fino ad allora resta dov'era.
- **Se spariscono quasi tutti insieme** è Plex che ha rifatto la libreria, o è tornato a una sua copia: si ricontrollano tutti gli album mai passati dalle playlist, circa tre richieste a Plex e due a Lidarr l'uno. Dopo un anno sono migliaia, e il giro dura minuti. Due album migliorati nella stessa ora non bastano.
- **Un cuore conta dal giorno in cui è stato messo** (`lastRatedAt`), non da quando il programma lo vede: quelli di prima del collegamento no, finché non si tolgono e si rimettono (S-PLA-23).
- **Un brano che Plex rifiuta** non ferma il giro: se era insieme ad altri si riprova a metà per volta, il suo album torna in attesa, e nel log va una riga per giro. Dopo un giorno di giri con almeno un rifiuto, un avviso.
- **Stesso numero, un'altra cartella**: Lidarr le ha cambiato nome, o Plex ha dato quel numero a un'altra musica. Il brano tolto non si rimette subito: `placed_as` resta, si ricercano i file, e chi ha ancora il suo numero lo ha tolto il proprietario (`Keeper::settleDoubts`).
- **Un cuore a un album uscito da «Novità» senza passare da «Album col cuore» non fa niente**: è la lettura stretta di Q-062.
- **`gestures_spent_at` di un album**: cuori e faccine messi fino a lì hanno già avuto effetto e non contano più. È ciò che impedisce alla stessa faccina di riportare un disco salvato in «Da cancellare». Un disco salvato e una faccina nuova nella stessa ora: non si sa quale è venuta dopo, e il disco resta salvo.
- **`sad_as` di un brano** è il suo numero in Plex quando si è vista la faccina: se il numero è lo stesso e la faccina non c'è, l'ha tolta il proprietario; se il numero è un altro è cambiato il file, e non si sa.
- **Da `started_at` in poi una cancellazione si finisce**: i file spariscono perché lo vuole il programma, e non sono dischi spariti. Un cuore la ferma lo stesso, e il disco torna in attesa dei file rimasti. Se intanto Plex ha cambiato i numeri un cuore non si vedrebbe: si ricomincia da capo, giorni compresi (`Deletion::startAgain()`).
- **Un disco cancellato si dimentica** (`library_albums` compreso) solo quando dalla playlist è uscito l'ultimo brano. Resta la riga in `deleted_albums`.
- **Cosa non si può vedere**: un gesto su un numero di Plex che il programma non conosce ancora. Succede se i file nuovi di Lidarr, o una libreria rifatta, arrivano nella stessa ora del gesto; di più, se intanto Plex o Lidarr sono spenti. Una faccina così si perde, e il disco resta; di un cuore così i sette giorni ripartono, e l'avviso resta in cima alla lista. Se Plex cambia il numero dell'album e non dei brani, un cuore all'album e una faccina tolta non si vedono, ma il disco resta fermo, e un avviso lo dice.
- **Prima di cancellare si guardano tutte le copie** (`Finder::copies()`): lo stesso file può stare in due librerie di Plex, e il cuore su quella che il programma non segue.
- **Lidarr spento non ferma il giro**: cuori e uscite vanno avanti, gli arrivi aspettano.
- **L'ora dell'ultimo giro, da quando Plex tace e da quando rifiuta** stanno nella cache, non nel database: tornando indietro di versione non tornano vecchie.
- **Se si ripristina una copia di prima che nascesse una playlist**, il programma non sa che è sua: ne crea una nuova, e quella vecchia si cancella a mano. Lo stesso se Plex la crea ma la risposta si perde.
