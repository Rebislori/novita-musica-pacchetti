<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Override;

/**
 * Il proprietario, l'unico utente (D-0006): una riga sola, con la password cifrata.
 */
final class Owner extends Authenticatable
{
    private const int ONLY_ID = 1;

    public $incrementing = false;

    protected $fillable = ['id', 'password'];

    protected $hidden = ['password', 'remember_token'];

    public static function current(): ?self
    {
        return self::query()->find(self::ONLY_ID);
    }

    /** Chi era entrato con quella di prima esce da solo: authenticateSessions, in bootstrap/app.php (R-ACC-04). */
    public static function setPassword(string $password): void
    {
        self::query()->updateOrCreate(['id' => self::ONLY_ID], ['password' => $password]);
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
