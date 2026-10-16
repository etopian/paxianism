<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

{{-- The Flux appearance script must run BEFORE the body
     paints so the `dark` class on <html> matches the
     saved choice from localStorage. Otherwise users with
     a light-mode preference see a brief flash of the
     dark variant on every page load. The script is
     inline + synchronous (no defer), so the class is
     set before the first style calculation. --}}
@fluxAppearance

@vite(['resources/css/app.css', 'resources/js/app.js'])
