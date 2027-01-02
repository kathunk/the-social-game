@props(['title', 'description', 'url' => null])

@php
    $url = $url ?: request()->url();
    $ogImageUrl = App\Support\GameTheme::previewImage();

    // Ensure we have absolute URLs for OG tags
    if (!str_starts_with($url, 'http')) {
        $url = url($url);
    }

    if (!str_starts_with($ogImageUrl, 'http')) {
        $ogImageUrl = url($ogImageUrl);
    }
@endphp

<title>{{ $title }}</title>

{{-- Twitter. First, because Slack reads whichever set comes first, and only this one asks for a large image --}}
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:url" content="{{ $url }}" />
<meta name="twitter:title" content="{{ $title }}" />
<meta name="twitter:description" content="{{ $description }}" />
<meta name="twitter:image" content="{{ $ogImageUrl }}" />

{{-- Open Graph / Facebook --}}
<meta property="og:type" content="website" />
<meta property="og:url" content="{{ $url }}" />
<meta property="og:title" content="{{ $title }}" />
<meta property="og:description" content="{{ $description }}" />
<meta property="og:image" content="{{ $ogImageUrl }}" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:site_name" content="{{ config('app.name') }}" />

{{-- Additional meta tags --}}
<meta name="description" content="{{ $description }}" />
<meta name="author" content="{{ config('app.name') }}" />

{{-- Canonical URL --}}
<link rel="canonical" href="{{ $url }}" />

{{-- Debug info (remove in production) --}}
<!-- Debug: OG Image URL = {{ $ogImageUrl }} -->
<!-- Debug: Page URL = {{ $url }} -->
