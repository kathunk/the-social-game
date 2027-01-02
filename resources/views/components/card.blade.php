@props(['attributes' => ''])

<flux:card data-card class="!border-medium-orange" {{ $attributes }}>
    {{ $slot }}
</flux:card>
