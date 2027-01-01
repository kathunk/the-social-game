{{--
    Everything that makes the farm look like a farm, loaded once per page by the farm's own components.
    The art is from Kenney's Medieval RTS pack (CC0), in public/images/farm/medieval-rts.
--}}
@php
    $art = fn ($name) => "url('".asset("images/farm/medieval-rts/{$name}.png")."')";
@endphp

@assets
<style>
.farm {
    --wood: #7a4b24; --wood-dark: #59351a; --wood-light: #b97a3f;
    --straw: #f8ecd0; --straw-dark: #e6d2a4; --ink: #3f2a17; --ink-soft: #745a40;
    --leaf: #1d7d44; --leaf-dark: #125a2f; --sun: #ffc933; --brick: #b4432a; --brick-dark: #7f2c1a;
    color: var(--ink);
}
.farm img { max-width: none; }
@media (width < 40rem) { [data-farm-wide], [data-farm-wide] ~ .farm { margin-inline: -1rem; } }
.farm-title { font-family: var(--font-fredoka-one); font-size: 1.125rem; line-height: 1.3; }
.farm-note { font-size: .8125rem; line-height: 1.4; color: var(--ink-soft); }

/* Buttons look like painted planks, and sink when pressed */
.farm-button {
    display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 2.75rem; padding: .375rem 1rem;
    border-radius: .625rem; font-weight: 700; font-size: .9375rem; line-height: 1.2; cursor: pointer; touch-action: manipulation;
    color: #fff; background: var(--leaf); box-shadow: 0 3px 0 var(--leaf-dark);
}
.farm-button:active, .farm-tile:active { transform: translateY(3px); box-shadow: none; }
.farm-button:disabled, .farm-tile:disabled { opacity: .55; cursor: default; }
.farm-button.is-small:not(.min-h-11) { min-height: 2.25rem; }
.farm-button.is-plain { color: var(--ink); background: var(--straw); box-shadow: 0 3px 0 var(--straw-dark); }
.farm-button.is-danger { background: var(--brick); box-shadow: 0 3px 0 var(--brick-dark); }
.farm-button.is-small { padding: .25rem .75rem; font-size: .8125rem; }
.farm-cost { font-size: .75rem; font-weight: 600; white-space: nowrap; padding: .0625rem .4375rem; border-radius: 99px; background: rgb(0 0 0 / .22); }

/* What the player is carrying */
.farm-hud { background: repeating-linear-gradient(0deg, transparent 0 22px, rgb(0 0 0 / .14) 22px 24px), var(--wood); color: #fff6e0; border-radius: .75rem .75rem 0 0; }
.farm-hud strong { font-size: 1.125rem; line-height: 1.2; font-variant-numeric: tabular-nums; }
.farm-hud small { display: block; font-size: .6875rem; line-height: 1.3; color: #f1d9ab; font-variant-numeric: tabular-nums; }
.farm-pips { display: flex; gap: 2px; height: .5rem; }
.farm-pips i { flex: 1; border-radius: 2px; background: rgb(0 0 0 / .32); }
.farm-pips i.is-full { background: var(--sun); }
.farm-pips.is-xp { gap: 3px; } .farm-pips.is-xp i.is-full { background: #ff9f43; } .farm-pips.is-xp i.is-new { animation: farm-new 1.2s ease-out; }
@keyframes farm-new { 0%, 40% { background: #fff; transform: scaleY(1.9); } }
.farm-gain { position: absolute; right: .25rem; top: 0; font-weight: 700; color: var(--sun); pointer-events: none; animation: farm-gain 1.4s ease-out forwards; }
@keyframes farm-gain { from { transform: translateY(4px); opacity: 0; } 20% { opacity: 1; } to { transform: translateY(-22px); opacity: 0; } }

/* The map */
.farm-map { --cell: calc((100cqw - 2.125rem) / 10); padding: 0 .375rem 3.5rem; }
.farm-grid { display: grid; grid-template-columns: 1.375rem repeat(10, var(--cell)); width: max-content; }
.farm-axis { position: sticky; z-index: 7; display: flex; align-items: center; justify-content: center; font-size: .6875rem; font-weight: 700; color: #fff6e0; background: var(--wood); }
.farm-axis.is-column { top: 0; height: 1.25rem; } .farm-axis.is-row { left: 0; } .farm-axis.is-corner { top: 0; left: 0; z-index: 8; }
.farm-cell { position: relative; width: var(--cell); height: var(--cell); cursor: pointer; touch-action: manipulation; background-color: #b7ccd5; background-position: center; background-repeat: no-repeat; }
/* clouds hang over land that the player hasn't discovered */
.farm-cell.is-unknown { background-image: radial-gradient(ellipse at 30% 38%, #dfeaee 0 24%, transparent 25%), radial-gradient(ellipse at 52% 30%, #dfeaee 0 20%, transparent 21%), radial-gradient(ellipse at 66% 70%, #cfdee4 0 22%, transparent 23%); box-shadow: inset 0 0 0 .5px #a3bac4; }
.farm-cell:not(.is-unknown) { box-shadow: inset 0 0 0 .5px rgb(0 0 0 / .22); }
.farm-cell > img { position: absolute; pointer-events: none; user-select: none; }
/* land the player remembers, but can't see right now */
.farm-cell.is-memory::after { content: ''; position: absolute; inset: 0; background: rgb(240 226 192 / .36); pointer-events: none; }
.farm-cell.is-reachable::before { content: ''; position: absolute; inset: 3px; z-index: 4; border: 2px dashed #fff; border-radius: 5px; filter: drop-shadow(0 0 1px rgb(0 0 0 / .8)); pointer-events: none; }
.farm-chosen-cell { z-index: 6; margin: -1px; border: 4px solid var(--sun); border-radius: 5px; filter: drop-shadow(0 0 2px rgb(0 0 0 / .9)); pointer-events: none; }
.farm-cell:focus-visible { outline: 3px solid #016fbc; outline-offset: -3px; }

.farm-grass { background-image: {!! $art('tile-grass') !!}; background-size: 100% 100%; }
.farm-grass.is-a { background-image: {!! $art('tree') !!}, {!! $art('sprout') !!}, {!! $art('tile-grass') !!}; background-size: 15% auto, 15% auto, 100% 100%; background-position: 10% 12%, 88% 90%, 0 0; }
.farm-grass.is-b { background-image: {!! $art('pine') !!}, {!! $art('tree') !!}, {!! $art('tile-grass') !!}; background-size: 17% auto, 15% auto, 100% 100%; background-position: 92% 12%, 8% 85%, 0 0; }
.farm-desert { background-image: {!! $art('red-rock-small') !!}, {!! $art('tile-sand') !!}; background-size: 20% auto, 100% 100%; background-position: 88% 86%, 0 0; }
.farm-desert.is-a { background-image: {!! $art('red-rocks') !!}, {!! $art('tile-sand') !!}; background-size: 36% auto, 100% 100%; background-position: 8% 12%, 0 0; }
.farm-desert.is-b { background-image: {!! $art('tile-sand') !!}; background-size: 100% 100%; }
.farm-mountain { background-image: {!! $art('rocks') !!}, {!! $art('rock') !!}, {!! $art('tile-stone') !!}; background-size: 64% auto, 38% auto, 100% 100%; background-position: 20% 22%, 96% 92%, 0 0; }
.farm-mountain.is-a { background-image: {!! $art('rocks') !!}, {!! $art('pine') !!}, {!! $art('tile-stone') !!}; background-size: 70% auto, 20% auto, 100% 100%; background-position: 85% 50%, 6% 90%, 0 0; }
.farm-swamp { background-image: {!! $art('stump') !!}, {!! $art('log') !!}, radial-gradient(ellipse at 42% 55%, #3f6b58 0 30%, #55793f 31% 38%, transparent 39%), linear-gradient(rgb(88 98 32 / .62), rgb(88 98 32 / .62)), {!! $art('tile-grass') !!}; background-size: 15% auto, 42% auto, 100% 100%, 100% 100%, 100% 100%; background-position: 88% 18%, 80% 92%, 0 0, 0 0, 0 0; }
.farm-fertile_ashland { background-image: {!! $art('berry-bush') !!}, {!! $art('berry-bush') !!}, linear-gradient(rgb(43 26 18 / .5), rgb(43 26 18 / .5)), {!! $art('tile-dirt') !!}; background-size: 28% auto, 24% auto, 100% 100%, 100% 100%; background-position: 10% 14%, 90% 88%, 0 0, 0 0; }
.farm-ash_heap { background-image: {!! $art('rock-small') !!}, {!! $art('stump') !!}, linear-gradient(rgb(38 36 36 / .72), rgb(38 36 36 / .72)), {!! $art('tile-dirt') !!}; background-size: 26% auto, 14% auto, 100% 100%, 100% 100%; background-position: 20% 25%, 80% 80%, 0 0, 0 0; }
.farm-volcano { background-image: {!! $art('fire') !!}, {!! $art('red-rocks') !!}, {!! $art('red-rock') !!}, linear-gradient(rgb(59 20 16 / .6), rgb(59 20 16 / .6)), {!! $art('tile-dirt') !!}; background-size: 30% auto, 66% auto, 40% auto, 100% 100%, 100% 100%; background-position: 50% 4%, 30% 72%, 96% 92%, 0 0, 0 0; }
.farm-tunnel { background-image: radial-gradient(ellipse at 50% 58%, #0c0a09 0 26%, #3c3a38 27% 34%, transparent 35%), {!! $art('rocks') !!}, {!! $art('rocks') !!}, {!! $art('tile-stone') !!}; background-size: 100% 100%, 46% auto, 46% auto, 100% 100%; background-position: 0 0, 0 0, 100% 0, 0 0; }
.farm-town { background-image: {!! $art('house') !!}, {!! $art('chimney-house') !!}, {!! $art('tile-stone') !!}; background-size: 36% auto, 40% auto, 100% 100%; background-position: 8% 10%, 92% 12%, 0 0; }
.farm-town.is-professor { background-image: {!! $art('academy') !!}, {!! $art('tile-stone') !!}; background-size: 36% auto, 100% 100%; background-position: 50% 12%, 0 0; }
.farm-town.is-broker { background-image: {!! $art('inn') !!}, {!! $art('market-stall') !!}, {!! $art('tile-stone') !!}; background-size: 48% auto, 28% auto, 100% 100%; background-position: 10% 10%, 92% 30%, 0 0; }
.farm-town.is-gossip { background-image: {!! $art('house') !!}, {!! $art('market-stall') !!}, {!! $art('tile-stone') !!}; background-size: 42% auto, 32% auto, 100% 100%; background-position: 10% 10%, 90% 20%, 0 0; }

/* Rivers run along the borders between spaces, over sandy banks */
.farm-river { --half: max(2px, calc(var(--cell) * .055)); position: absolute; z-index: 2; background: #3f9be0; pointer-events: none; }
.farm-river.is-north { top: calc(var(--half) * -1); left: calc(var(--half) * -1); right: calc(var(--half) * -1); height: calc(var(--half) * 2); }
.farm-river.is-west { left: calc(var(--half) * -1); top: calc(var(--half) * -1); bottom: calc(var(--half) * -1); width: calc(var(--half) * 2); }
.farm-bank { z-index: 1; background: #e8d5a8; } .farm-bank.is-north, .farm-bank.is-west { --half: max(3px, calc(var(--cell) * .085)); }
.farm-bridge { position: absolute; z-index: 3; background: repeating-linear-gradient(90deg, #b97a3f 0 4px, #7a4b24 4px 5px); border: 1px solid #59351a; border-radius: 2px; pointer-events: none; }
.farm-bridge.is-north { left: 34%; right: 34%; height: 24%; top: -12%; }
.farm-bridge.is-west { top: 34%; bottom: 34%; width: 24%; left: -12%; background: repeating-linear-gradient(0deg, #b97a3f 0 4px, #7a4b24 4px 5px); }
.farm-step { position: absolute; z-index: 5; right: 5px; bottom: 5px; padding: 0 .3125rem; border-radius: 99px; font-size: .6875rem; line-height: 1.125rem; font-weight: 700; color: #fff; background: rgb(40 24 10 / .78); pointer-events: none; }
.farm-nearby .farm-step { left: 7px; right: auto; bottom: 7px; } .farm-nearby .farm-step.is-label { top: 7px; bottom: auto; background: rgb(40 24 10 / .5); }
.farm-step.is-too-far { background: var(--brick); }
.farm-grid .farm-cell.is-reachable::before { inset: 1px; }
.farm-emoji { position: absolute; font-size: calc(var(--cell) * .24); line-height: 1; pointer-events: none; }
.farm-no-bridge { display: none; }
.farm-halo { position: absolute; z-index: 4; left: 20%; right: 20%; bottom: 14%; height: 24%; border-radius: 50%; background: var(--sun); border: 1.5px solid #a16207; pointer-events: none; }

/* The picture. Your own space is the middle of the nearby ones, close up. */
.farm-stage { position: relative; container-type: inline-size; background: var(--wood); border-radius: 0 0 .75rem .75rem; }
.farm-stage > .is-away { display: none; }
.farm-stage.is-zooming { overflow: clip; pointer-events: none; }
.is-zooming > .farm-picture, .is-zooming > .farm-map { position: absolute; inset: 0 0 auto; } .is-zooming > .farm-picture { z-index: 1; }
.is-zooming .farm-scene { overflow: visible; border-color: transparent; } .is-zooming .farm-signs > *, .is-zooming .farm-news, .is-zooming .farm-news-tail { visibility: hidden; }
.is-zooming .farm-grid { transform-origin: 0 0; }
.farm-stage.is-zooming::after { content: ''; position: absolute; inset: 0; z-index: 2; border: 6px solid var(--wood); }
.farm-stage.is-moving { cursor: progress; } .farm-stage.is-moving .farm-cell { pointer-events: none; }
.farm-scene { position: relative; overflow: hidden; border: 6px solid var(--wood); border-radius: .75rem; aspect-ratio: 1; }
.farm-nearby { --cell: calc((100cqw - 12px) / 3); display: grid; grid-template-columns: repeat(3, var(--cell)); transition: transform .3s ease-out; }
.farm-nearby.is-close { transform: scale(3); }
.farm-announcer { z-index: 5; right: 6%; top: 6%; }
.farm-nearby.is-close .farm-step, .farm-nearby.is-close .farm-announcer, .farm-nearby.is-close .is-reachable::before { display: none; }
.farm-nearby > .farm-cell { overflow: hidden; transition: visibility .3s; } .farm-nearby.is-close > :not(.is-here) { visibility: hidden; }
.farm-nearby:not(.is-close) .is-reachable:active { filter: brightness(1.15); }
.farm-edge { background: var(--wood-dark); }
/* Walking: the player in the middle of a copy of the land they're leaving, while the new land slides in */
.farm-walk { position: absolute; inset: 0; pointer-events: none; } .farm-walk > * { position: absolute; inset: 0; z-index: 3; }
.is-walking > .farm-nearby { position: relative; z-index: 2; } .farm-walk > .is-behind { z-index: 1; }
.farm-walk > .farm-walker { z-index: 4; grid-template-rows: repeat(3, var(--cell)); } .farm-walker > svg { grid-area: 2 / 2; }
.is-walking .farm-nearby:not(.farm-walker) .farm-viewer, .is-walking .farm-step:not(.is-label), .is-walking .is-reachable::before { visibility: hidden; }
/* people would be tiny from up here */
.farm-viewer, .farm-other { transition: transform .3s ease-out; transform-box: fill-box; transform-origin: 50% 100%; }
.farm-nearby:not(.is-close) .farm-viewer { transform: scale(1.9); } .farm-nearby:not(.is-close) .farm-other { transform: scale(1.5); }
.farm-controls-rail { position: absolute; inset: .75rem; z-index: 8; display: flex; align-items: flex-end; pointer-events: none; }
.farm-controls { position: sticky; bottom: .75rem; flex: 1; display: flex; align-items: flex-end; justify-content: space-between; } .farm-controls > * { pointer-events: auto; }
.farm-controls.is-raised { bottom: 5.5rem; }
.farm-controls .farm-sign { padding: .25rem .625rem; font-size: .75rem; cursor: pointer; touch-action: manipulation; }
.farm-zoom { display: flex; padding: 2px; border-radius: .625rem; background: var(--wood); box-shadow: 0 2px 0 var(--wood-dark); }
.farm-zoom button { display: grid; place-items: center; width: 2.25rem; height: 2.25rem; border-radius: .5rem; color: #e6cfa3; cursor: pointer; touch-action: manipulation; }
.farm-zoom button.is-chosen { background: var(--straw); color: var(--ink); } .farm-zoom svg { width: 1.25rem; height: 1.25rem; }
.farm-signs { display: contents; }
.farm-signs > * { position: absolute; z-index: 1; } .farm-signs > :first-child { left: .5rem; top: .5rem; pointer-events: none; } .farm-signs > a { left: .5rem; bottom: 3.25rem; }
.farm-sign { display: inline-flex; align-items: center; min-height: 2rem; padding: .25rem .75rem; border-radius: .5rem; font-weight: 700; font-size: .875rem; color: #fff6e0; background: var(--wood); box-shadow: 0 2px 0 var(--wood-dark); }
/* What the crier says sits right above his head, and grows upwards past the edge of the scene if it's long */
.has-news { display: grid; grid-template: auto 44.5cqw auto / 100%; }
.has-news > .farm-scene { grid-area: 2 / 1 / 4 / 2; }
.has-news .farm-signs { position: absolute; z-index: 1; inset: auto .5rem 3.25rem; display: flex; flex-wrap: wrap; gap: .375rem; } .has-news .farm-signs > * { position: static; }
.farm-news { grid-area: 1 / 1 / 3 / 2; place-self: end center; z-index: 2; width: calc(100% - 1.75rem); max-width: 30rem; margin-bottom: 12px; padding: .5rem .75rem; border: 2px solid var(--wood); border-radius: .875rem; background: #fffaf0; font-size: .875rem; line-height: 1.35; }
.farm-news-tail { grid-area: 2 / 1; align-self: end; z-index: 3; width: 24px; height: 16px; margin-left: calc(60.5cqw - 12px); margin-bottom: -2px; fill: #fffaf0; stroke: var(--wood); stroke-width: 2; }
.farm-person { display: inline-flex; align-items: center; gap: .375rem; padding: .25rem .625rem .25rem .375rem; border-radius: .625rem; background: var(--straw); font-size: .8125rem; line-height: 1.2; }
.farm-person img { height: 1.75rem; width: auto; }
.farm-panel { display: flex; gap: .625rem; align-items: flex-start; margin-top: .75rem; padding-top: .75rem; border-top: 2px dashed var(--straw-dark); }
.farm-divider { margin-top: .75rem; border-top: 2px dashed var(--straw-dark); }
.farm-portrait { position: relative; display: grid; place-items: center; flex-shrink: 0; width: 2.5rem; height: 2.5rem; border-radius: .5rem; background: #a9cf9a; overflow: hidden; }
.farm-portrait img { position: absolute; top: 9%; left: 11%; width: 78%; height: 82%; object-fit: contain; }
.farm-chip { display: inline-block; padding: .125rem .5rem; border-radius: 99px; font-size: .8125rem; line-height: 1.35; background: var(--straw); }
.farm-level { display: inline-flex; gap: 2px; vertical-align: middle; }
.farm-level i { width: .875rem; height: .375rem; border-radius: 2px; background: var(--straw-dark); } .farm-level i.is-full { background: var(--leaf); }
.farm-skill-level { display: flex; gap: 4px; margin-top: .375rem; max-width: 7rem; } .farm-skill-level i { flex: 1; height: .5rem; border-radius: 99px; background: var(--straw-dark); } .farm-skill-level i.is-full { background: var(--leaf); }
.farm-meter { height: .625rem; border-radius: 99px; background: var(--straw-dark); overflow: hidden; display: flex; } .farm-meter i { background: #e0a100; } .farm-meter i + i { background: var(--wood-light); }
.farm-stages { display: grid; grid-template-columns: repeat(4, 1fr); gap: 3px; font-size: .6875rem; text-align: center; color: var(--ink-soft); }
.farm-stages span { padding-top: .25rem; border-top: 4px solid var(--straw-dark); } .farm-stages .is-past { border-color: var(--leaf); } .farm-stages .is-now { border-color: var(--sun); color: var(--ink); font-weight: 700; }
.farm-bubble { position: relative; flex: 1; padding: .5rem .75rem; border-radius: .25rem .875rem .875rem .875rem; background: var(--straw); font-size: .875rem; line-height: 1.4; }
.farm-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: .5rem; }
.farm-tile { display: flex; align-items: center; gap: .5rem; min-height: 2.75rem; padding: .25rem .5rem; border-radius: .625rem; cursor: pointer; touch-action: manipulation; text-align: left; font-size: .8125rem; line-height: 1.15; font-weight: 700; color: var(--ink); background: var(--straw); box-shadow: 0 3px 0 var(--straw-dark); }
.farm-tile img { width: 1.75rem; height: 1.75rem; object-fit: contain; flex-shrink: 0; }
.farm-tile.is-locked { color: var(--ink-soft); background: none; border: 2px dashed var(--straw-dark); box-shadow: none; transform: none; cursor: default; } .farm-tile.is-locked img { filter: grayscale(1); opacity: .5; }
.farm-tile .farm-cost { color: #fff; background: var(--leaf); }
.farm-stepper { display: flex; align-items: center; gap: .25rem; }
.farm-stepper button { display: grid; place-items: center; width: 2.25rem; height: 2.75rem; border-radius: .625rem; font-size: 1.25rem; font-weight: 700; background: var(--straw); cursor: pointer; touch-action: manipulation; } .farm-stepper button:disabled { opacity: .4; }
.farm-stepper output { min-width: 1.75rem; text-align: center; font-size: 1.125rem; font-weight: 700; font-variant-numeric: tabular-nums; }
/* what, how much, and go, on one line */
.farm-goods { display: flex; align-items: center; justify-content: space-between; gap: .5rem; } .farm-goods .farm-choice button { padding: 0 .5rem; font-size: .8125rem; }
.farm-goods > .farm-button { flex: 1; max-width: 14rem; flex-direction: column; gap: 0; padding: .25rem .375rem; font-size: .875rem; } .farm-goods small { font-size: .6875rem; font-weight: 600; }
.farm-choice { display: inline-flex; padding: .1875rem; border-radius: .625rem; background: var(--straw); } .farm-choice button { min-height: 2.25rem; padding: 0 .75rem; border-radius: .5rem; font-size: .875rem; cursor: pointer; } .farm-choice button.is-chosen { background: #fff; font-weight: 700; box-shadow: 0 1px 2px rgb(63 42 23 / .3); }
.farm-select { width: 100%; min-height: 2.75rem; padding: 0 2rem 0 .75rem; border: 2px solid var(--straw-dark); border-radius: .625rem; background-color: #fff; font-size: 1rem; }

.farm-timeline { margin-left: 1.0625rem; border-left: 3px dashed var(--straw-dark); }
.farm-timeline li { position: relative; padding: .5rem 0 .5rem 1.75rem; min-height: 3rem; font-size: .9375rem; line-height: 1.4; }
.farm-timeline li > span { position: absolute; left: -1.125rem; top: .25rem; display: grid; place-items: center; width: 2.125rem; height: 2.125rem; border-radius: 50%; background: var(--straw); }

/* The bar with the chosen space stays in reach of a thumb while the map is on screen */
.farm-chosen { position: sticky; bottom: .5rem; z-index: 20; background: #fffaf0; border: 2px solid var(--wood); border-radius: .75rem; box-shadow: 0 6px 18px rgb(63 42 23 / .28); }

@media (prefers-reduced-motion: no-preference) {
    .farm-halo { animation: farm-halo 2s ease-in-out infinite; } .is-moving .farm-halo { animation: none; }
    @keyframes farm-halo { 50% { transform: scale(1.12); } }
    .farm-walker image, .is-moving .farm-you { animation: farm-walk .36s ease-in-out infinite; transform-box: fill-box; transform-origin: 50% 100%; }
    @keyframes farm-walk { 0%, 100% { rotate: -9deg; } 25%, 75% { translate: 0 -5%; } 50% { rotate: 9deg; } }
    .farm-blades { animation: farm-blades 9s linear infinite; transform-box: fill-box; transform-origin: center; }
    @keyframes farm-blades { to { transform: rotate(360deg); } }
    .farm-flame { animation: farm-flame .9s ease-in-out infinite alternate; transform-box: fill-box; transform-origin: bottom; }
    @keyframes farm-flame { to { transform: scale(.9, 1.1); } }
}
</style>
@endassets
