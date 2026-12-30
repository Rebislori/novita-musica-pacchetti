<?php

declare(strict_types=1);

namespace App\Support;

use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

/**
 * Ogni riga del log passa da qui, anche quelle scritte da Laravel e dalle
 * librerie: chiavi, password e indirizzi email si coprono (regola 9.1). Si
 * lavora sulla riga finita perché un errore porta con sé l'indirizzo
 * chiamato, che può contenere la chiave di Lidarr. Una chiave o un indirizzo da
 * soli, senza un nome accanto, si riconoscono solo se qualcuno li dice: hide().
 */
final class MaskedLogFormatter extends LineFormatter
{
    private const string MASK = '[nascosto]';

    /** Il nome della chiave e ciò che la separa dal valore, anche in un JSON dentro un altro (\"apiKey\":\"…\"). */
    private const string NAME = '((?:api[_-]?key|token|password|secret|authorization)[\w-]*+\\\\*["\']?\s*+(?:=>|[=:]|%3D)\s*+)';

    /** «"password":"una frase"», «"X-Api-Key":["…"]»: fino alle virgolette che chiudono, con le stesse barre davanti. */
    private const string QUOTED = '/'.self::NAME.'(\[?\s*+)(\\\\*)(["\']).*?(?<!\\\\)\3\4/i';

    /** «apikey=…», «X-Api-Key: …», «Authorization: Bearer …», e un valore tra virgolette tagliato a metà. */
    private const string BARE = '/'.self::NAME.'(?!\[?\\\\*["\']?\[nascosto\])(\[?\\\\*["\']?(?:(?:bearer|basic|token)\s+)?)[^\s"\'&,;\]})\\\\]+/i';

    /** «http://utente:password@…». */
    private const string ADDRESS_LOGIN = '~(:(?:\\\\*/){2})[^/\s"\'@\\\\]+(?=@)~';

    private const string EMAIL = '/[^\s<>"\'=:,;()\[\]]+@[^\s<>"\'=:,;()\[\]]+\.[a-z]{2,}/i';

    /** @var list<string> ciò che si copre ovunque sia */
    private static array $hidden = [];

    public function __construct()
    {
        parent::__construct(dateFormat: 'Y-m-d H:i:s', allowInlineLineBreaks: true, ignoreEmptyContextAndExtra: true, includeStacktraces: true);
    }

    /** Da qui in poi questi valori non si scrivono più, nemmeno con altre maiuscole: chi chiama un indirizzo le toglie. */
    public static function hide(string ...$values): void
    {
        self::$hidden = array_values(array_unique([...self::$hidden, ...array_filter($values)]));
        // Il più lungo per primo: se uno è l'inizio di un altro, dell'altro resterebbe la coda.
        usort(self::$hidden, fn (string $one, string $other): int => strlen($other) <=> strlen($one));
    }

    /** Tutti in un passaggio solo, se no un valore potrebbe cambiare la maschera di un altro. Senza valori non trova niente. */
    private static function hiddenPattern(): string
    {
        $values = array_map(fn (string $value): string => preg_quote($value, '/'), self::$hidden);

        return '/'.(implode('|', $values) ?: '(?!)').'/iu';
    }

    public function format(LogRecord $record): string
    {
        // Se la maschera non riesce, meglio perdere la riga che scriverla scoperta.
        return preg_replace(
            [self::hiddenPattern(), self::QUOTED, self::BARE, self::ADDRESS_LOGIN, self::EMAIL],
            [self::MASK, '$1$2$3$4'.self::MASK.'$3$4', '$1$2'.self::MASK, '$1'.self::MASK, self::MASK],
            mb_scrub(parent::format($record), 'UTF-8'),
        )
            ?? "Riga del log tolta: la maschera non è riuscita.\n";
    }
}
