<?php

declare(strict_types=1);

// Perché una lettura non è riuscita: finisce nel log, mai con il testo della pagina (S-SIT-11).
return [
    'attempt_failed' => ':source: tentativo andato male. :reason',
    'review_rejected' => ':source: recensione saltata.',
    'interrupted' => 'Il terzo tentativo si è interrotto a metà.',
    'no_answer' => 'Non risponde.',
    'error_answer' => 'Risponde con l\'errore :status.',
    'not_a_feed' => 'Non manda l\'elenco degli articoli: può essere una pagina di controllo.',
    'no_articles' => 'La pagina non mostra articoli nuovi con una data.',
    'no_text' => 'Un articolo è senza testo: può essere una pagina di controllo, o il sito ha cambiato forma.',
    'no_reviews' => 'Tra i suoi articoli dell\'ultimo mese non si riconosce nessuna recensione: può aver cambiato forma ai titoli.',
    'no_scores' => 'Nessuna recensione ha il voto, e di solito c\'è sempre: può aver cambiato il modo di scriverlo.',
];
