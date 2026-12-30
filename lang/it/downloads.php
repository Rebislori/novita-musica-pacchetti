<?php

declare(strict_types=1);

return [
    // Dalla console, con «novita-musica lidarr» (S-DOW-17).
    'fake_data' => 'Qui i dati sono finti: Lidarr si collega solo nella definitiva.',
    'already_connected' => 'Lidarr è già collegato: ciò che lasci vuoto resta com\'è.',
    'ask_address' => 'Indirizzo di Lidarr, come lo scrivi nel browser (di solito finisce con :8686)',
    'ask_key' => 'Chiave API di Lidarr, dalle sue impostazioni generali (non si vede mentre la scrivi)',
    'ask_contact' => 'Contatto per MusicBrainz, che lo chiede a ogni programma: un indirizzo email o una pagina web',
    'all_needed' => 'La prima volta servono tutti e tre: indirizzo, chiave e contatto.',
    'bad_address' => 'L\'indirizzo non è scritto bene: usa quello con i numeri, come http://192.0.2.10:8686.',
    'bad_key' => 'La chiave contiene segni che una chiave non ha: copiala di nuovo da Lidarr.',
    'bad_contact' => 'Il contatto deve essere un indirizzo email, o una pagina web che comincia con http.',
    'no_answer' => 'A quell\'indirizzo Lidarr non risponde: controlla l\'indirizzo, e che sia acceso.',
    'key_refused' => 'Lidarr risponde, ma non accetta la chiave: copiala di nuovo dalle sue impostazioni generali.',
    'not_lidarr' => 'A quell\'indirizzo risponde qualcosa che non è Lidarr: copia l\'indirizzo dal browser, con Lidarr aperto sulla sua prima pagina.',
    'unchanged' => 'Non è cambiato niente.',
    'connected' => 'Lidarr è collegato. Entro cinque minuti «Scelti» dice quando lo ha letto.',

    // Nel log: mai l'indirizzo, la chiave o ciò che Lidarr ha risposto (S-DOW-18).
    'log_unavailable' => 'Lidarr non si legge. :reason',
    'log_no_answer' => 'Non risponde.',
    'log_error_answer' => 'Risponde con l\'errore :status.',
    'log_key_refused' => 'Non accetta la chiave.',
    'log_refused' => 'Lidarr rifiuta «:title»: :reason',
    'log_not_searched' => 'Lidarr non cerca «:title»: :reason',
    'log_refusal' => 'errore :status.',
    'log_silent_catalog' => 'non risponde solo per questo album.',
    'log_unexpected' => '«:title» non è partito per un errore non previsto, scritto qui sotto. Si riprova domani.',
    'log_no_folder' => 'non ha una cartella della musica.',
    'log_not_lidarr' => 'Al suo indirizzo risponde qualcosa che non è Lidarr.',
];
