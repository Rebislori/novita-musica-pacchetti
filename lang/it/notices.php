<?php

declare(strict_types=1);

return [
    'jobs_stopped' => 'I lavori automatici sono fermi: la lista non si aggiorna da sola. Dalla console del container lancia «novita-musica stato».',
    'disk_low' => 'Lo spazio su disco sta per finire. Dalla console del container lancia «novita-musica stato».',
    'discography_stalled' => 'Un disco che completa un artista è fermo in Lidarr, «:title»: guardalo lì. Intanto non ne chiedo altri.',
    'plex_silent' => 'Plex non risponde da un giorno: le playlist sono ferme. Controlla che sia acceso.',
    'plex_key_refused' => 'Plex non accetta più la chiave: le playlist sono ferme. Dalla console del container lancia «novita-musica plex».',
    'plex_refusing' => 'Plex risponde, ma da un giorno rifiuta delle modifiche alle playlist: a qualcuna può mancare un album. Dalla console del container lancia «novita-musica stato»: il motivo è tra le ultime righe.',
    'plex_incomplete' => '{0} Plex non vede ancora tutti i brani di «:title» di :artist, che per questo non entra nelle playlist: prova ad aggiornare la libreria in Plex.|{1} Plex non vede ancora tutti i brani di «:title» di :artist e di un altro album, che per questo non entrano nelle playlist: prova ad aggiornare la libreria in Plex.|[2,*] Plex non vede ancora tutti i brani di «:title» di :artist e di altri :count album, che per questo non entrano nelle playlist: prova ad aggiornare la libreria in Plex.',
    'library_gone' => 'Plex non vede più nessuno degli album delle playlist: controlla che il disco della musica sia collegato. Intanto le playlist restano così.',

    // L'avviso con i dischi che stanno per cancellarsi (S-PLA-33).
    'deletions' => '{1} Un disco sta per cancellarsi.|{2} Due dischi stanno per cancellarsi.|[3,*] :count dischi stanno per cancellarsi.',
    'deletion_on' => '«:title» di :artist, il :date',
    'deletion' => '«:title» di :artist',
    'deletions_help' => '{1} Per tenerlo mettigli il cuore, o toglilo da «Da cancellare».|[2,*] Per tenerne uno mettigli il cuore, o toglilo da «Da cancellare».',

    'deletion_stuck' => '{0} «:title» di :artist non si cancella ancora: :reason|{1} «:title» di :artist e un altro disco non si cancellano ancora: :reason|[2,*] «:title» di :artist e altri :count dischi non si cancellano ancora: :reason',
    'stuck_incomplete' => 'Plex non ne vede tutti i brani. Prova ad aggiornare la libreria in Plex.',
    'stuck_different_files' => 'i file che vede Plex non sono quelli che ha Lidarr. Prova ad aggiornare la libreria in Plex.',
    'stuck_queued' => 'in Lidarr c\'è un download che lo riguarda. Se è fermo, toglilo dalla coda.',
    'stuck_lidarr_silent' => 'Lidarr non risponde. Riprovo ogni ora.',
    'stuck_gone' => 'Lidarr non ha più questo disco. Per tenerlo mettigli il cuore; se no, cancellane i file a mano.',
    'stuck_not_deleted' => 'Lidarr non riesce a cancellarne i file. Controlla che il disco della musica e quello del cestino siano collegati e non pieni.',
    'bin_off' => 'Il cestino di Lidarr è spento: «Da cancellare» non cancella niente finché non lo accendi, in Lidarr, Settings, Media Management.',
    'bin_emptied_early' => '{1} Il cestino di Lidarr si svuota dopo un giorno: «Da cancellare» non cancella niente finché non sono almeno 30, in Lidarr, Settings, Media Management.|[2,*] Il cestino di Lidarr si svuota dopo :count giorni: «Da cancellare» non cancella niente finché non sono almeno 30, in Lidarr, Settings, Media Management.',
    'bin_inside_music' => 'Il cestino di Lidarr è dentro la cartella della musica: «Da cancellare» non cancella niente finché non lo sposti fuori, in Lidarr, Settings, Media Management.',
    'half_deleted' => '«:title» di :artist è salvo, ma Lidarr aveva già cominciato a cancellarlo: se gli mancano dei brani, sono nel suo cestino. Lidarr non lo segue più.',
    'too_many_faces' => 'In un\'ora sola hanno avuto la faccina triste :count dischi: sono troppi, e non ne ho messo nessuno in «Da cancellare». Se erano vere, rimettile.',
    'missed_faces' => '{1} Il programma è stato fermo, o è tornato a una copia di prima: la faccina triste messa a un disco non conta più. Se era vera, rimettila.|[2,*] Il programma è stato fermo, o è tornato a una copia di prima: le faccine tristi messe a :count dischi non contano più. Se erano vere, rimettile.',
];
