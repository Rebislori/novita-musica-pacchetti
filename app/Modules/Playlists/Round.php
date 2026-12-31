<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\Connection;
use App\Modules\Downloads\Lidarr;
use App\Modules\Downloads\LidarrUnavailable;
use App\Support\Notices;
use App\Support\NoticeTopic;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Un giro delle playlist: guarda cosa è cambiato in Plex e in Lidarr, decide, e scrive (S-PLA-10). */
final readonly class Round
{
    /** Poco meno di un'ora: chi aspetta entra entro l'ora, contando quanto dura il giro. */
    private const int MINUTES = 55;

    private const string STARTED = 'playlists.started';

    private const string SILENT_SINCE = 'playlists.silent_since';

    private const string REFUSING_SINCE = 'playlists.refusing_since';

    public function __construct(private PlexConnection $connection) {}

    public static function isDue(CarbonImmutable $now): bool
    {
        $started = Cache::get(self::STARTED);

        return ! is_string($started) || CarbonImmutable::parse($started)->addMinutes(self::MINUTES)->lte($now);
    }

    /** Un collegamento nuovo non aspetta l'ora: si parte al minuto dopo. */
    public static function hurry(): void
    {
        Cache::forget(self::STARTED);
    }

    public function run(CarbonImmutable $now): void
    {
        Cache::forever(self::STARTED, $now->toIso8601String());
        Absence::check($now);
        $isPlexThere = true;

        try {
            Notices::tell(NoticeTopic::Playlists, $this->update($now));
            Cache::forget(self::SILENT_SINCE);
        } catch (PlexUnavailable $stop) {
            $isPlexThere = false;
            Log::warning(__('playlists.log_unavailable', ['reason' => $stop->getMessage()]));
            Notices::tell(NoticeTopic::Playlists, [$this->explain($stop->problem) => $this->aDayAfter(self::SILENT_SINCE, $now)]);
        }

        DeletionNotices::tell($now, $isPlexThere);
    }

    /** @return array<string, CarbonImmutable> gli avvisi da dare, e da quando */
    private function update(CarbonImmutable $now): array
    {
        $plex = new Plex($this->connection);
        $keeper = new Keeper($plex, $this->connection->server);
        $keeper->observe($now);
        $faces = SadFaces::in($plex);
        $hearts = Hearts::in($plex, $this->connection->since, $faces);
        $verdicts = new Verdicts($plex, $hearts, $faces);
        $keeper->check($hearts->albumsAboutToMove($now)->merge($verdicts->albumsToCondemn()), $now);
        // Prima degli artisti: il cuore a un album che poi ha avuto una faccina triste non deve far scaricare niente (S-PLA-25).
        $verdicts->apply($now);
        $isLibraryThere = true;
        // Senza Lidarr non si sa cosa è arrivato; i cuori e le uscite vanno avanti lo stesso.
        $isLidarrThere = $this->withLidarr(function (Lidarr $lidarr) use ($plex, $keeper, $hearts, $now, &$isLibraryThere): void {
            $isLibraryThere = $this->readLibrary($lidarr, $plex, $keeper, $hearts, $now);
        });
        new Promoter($hearts)->promote($now);
        $keeper->write($now);
        Deletion::countDays($now);
        $isLidarrThere = $isLidarrThere && $this->withLidarr(fn (Lidarr $lidarr) => new Eraser($lidarr, $plex, $this->connection)->run($now));

        if (! $isLidarrThere) {
            Deletion::stickDue($now);
        }

        $keeper->removeDeleted($now);

        return $this->tellRefusals($plex, $now) + ($isLibraryThere ? $this->tellWaiting($now) : [__('notices.library_gone') => $now]);
    }

    /** @return bool falso se la musica delle playlist è sparita tutta insieme */
    private function readLibrary(Lidarr $lidarr, Plex $plex, Keeper $keeper, Hearts $hearts, CarbonImmutable $now): bool
    {
        new Arrivals($lidarr)->read($now);
        $matcher = new Matcher($lidarr, new Finder($plex), $hearts);
        $isLibraryThere = $matcher->match($now);
        $keeper->settleDoubts();

        // Un artista che entra porta con sé altri album da cercare in Plex.
        return new Artists($lidarr, $hearts)->judge($now) ? $matcher->match($now) : $isLibraryThere;
    }

    /**
     * @param  Closure(Lidarr): void  $use
     * @return bool falso se non è collegato, o non risponde
     */
    private function withLidarr(Closure $use): bool
    {
        $connection = Connection::saved();

        if ($connection === null) {
            return false;
        }

        try {
            $use(new Lidarr($connection));
        } catch (LidarrUnavailable $stop) {
            Log::warning(__('playlists.log_no_lidarr', ['reason' => $stop->getMessage()]));

            return false;
        }

        return true;
    }

    /** @return array<string, CarbonImmutable> Plex risponde, ma da un giorno c'è sempre qualcosa che non accetta (S-PLA-10) */
    private function tellRefusals(Plex $plex, CarbonImmutable $now): array
    {
        if ($plex->isRefusing) {
            return [__('notices.plex_refusing') => $this->aDayAfter(self::REFUSING_SINCE, $now)];
        }

        Cache::forget(self::REFUSING_SINCE);

        return [];
    }

    /** @param string $since da quando dura, che resta segnato finché non passa */
    private function aDayAfter(string $since, CarbonImmutable $now): CarbonImmutable
    {
        return CarbonImmutable::parse(Cache::rememberForever($since, fn (): string => $now->toIso8601String()))->addDay();
    }

    /** @return array<string, CarbonImmutable> gli album di «Novità» che Plex non vede ancora tutti, dopo un giorno (S-PLA-02); quelli in «Da cancellare» hanno un avviso loro */
    private function tellWaiting(CarbonImmutable $now): array
    {
        $albums = LibraryAlbum::stillNew($now)->whereNotNull('waiting_since')->doesntHave('deletion')->oldest('waiting_since')->get();
        $first = $albums->first();

        if ($first?->waiting_since === null) {
            return [];
        }

        $others = $albums->where('waiting_since', '<=', $now->subDay())->skip(1)->count();

        return [trans_choice('notices.plex_incomplete', $others, ['artist' => $first->artist, 'title' => $first->title]) => $first->waiting_since->addDay()];
    }

    private function explain(PlexProblem $problem): string
    {
        return match ($problem) {
            PlexProblem::NoAnswer => __('notices.plex_silent'),
            PlexProblem::KeyRefused => __('notices.plex_key_refused'),
        };
    }
}
