# Playlist (`Playlists`, sigla PLA)

Tiene in Plex tre playlist da ascoltare con Symfonium: «Novità», «Album col cuore», «Artisti da decidere». Le regole, con i casi in numeri, stanno in `docs/specifiche/playlist.md`, `playlist-plex.md` e `playlist-artisti.md`.

## Confini

- Non ha pagine: ciò che non va lo dice con gli avvisi (`App\Support\Notices`).
- Con Plex si parla solo da `Plex`, con plex.tv solo da `PlexAccount`. Nei test, una richiesta che il Plex finto non conosce è un errore, e una scrittura fuori dalle playlist anche (S-PLA-12).
- Da Download usa `Lidarr` per leggere e `Discography` per chiedere i dischi che mancano: a scaricarli pensa lui.

## Come va

`playlists:update` parte ogni minuto in un servizio suo e lavora una volta all'ora. Un giro (`Round`):

1. **Guarda** (`Keeper::observe`): cosa manca dalle playlist, e se lo ha tolto il proprietario o è sparito da sé. Poi (`Keeper::check`) se gli album che un cuore sta per spostare hanno ancora il loro numero.
2. **Arrivi** (`Arrivals`): i download finiti in Lidarr, e in quali playlist va ogni album.
3. **File** (`Matcher`): gli album in attesa, quando Plex ne ha tutti i file, diventano brani da mettere.
4. **Artisti** (`Artists`): il cuore a un album porta dentro tutto l'artista; se ne entra uno, si cercano i file dei suoi album.
5. **Cuori** (`Promoter`): cosa passa da una playlist all'altra, e cosa esce.
6. **Scrive** (`Keeper::write`): la differenza tra ciò che si vuole e ciò che c'è. «Novità» per ultima: un album ne esce quando in «Album col cuore» Plex lo ha preso.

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
| `Samples` | i due brani di «Novità» |
| `PlaylistOrder` | dove va ogni brano, con le mosse che servono |
| `LibraryAlbum`, `LibraryTrack` | un album e i suoi brani, come li conosce il programma |
| `Playlist`, `Placement`, `PlacedTrack` | una playlist, gli album che ci sono entrati, i brani voluti e quelli messi |
| `JudgedArtist` | gli artisti passati da «Artisti da decidere» |

## Da sapere

- **Come risponde Plex**, chiamata per chiamata, e cosa non è mai stato provato: `docs/come-risponde-plex.md`.
- **`is_wanted` è ciò che si vuole, `placed_as` ciò che in Plex c'è**: il numero del brano com'era quando si è visto nella playlist. Un brano mai visto lì non può averlo tolto il proprietario.
- **Un album in attesa (`waiting_since`) non si tocca**: i suoi numeri in Plex possono non valere più, o essere di un'altra musica. Vale anche per i suoi cuori, che aspettano.
- **Se spariscono quasi tutti insieme** è Plex che ha rifatto la libreria, o è tornato a una sua copia: si ricontrollano tutti gli album mai passati dalle playlist, circa tre richieste a Plex e due a Lidarr l'uno. Dopo un anno sono migliaia, e il giro dura minuti. Due album migliorati nella stessa ora non bastano.
- **Un cuore conta dal giorno in cui è stato messo** (`lastRatedAt`), non da quando il programma lo vede: quelli di prima del collegamento no, finché non si tolgono e si rimettono (S-PLA-23).
- **Un brano che Plex rifiuta** non ferma il giro: se era insieme ad altri si riprova a metà per volta, il suo album torna in attesa, e nel log va una riga per giro. Dopo un giorno di giri con almeno un rifiuto, un avviso.
- **Stesso numero, un'altra cartella**: Lidarr le ha cambiato nome, o Plex ha dato quel numero a un'altra musica. Il brano tolto non si rimette subito: `placed_as` resta, si ricercano i file, e chi ha ancora il suo numero lo ha tolto il proprietario (`Keeper::settleDoubts`).
- **Un cuore a un album uscito da «Novità» senza passare da «Album col cuore» non fa niente**: è la lettura stretta di Q-062.
- **Lidarr spento non ferma il giro**: cuori e uscite vanno avanti, gli arrivi aspettano.
- **L'ora dell'ultimo giro, da quando Plex tace e da quando rifiuta** stanno nella cache, non nel database: tornando indietro di versione non tornano vecchie.
- **Se si ripristina una copia di prima che nascesse una playlist**, il programma non sa che è sua: ne crea una nuova, e quella vecchia si cancella a mano. Lo stesso se Plex la crea ma la risposta si perde.
