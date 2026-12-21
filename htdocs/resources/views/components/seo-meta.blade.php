@props(['seo'])

{{-- The SEO metadata of the page: the description, the canonical
     url, the robots directive, the Open Graph / Twitter card and
     the structured data.

     The payload comes from `App\Support\Seo` (built by the page
     component) and is rendered HERE, on the server: a crawler does
     not run JavaScript, so metadata that only appears in the
     browser is metadata nobody reads.

     The structured data is written with `{!! !!}` because it is a
     JSON document, not HTML -- but it goes through `json_encode()`
     with `JSON_HEX_TAG`, so a `<` in a title can never close the
     script tag. --}}
@if (filled($seo ?? null))
    <meta name="description" content="{{ $seo['description'] }}">
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    <meta name="robots" content="{{ $seo['robots'] }}">

    <meta property="og:site_name" content="{{ config('app.name', 'Paxianism') }}">
    <meta property="og:type" content="{{ $seo['type'] }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">

    <meta name="twitter:card" content="{{ filled($seo['image'] ?? null) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seo['title'] }}">
    <meta name="twitter:description" content="{{ $seo['description'] }}">

    @if (filled($seo['image'] ?? null))
        <meta property="og:image" content="{{ $seo['image'] }}">
        <meta name="twitter:image" content="{{ $seo['image'] }}">
    @endif

    @if (filled($seo['jsonld'] ?? null))
        <script type="application/ld+json">{!! json_encode($seo['jsonld'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @endif

    {{-- The scholarly meta tags of a RESEARCH ARTICLE: the
         `citation_*` family that Google Scholar and the Highwire
         Press indexes read, and the `dc.*` (Dublin Core) family
         the harvestERS read. They are rendered here -- on the
         SERVER -- because a crawler does not run JavaScript, so
         metadata that only appears in the browser is metadata
         nobody reads.

         The pairs come from `App\Support\Seo::forResearchArticle()`
         as `['name' => ..., 'content' => ...]`. A tag with an
         empty value is left out there: an empty tag carries no
         information. --}}
    @foreach (($seo['citations'] ?? []) as $citation)
        <meta name="{{ $citation['name'] }}" content="{{ $citation['content'] }}">
    @endforeach
@endif
