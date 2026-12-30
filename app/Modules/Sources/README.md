# Siti (`Sources`, sigla SIT)

Ogni mattina legge i quattro siti di recensioni e consegna alla Lista gli album trovati, con voto, genere e link. Le regole, con i casi in numeri, stanno in `docs/specifiche/siti.md`; gli indirizzi e le misure di ogni sito in `docs/terzi.md`.

## Confini

- Non decide che cosa si vede: consegna tutto alla Lista con `Inbox::receive()`, e com'è andata con `Inbox::recordReading()`.
- Non ha pagine. I dati suoi sono una tabella, `daily_readings`: a che punto è la lettura di ogni sito.
- Il comando `sources:read` parte ogni minuto e quasi sempre non fa niente. Ha un servizio suo (`server/systemd/novita-musica-siti.service`), così la prima lettura, che dura minuti, non ferma gli altri lavori.

## Dove sta cosa

| File | Cosa |
|---|---|
| `ReadSourcesCommand` | l'elenco dei siti, il blocco contro due letture insieme, il rifiuto dove ci sono dati finti |
| `DailyReading` | quando si legge, i tre tentativi, da quale giorno |
| `Reader` | un tentativo: fin dove andare indietro, quando il sito «non va», un articolo solo per album, la consegna |
| `AngryMetalGuy`, `LastRites`, `Extreminal`, `MetalUnderground` | un sito ciascuno: dove si legge e che cosa è una recensione |
| `Feed` | gli articoli di un feed, pagina dopo pagina |
| `AlbumName`, `Score`, `Genres` | artista e titolo, voto da 0 a 5, l'elenco dei generi |
| `Web` | le richieste: attesa, nome del programma, tempo massimo |
| `lets-encrypt.pem` | i certificati intermedi che Metal Underground non manda |

## Da sapere

- **Un sito nuovo** è una classe che segue `Source`, aggiunta in `ReadSourcesCommand`, con la sua riga in `docs/terzi.md` e la sua forma in `tests/Modules/Sources/FakeSources.php`.
- **Se un sito cambia forma** la lettura fallisce e la lista lo dice; il perché è nel log, con `novita-musica stato`.
- **Un genere che manca** si aggiunge a `Genres`, parola per parola: `CLEAR` se basta da solo in mezzo a una frase, `VAGUE` se lì può voler dire altro.
- **I testi di Angry Metal Guy non li legge Claude** (lo vieta il sito): si guardano solo i conti, e nei test gli articoli sono inventati.
- **I due certificati scadono il 02-09-2028**, e il sito può passare prima a un altro intermedio: allora Metal Underground «non risponde». Quelli nuovi stanno su letsencrypt.org/certificates.
- Una lettura rimasta a metà fino alle 6:00 dopo si lascia perdere: comincia quella del giorno nuovo.
