@props(['look', 'name'])

@php
    // Elephant in the Room's letters are squeezed together one by one, so each gets its own element.
    // Screen readers get the plain name.
    $words = $look === 'elephant' ? array_map('mb_str_split', explode(' ', $name)) : null;
@endphp

@if ($words)
    <span class="sr-only">{{ $name }}</span>
    <span class="elephant-name" aria-hidden="true">
        @foreach ($words as $letters)
            <span>@foreach ($letters as $letter)<b data-letter="{{ $letter }}"></b>@endforeach</span>
        @endforeach
    </span>
@else
    {{ $name }}
@endif
