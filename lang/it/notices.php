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
];
