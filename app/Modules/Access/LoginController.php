<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * La pagina per entrare: una password e basta (D-0006). Quante volte si può
 * provare al minuto sta in routes/web.php.
 */
final class LoginController
{
    public function show(): View
    {
        return view('login', ['passwordMissing' => Owner::current() === null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = Owner::current();
        $password = $request->input('password');

        if ($owner === null || ! is_string($password) || ! Hash::check($password, $owner->password)) {
            return to_route('login')->withErrors(['password' => __('access.wrong')]);
        }

        Auth::login($owner, remember: true);

        return redirect()->intended(route('home'));
    }
}
