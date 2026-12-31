<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\AlbumStatus;
use App\Support\Notices;
use App\Support\NoticeTopic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/** I dischi che mancano a un artista: tre alla volta, dopo gli album scelti dalla lista (S-PLA-19, D-0017). */
final readonly class Discography
{
    private const int AT_ONCE = 3;

    public function __construct(private Lidarr $lidarr, private Follower $follower) {}

    /**
     * Da qui in poi si chiedono. Dirlo due volte non cambia niente; uno già scelto dalla lista si toglie quando tocca a lui.
     *
     * @param  list<LidarrAlbum>  $missing  nell'ordine in cui chiederli
     */
    public static function want(array $missing): void
    {
        $deleted = DeletedAlbum::query()->whereIn('catalog_code', array_column($missing, 'code'))->pluck('catalog_code');

        foreach ($missing as $album) {
            // Uno che il proprietario ha fatto cancellare non torna (S-PLA-29).
            if ($deleted->contains($album->code)) {
                continue;
            }

            DiscographyAlbum::query()->firstOrCreate(['catalog_code' => $album->code], ['lidarr_id' => $album->id, 'title' => $album->title]);
        }
    }

    /** Lo si scarica solo per completare un artista: il proprietario non l'ha scelto dalla lista (S-PLA-20). */
    public static function isOnlyHere(string $code): bool
    {
        return DiscographyAlbum::query()->where('catalog_code', $code)->exists()
            && ! FollowedAlbum::query()->where('catalog_code', $code)->has('deliveries')->exists();
    }

    public function ask(CarbonImmutable $now): void
    {
        $underway = DiscographyAlbum::underway()->get();
        $stalled = $underway->firstWhere('is_stalled', true);
        Notices::tell(NoticeTopic::Discography, $stalled === null ? [] : [__('notices.discography_stalled', ['title' => $stalled->title]) => $now]);
        // Uno «In attesa» non occupa un posto, ma può tornarci: allora sono di più.
        $free = $stalled === null ? max(0, self::AT_ONCE - $underway->count()) : 0;
        $next = DiscographyAlbum::waiting($now)->limit($free)->get();

        foreach ($next as $album) {
            $this->askFor($album, $now);
        }
    }

    /** Un errore su un disco non ferma gli altri; Lidarr spento sì, e si riprende da lì. */
    private function askFor(DiscographyAlbum $album, CarbonImmutable $now): void
    {
        $followed = FollowedAlbum::withCode($album->catalog_code);

        if ($followed !== null && $followed->deliveries->isNotEmpty()) {
            // Intanto il proprietario l'ha scelto dalla lista: è suo.
            $album->delete();

            return;
        }

        try {
            // Prima la coda, poi l'album: se finisce nel mezzo, l'album è già intero.
            $queue = $this->lidarr->queue();
            $there = $this->lidarr->find($album->lidarr_id, $album->catalog_code);
            $seen = $there === null ? null : $this->lidarr->makeWanted($there->id);
        } catch (AlbumRefused $refusal) {
            Log::warning(__('downloads.log_refused', ['title' => $album->title, 'reason' => $refusal->getMessage()]));
            $album->postpone($now);

            return;
        }

        if ($seen === null) {
            $album->record(AlbumStatus::NotFound);

            return;
        }

        $followed ??= FollowedAlbum::of($seen, $album->created_at ?? $now, $now);
        $album->followedAlbum()->associate($followed)->save();
        $this->follower->follow($followed->load(FollowedAlbum::AWAITED_BY), $seen, $queue[$seen->id] ?? null, null, $now);
    }
}
