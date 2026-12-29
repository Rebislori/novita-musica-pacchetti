<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ __('home.name_first') }} {{ __('home.name_second') }}</title>
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @yield('head')
</head>
<body>
    <div class="pagina">
        <header>
            <p class="marchio"><span>{{ __('home.name_first') }}</span> <span>{{ __('home.name_second') }}</span></p>
        </header>
        <main>
            @yield('content')
        </main>
    </div>
</body>
</html>
