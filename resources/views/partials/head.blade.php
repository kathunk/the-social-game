<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ $title ?? config('app.name') }}</title>

<x-meta-tags
    :title="$title ?? config('app.name')"
    description="Play The Social Game."
    :url="($invited_to = App\Support\GameTheme::invitedTo()) ? route('register', ['play' => $invited_to]) : request()->url()"
/>

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=fredoka:400,500,600" rel="stylesheet" />
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fredoka+One&display=swap" rel="stylesheet">
<link href="https://fonts.bunny.net/css?family=grenze:700&display=swap" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])

<script>
    // Force light mode everywhere
    localStorage.setItem('flux.appearance', 'light');
</script>

@fluxAppearance
