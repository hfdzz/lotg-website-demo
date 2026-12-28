@php
    $category = \App\Support\LotgCategory::tryFrom(request()->segment(1, '')) ?? \App\Support\LotgCategory::Football;
    $language = \App\Support\LotgLanguage::normalize(request()->string('lang')->toString());
    $title = __('site.not_found.title', [], $language);
    $home = $category->route('laws.index', request()->has('lang') ? ['lang' => $language] : []);
@endphp
<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 | {{ $title }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; text-align: center; color: #16181d; font-family: system-ui, sans-serif; }
        h1 { margin: 0 1rem 1.5rem; font-size: 2rem; }
        a { display: inline-block; padding: .75rem 1.25rem; border-radius: .5rem; background: #0057a8; color: white; font-weight: 600; text-decoration: none; }
        a:hover, a:focus-visible { background: #003f7b; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $title }}</h1>
        <a href="{{ $home }}">{{ __('site.not_found.home', [], $language) }}</a>
    </main>
</body>
</html>
