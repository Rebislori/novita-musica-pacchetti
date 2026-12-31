<?php

declare(strict_types=1);

return [
    // I nomi delle playlist in Plex: il proprietario può cambiarli lì (S-PLA-15).
    'samples' => 'Novità',
    'hearted_albums' => 'Album col cuore',
    'artists_to_judge' => 'Artisti da decidere',
    'albums_to_delete' => 'Da cancellare',

    // Dalla console, con «novita-musica plex» (S-PLA-11).
    'fake_data' => 'Qui i dati sono finti: Plex si collega solo nella definitiva.',
    'already_connected' => 'Plex è già collegato: con il codice nuovo si rifà il collegamento.',
    'which_account' => 'Usa l\'account con cui Symfonium entra in Plex: cuori e playlist sono di chi li mette.',
    'code' => 'Sul telefono apri  plex.tv/link  e scrivi il codice:  :code',
    'waiting' => 'Aspetto al massimo cinque minuti.',
    'no_account' => 'plex.tv non risponde: riprova tra qualche minuto.',
    'code_unused' => 'Il codice non è stato usato in tempo: rilancia il comando.',
    'no_plex' => 'Con questo account non trovo un Plex di casa che risponda e abbia della musica: controlla l\'account, e che Plex sia acceso.',
    'unchanged' => 'Non è cambiato niente.',
    'connected' => 'Plex è collegato. Le playlist si fanno da sole, un giro all\'ora: il primo comincia adesso.',

    // Nel log: mai l'indirizzo, la chiave o ciò che Plex ha risposto (S-PLA-13).
    'log_unavailable' => 'Plex non si legge. :reason',
    'log_no_answer' => 'Non risponde.',
    'log_error_answer' => 'Risponde con l\'errore :status.',
    'log_no_libraries' => 'Risponde, ma non vede nessuna libreria di musica.',
    'log_key_refused' => 'Non accetta la chiave.',
    'log_refused' => 'Plex rifiuta una scrittura (:request) con l\'errore :status.',
    'log_stuck' => '«:title» di :artist non si cancella: :reason',
    // Di ogni disco cancellato resta questa riga (S-PLA-30).
    'log_deleted' => '«:title» di :artist cancellato il :day: i file sono nel cestino di Lidarr.',
    'log_no_lidarr' => 'Le playlist vanno avanti senza Lidarr. :reason',
];
