@props(['space', 'label', 'players', 'can_see_stash' => false])

{{--
    Bird's eye view of one space, on a 1000x1000 canvas with north at the top.
    Art is from Kenney's Medieval RTS pack (CC0), in public/images/farm/medieval-rts.

    The player always stands in the middle, and is drawn larger in the nearby view, so nothing
    else goes between 420 and 580 across and 420 and 710 down.

    River runs in a band along the edges. Everything else has a fixed spot inside it:
    watchtower, silo and mill along the top, a crossroads through the middle with players
    standing around it, and the trap, stash and field along the bottom.
--}}
@php
    $art = fn ($name) => asset("images/farm/medieval-rts/{$name}.png");

    $type = $space['type'];

    $ground = match ($type) {
        'desert' => 'sand',
        'mountain' => 'stone',
        'town' => 'sand',
        'volcano', 'fertile_ashland', 'ash_heap' => 'dirt',
        default => 'grass',
    };

    $tint = match ($type) {
        'swamp' => ['#1f2a12', 0.66],
        'fertile_ashland' => ['#2b1a12', 0.45],
        'ash_heap' => ['#222222', 0.6],
        'volcano' => ['#3b1410', 0.4],
        default => null,
    };

    // [image, x, y, width, height]
    $scenery = match ($type) {
        'grass' => [
            ['tree', 130, 250, 60, 145], ['tree', 880, 130, 50, 120], ['sprout', 560, 170, 60, 69],
            ['tree', 470, 720, 60, 145], ['sprout', 840, 700, 60, 69],
        ],
        'desert' => [
            ['red-rocks', 130, 250, 140, 130], ['red-rock-small', 560, 160, 60, 53], ['red-rock', 440, 750, 130, 110],
            ['red-rock-small', 800, 700, 70, 62],
        ],
        'mountain' => [
            ['rocks', 120, 220, 190, 175], ['rock', 530, 130, 120, 101], ['rocks', 420, 720, 160, 147],
            ['rock', 770, 300, 150, 126], ['rock-small', 130, 640, 70, 62], ['pine', 860, 120, 60, 110],
        ],
        'swamp' => [
            ['log', 690, 760, 170, 71], ['stump', 130, 170, 60, 64], ['sprout', 300, 690, 80, 92],
            ['stump', 800, 190, 60, 64], ['sprout', 610, 130, 80, 92], ['tree', 370, 90, 60, 145],
        ],
        'fertile_ashland' => [
            ['berry-bush', 140, 260, 90, 104], ['red-rock-small', 560, 160, 70, 62], ['berry-bush', 470, 750, 90, 104],
            ['berry-bush', 790, 690, 80, 92],
        ],
        'ash_heap' => [
            ['rock-small', 140, 270, 90, 80], ['red-rock-small', 560, 160, 70, 62], ['stump', 470, 750, 60, 64],
        ],
        'volcano' => [
            ['red-rocks', 130, 200, 170, 157], ['red-rocks', 690, 680, 170, 157], ['red-rock', 150, 680, 160, 135],
            ['red-rock', 420, 750, 160, 135], ['fire', 650, 130, 70, 101], ['fire', 740, 200, 60, 87],
        ],
        'tunnel' => [
            ['rocks', 580, 700, 170, 157], ['rocks', 760, 690, 170, 157], ['rock', 635, 605, 150, 126],
            ['rock', 740, 602, 150, 126], ['tree', 130, 250, 60, 145], ['pine', 880, 130, 50, 92],
        ],
        // one landmark each
        'town' => match ($space['npc'] ?? null) {
            'professor' => [['school', 595, 130, 310, 286]],
            'crier' => [['inn-gold', 610, 90, 290, 311]],
            'broker' => [['market-stall-red', 640, 80, 255, 319]],
            default => [['church', 660, 60, 215, 352]],
        },
        default => [],
    };

    // a road clears whatever was in its way
    if ($space['road_exists']) {
        $scenery = array_filter($scenery, fn ($item) => ($item[2] > 600 || $item[2] + $item[4] < 400) && ($item[1] > 570 || $item[1] + $item[3] < 430));
    }

    // the band along each edge, and the planks that cross it
    $river_band = [
        'north' => ['x' => 0, 'y' => 0, 'width' => 1000, 'height' => 90],
        'south' => ['x' => 0, 'y' => 910, 'width' => 1000, 'height' => 90],
        'west' => ['x' => 0, 'y' => 0, 'width' => 90, 'height' => 1000],
        'east' => ['x' => 910, 'y' => 0, 'width' => 90, 'height' => 1000],
    ];
    $bridge_rotation = ['north' => 0, 'east' => 90, 'south' => 180, 'west' => 270];

    $field_level = $space['field_status']['level'] ?? 0;
    $field_stage = $space['field_status']['stage'] ?? null;
    $field_size = 160 + 30 * $field_level;
    $field_is_ripe = $field_stage === 'mature';

    // the viewer stands in the middle, and everyone else lines up in rows around the road
    $others = collect($players)->reject(fn ($p) => $p['is_viewer'])->values();
    $shown_others = $others->take(10);

    // these people stand just to the right of the viewer
    $npc = match ($space['npc'] ?? null) {
        'crier' => ['leader-gray', 'The town crier'],
        'priest' => ['priest', 'The priest'],
        'swamp_person' => ['swamp-person', 'A swamp person'],
        'tax_collector' => ['tax-collector', 'An evil tax collector'],
        default => null,
    };
    $spots = $npc ? [105, 190, 275, 770, 845] : [105, 190, 275, 650, 735, 820];

    $description = collect([
        'Bird\'s eye view of a '.str_replace('_', ' ', $type).' space',
        ...collect($space['river_sides'])->map(fn ($side) => 'river to the '.$side.(in_array($side, $space['bridge_sides']) ? ' with a bridge' : '')),
    ])->implode(', ');
@endphp

<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 1000 1000"
    role="img"
    aria-label="{{ $description }}"
    data-farm-space="{{ $type }}"
    class="block h-auto w-full"
>
    <defs>
        <pattern id="farm-ground-{{ $label }}" width="250" height="250" patternUnits="userSpaceOnUse">
            <image href="{{ $art('tile-'.$ground) }}" width="251" height="251" />
        </pattern>
        <pattern id="farm-water-{{ $label }}" width="180" height="180" patternUnits="userSpaceOnUse">
            <image href="{{ $art('tile-water') }}" width="181" height="181" />
            <rect width="181" height="181" fill="#2563eb" opacity="0.45" />
        </pattern>
        @if ($type === 'town')
            <pattern id="farm-paving-{{ $label }}" width="200" height="200" patternUnits="userSpaceOnUse">
                <rect width="200" height="200" fill="#dfc39a" />
                <path d="M0 50H200M0 150H200M50 50V150M150 150V200M150 0V50" stroke="#c9a878" stroke-width="8" />
            </pattern>
        @endif
        <pattern id="farm-wall-{{ $label }}" width="60" height="60" patternUnits="userSpaceOnUse">
            <rect width="60" height="60" fill="#9aa5a8" />
            <path d="M0 0H60M0 30H60M15 0V30M45 30V60" stroke="#667074" stroke-width="6" />
        </pattern>
    </defs>

    <rect width="1000" height="1000" fill="url(#farm-ground-{{ $label }})" />
    @if ($tint)
        <rect width="1000" height="1000" fill="{{ $tint[0] }}" opacity="{{ $tint[1] }}" />
    @endif

    @if ($type === 'swamp')
        @foreach ([[210, 230, 185, 130], [750, 240, 220, 140], [230, 780, 210, 140], [745, 790, 225, 135], [480, 110, 90, 50], [500, 860, 80, 50]] as [$cx, $cy, $rx, $ry])
            <ellipse cx="{{ $cx }}" cy="{{ $cy }}" rx="{{ $rx }}" ry="{{ $ry }}" fill="#1f4a50" stroke="#14200f" stroke-width="14" />
            <path d="M{{ $cx - $rx * 0.55 }} {{ $cy - $ry * 0.25 }}q{{ $rx * 0.2 }} -18 {{ $rx * 0.4 }} 0M{{ $cx + $rx * 0.1 }} {{ $cy + $ry * 0.35 }}q{{ $rx * 0.2 }} -18 {{ $rx * 0.4 }} 0" fill="none" stroke="#4d8288" stroke-width="9" stroke-linecap="round" />
        @endforeach
    @elseif ($type === 'volcano')
        <circle cx="715" cy="270" r="175" fill="#5b2c1d" stroke="#3b1a10" stroke-width="16" />
        <circle cx="715" cy="270" r="125" fill="#d9481c" stroke="#8f2b12" stroke-width="14" />
        <circle cx="715" cy="270" r="70" fill="#fbbf24" />
    @elseif ($type === 'town')
        <rect width="1000" height="1000" fill="url(#farm-paving-{{ $label }})" />
        @foreach ($space['town_edges'] as $side)
            <rect width="1000" height="36" fill="#8f5a3c" transform="rotate({{ ['north' => 0, 'east' => 90, 'south' => 180, 'west' => 270][$side] }} 500 500)" />
        @endforeach
    @elseif ($type === 'tunnel')
        <ellipse cx="735" cy="720" rx="130" ry="95" fill="#0b0b0b" />
    @endif

    @if ($space['road_exists'])
        <g data-farm="road">
            {{-- a crossroads, because a road helps in every direction --}}
            @foreach (['north-south' => 90, 'east-west' => 0] as $direction => $rotation)
                <g data-farm="road-{{ $direction }}" transform="rotate({{ $rotation }} 500 500)">
                    @foreach (range(0, 3) as $i)
                        <image href="{{ $art('road') }}" x="{{ $i * 250 }}" y="375" width="251" height="250" />
                    @endforeach
                </g>
            @endforeach
        </g>
    @endif

    @foreach (array_values($scenery) as $i => [$image, $x, $y, $width, $height])
        <image @class(['farm-detail' => $i > 1 && in_array($type, ['grass', 'desert', 'swamp', 'mountain'])]) href="{{ $art($image) }}" x="{{ $x }}" y="{{ $y }}" width="{{ $width }}" height="{{ $height }}" />
    @endforeach

    @if ($space['walls_exist'])
        {{-- a gap in the middle of each side lets roads and bridges through --}}
        <path
            data-farm="walls"
            d="M115 400V115H400 M600 115H885V400 M885 600V885H600 M400 885H115V600"
            fill="none" stroke="url(#farm-wall-{{ $label }})" stroke-width="40" stroke-linecap="square"
        />
    @endif

    {{-- River: banks first, so that water joins up cleanly at corners --}}
    @foreach ($space['river_sides'] as $side)
        <rect
            x="{{ $river_band[$side]['x'] }}" y="{{ $river_band[$side]['y'] }}"
            width="{{ $river_band[$side]['width'] }}" height="{{ $river_band[$side]['height'] }}"
            fill="none" stroke="#e8d5a8" stroke-width="28"
        />
    @endforeach
    @foreach ($space['river_sides'] as $side)
        <rect
            data-farm="river-{{ $side }}"
            x="{{ $river_band[$side]['x'] }}" y="{{ $river_band[$side]['y'] }}"
            width="{{ $river_band[$side]['width'] }}" height="{{ $river_band[$side]['height'] }}"
            fill="url(#farm-water-{{ $label }})"
        />
    @endforeach
    @foreach ($space['bridge_sides'] as $side)
        <g data-farm="bridge-{{ $side }}" transform="rotate({{ $bridge_rotation[$side] }} 500 500)">
            <rect x="425" y="-10" width="150" height="130" fill="#b97a3f" stroke="#7a4b24" stroke-width="8" />
            <path d="M425 20H575M425 50H575M425 80H575" stroke="#7a4b24" stroke-width="6" />
            <path d="M425 -10V120M575 -10V120" stroke="#5f3818" stroke-width="18" />
        </g>
    @endforeach

    @if ($space['watchtower_exists'])
        <image data-farm="watchtower" href="{{ $art('watchtower') }}" x="92" y="160" width="115" height="220" />
    @endif

    @if (($space['silo_status']['level'] ?? 0) > 0)
        <g data-farm="silo">
            <image href="{{ $art('silo') }}" x="203" y="195" width="160" height="185" />
            <text x="283" y="420" font-size="38" font-weight="bold" text-anchor="middle" fill="#fff" stroke="#000" stroke-width="7" paint-order="stroke">Lv {{ $space['silo_status']['level'] }}</text>
        </g>
    @endif

    @if ($space['mill_exists'])
        <g data-farm="mill">
            <image href="{{ $art('mill') }}" x="690" y="150" width="160" height="291" />
            <image class="farm-blades" href="{{ $art('mill-blades') }}" x="660" y="140" width="220" height="220" />
        </g>
    @endif

    @if ($field_level > 0)
        <g data-farm="field-{{ $field_stage }}">
            <image
                href="{{ $art($field_is_ripe ? 'field-ripe' : 'field-plowed') }}"
                x="{{ 885 - $field_size }}" y="{{ 885 - $field_size }}" width="{{ $field_size }}" height="{{ $field_size }}"
                preserveAspectRatio="none"
            />
            @if ($field_stage === 'sprouts')
                @foreach ([0.15, 0.42, 0.69] as $row)
                    @foreach ([0.15, 0.42, 0.69] as $column)
                        <image href="{{ $art('sprout') }}" x="{{ 885 - $field_size * (1 - $column) }}" y="{{ 885 - $field_size * (1 - $row) }}" width="45" height="52" />
                    @endforeach
                @endforeach
            @elseif ($field_stage === 'rotted')
                <rect x="{{ 885 - $field_size }}" y="{{ 885 - $field_size }}" width="{{ $field_size }}" height="{{ $field_size }}" fill="#1f2410" opacity="0.6" />
            @endif
            <text x="{{ 885 - $field_size / 2 }}" y="{{ 930 - $field_size }}" font-size="38" font-weight="bold" text-anchor="middle" fill="#fff" stroke="#000" stroke-width="7" paint-order="stroke">Lv {{ $field_level }}</text>
        </g>
    @endif

    @if (($space['trap_status']['level'] ?? 0) > 0)
        <g data-farm="trap">
            <ellipse cx="215" cy="800" rx="80" ry="58" fill="#c9a26b" stroke="#8a6a3c" stroke-width="5" />
            <image href="{{ asset('images/farm/icons/trap.svg') }}" x="155" y="735" width="120" height="120" />
        </g>
    @endif

    @if ($can_see_stash)
        <image data-farm="stash" href="{{ asset('images/farm/icons/stash.svg') }}" x="320" y="725" width="118" height="130" />
    @endif

    @foreach ($shown_others as $i => $other)
        <image
            class="farm-other"
            data-farm="{{ $other['image'] }}"
            href="{{ $art($other['image']) }}"
            x="{{ $spots[$i % count($spots)] }}" y="{{ 460 + 110 * intdiv($i, count($spots)) }}" width="72" height="100"
        ><title>{{ $other['name'] }}</title></image>
    @endforeach
    @if ($others->count() > $shown_others->count())
        <text x="870" y="640" font-size="40" font-weight="bold" fill="#fff" stroke="#000" stroke-width="7" paint-order="stroke">+{{ $others->count() - $shown_others->count() }}</text>
    @endif

    @if ($npc)
        <g data-farm="{{ $space['npc'] }}">
            <image href="{{ $art($npc[0]) }}" class="farm-other" x="660" y="450" width="90" height="125"><title>{{ $npc[1] }}</title></image>
        </g>
    @endif

    @foreach (collect($players)->where('is_viewer', true) as $viewer)
        <g class="farm-viewer">
            <g class="farm-viewer-figure">
                <ellipse cx="500" cy="606" rx="50" ry="17" fill="#facc15" stroke="#a16207" stroke-width="5" opacity="0.9" />
                <image data-farm="viewer" href="{{ $art($viewer['image']) }}" x="460" y="498" width="80" height="111"><title>You</title></image>
            </g>
            <text class="farm-viewer-name" x="500" y="662" font-size="36" font-weight="bold" text-anchor="middle" fill="#fff" stroke="#000" stroke-width="8" paint-order="stroke">You</text>
        </g>
    @endforeach
</svg>
