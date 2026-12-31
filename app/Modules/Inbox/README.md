# Lista (`Inbox`, sigla LIS)

Le due pagine del programma: «Da scegliere», con gli album trovati nei siti, e «Scelti», con che fine hanno fatto. Le regole, con i casi in numeri, stanno in `docs/specifiche/lista.md` e `lista-scelti.md`.

## Confini

- Non legge i siti e non parla con Lidarr. Gli altri moduli entrano solo da `Inbox`: `receive()` per una recensione, `recordStatus()` per lo stato di un album scelto e la nota da leggere sotto, `recordReading()` per com'è andata una lettura, `discard()` per un disco cancellato dalla libreria: esce da «Scelti» e non si propone in «Da scegliere», nemmeno se un sito lo recensisce dopo (S-PLA-29).
- Le ore si passano sempre da `LocalClock::now()`: i giorni della lista sono quelli italiani.

## Dove sta cosa

| File | Cosa |
|---|---|
| `Album` | tutte le regole: quando un album si vede, l'ordine, il mese, la scelta, «Annulla», «No», lo swipe; quando due nomi sono lo stesso album (`key()`) |
| `AlbumStatus` | i cinque stati, e quali si tolgono |
| `StatusNote` | cosa si legge sotto un album di «Scelti» |
| `Reading` | l'ultima lettura di ogni sito, di Lidarr e di MusicBrainz, e quando avvisare |
| `ChosenNotice` | gli avvisi in cima a «Scelti»: se Lidarr non si legge, solo quello |
| `Announcement` | l'avviso con i dischi che stanno per cancellarsi, in cima alle due pagine: cosa dire lo decide Playlist (S-PLA-33) |
| `IncomingReview` | una recensione prima di entrare: rifiuta quelle incomplete |
| `ToChooseCard`, `ChosenRow`, `DatedText` | un album, e una frase con la sua data, con i valori già pronti per la pagina |
| `InboxController` | le due pagine e i gesti |
| `public/js/inbox.js` | tocchi e swipe: manda il gesto e mette l'album risposto al posto di quello toccato |

## Da sapere

- **Nascosto e sparito non sono colonne.** Un album è nascosto se ha solo voti bassi, ed è sparito se `leaves_on` è passato: si calcola ogni volta, così una recensione nuova basta a cambiarlo.
- **Una rilettura senza voto non cambia niente.** Se un sito aveva dato un voto e la lettura dopo non lo trova, resta quello di prima: se no un album nascosto tornerebbe in lista da solo (S-LIS-09).
- **Scartato invece è una colonna** (`is_dismissed`): è una scelta del proprietario, e nessuna recensione la cambia. Le recensioni si ricordano lo stesso (S-LIS-21).
- **Scegliere, annullare, scartare e togliere sono scritture sole con la condizione dentro**: due richieste insieme danno lo stesso risultato di una.
- **Il minuto di «Annulla» lo decide il programma**, non il telefono: il pulsante che resta in una pagina vecchia riceve «È già partito». Download consegna a Lidarr solo album scelti da almeno un minuto, che chiede ad `Album::readyForLidarr()` (S-LIS-20).
- I gesti si provano in `scripts/pagine/gesti.html`, dentro `make controlli`.
