{{-- Ports of one or two groups of devices with their cables. Goes inside an
     element with x-data="patchBench"; data from PatchesPorts::board(). --}}
<p class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-slate-400">
    <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-sm border-2 border-gray-300 dark:border-slate-600"></span>{{ __('connections.bench_free') }}</span>
    <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-sm border-2 border-gray-700 bg-gray-200 dark:border-slate-300 dark:bg-slate-600"></span>{{ __('connections.bench_busy') }}</span>
    <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-full border-2 border-gray-400"></span>{{ __('connections.bench_fiber') }}</span>
    <span class="inline-flex items-center gap-1"><span class="inline-block h-4 w-6 rounded-sm border-2 border-dashed border-gray-400"></span>{{ __('connections.bench_rear') }}</span>
</p>

@if ($canConnect)<p class="mb-3 text-sm text-gray-600 dark:text-slate-300">{{ __('connections.bench_how') }}</p>@endif

<div x-ref="bench" @pointerdown="grab($event)" @pointermove.window="drag($event)" @pointerup.window="drop($event)" @pointercancel.window="drop(null)" @keydown="walk($event)" class="relative select-none">
    <div x-ref="grid" @class(['grid grid-cols-1 gap-6', 'lg:grid-cols-2' => count($sides) > 1])>
        @foreach ($sides as $side => $content)
            <div wire:key="side-{{ $side }}" class="min-w-0 space-y-3">
                @foreach ($content['panels'] as $panel)
                    <x-port-panel :panel="$panel" :busy="$busy" :beside="$side === 'b'" wire:key="panel-{{ $side }}-{{ $panel['id'] }}" />
                @endforeach
                @if ($content['panels'] === [])
                    <p class="rounded-md border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-slate-600 dark:text-slate-400">{{ __($side === 'b' ? 'connections.bench_empty_b' : 'connections.bench_empty') }}</p>
                @endif
                @if ($content['portless'] !== [])
                    <p class="text-xs text-gray-500 dark:text-slate-400">{{ __('connections.bench_portless', ['names' => implode(', ', $content['portless'])]) }}</p>
                @endif
            </div>
        @endforeach
    </div>
    {{-- Drawn by patchBench, above the ports but never in the way of a tap. --}}
    <svg x-ref="lines" wire:ignore aria-hidden="true" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible"></svg>
</div>

<div x-show="port !== null" x-cloak role="status" data-port-info class="sticky bottom-3 z-10 mt-4 rounded-md bg-white p-3 text-sm shadow-lg ring-1 ring-black/10 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-600">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="break-words font-medium" x-text="portName"></p>
            <template x-if="cable">
                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-600 dark:text-slate-300">
                    <span class="inline-block h-3 w-3 rounded-full ring-1 ring-gray-400" :style="{ backgroundColor: cable.color }"></span>
                    <span x-text="cableText"></span>
                </p>
            </template>
        </div>
        <button type="button" @click="clear()" aria-label="{{ __('common.close') }}" class="px-2 text-gray-500 hover:text-gray-800 dark:hover:text-white"><x-icon name="x-mark" class="h-4 w-4" /></button>
    </div>
    <p x-show="origin !== null" class="mt-1 text-xs text-gray-600 dark:text-slate-300">{{ __('connections.bench_pick_second') }}</p>
    <template x-if="elsewhere">
        <div data-elsewhere class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md bg-indigo-50 px-3 py-2 text-xs text-indigo-900 dark:bg-indigo-950 dark:text-indigo-100">
            <span class="min-w-0 break-words" x-text="{{ \Illuminate\Support\Js::from(__('connections.bench_elsewhere')) }}.replace(':device', () => far.device)"></span>
            <button type="button" data-beside @click="openBeside()" class="max-w-full break-words rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700"
                    x-text="{{ \Illuminate\Support\Js::from(__('connections.bench_open_beside')) }}.replace(':place', () => far.placeName)"></button>
            <span x-show="$wire.b">{{ __('connections.bench_replaces') }}</span>
        </div>
    </template>
    <template x-if="cable">
        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-sm">
            <button type="button" x-show="canJump" data-jump @click="jump()" class="text-indigo-600 hover:underline dark:text-indigo-300">{{ __('connections.bench_jump') }}</button>
            @if ($canConnect)
                <button type="button" data-edit @click="$wire.edit(cable.id)" class="text-indigo-600 hover:underline dark:text-indigo-300">{{ __('common.edit') }}</button>
                <button type="button" data-decommission @click="if (confirm({{ \Illuminate\Support\Js::from(__('connections.decommission_confirm')) }})) $wire.decommission(cable.id)" class="text-amber-600 hover:underline">{{ __('connections.decommission') }}</button>
                <button type="button" data-unplug @click="if (confirm({{ \Illuminate\Support\Js::from(__('connections.delete_confirm')) }})) $wire.delete(cable.id)" class="text-red-600 hover:underline">{{ __('connections.bench_unplug') }}</button>
            @endif
        </div>
    </template>
</div>
