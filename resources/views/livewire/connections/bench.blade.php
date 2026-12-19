<div x-data="patchBench({{ \Illuminate\Support\Js::from(['device' => $equipmentId, 'canConnect' => $canConnect]) }})" data-cables="{{ json_encode($cables) }}" @keydown.escape.window="$wire.fromId || $wire.connectionId ? $wire.closeCable() : clear()">
    <x-page-header :title="__('connections.bench_title')" :subtitle="__('connections.bench_subtitle')">
        <a href="{{ route('connections.index') }}" wire:navigate class="text-sm text-gray-600 hover:text-gray-800 dark:text-slate-300">{{ __('connections.bench_back') }}</a>
    </x-page-header>

    @if ($places === [])
        <p class="rounded-md bg-white p-6 text-sm text-gray-500 shadow ring-1 ring-black ring-opacity-5 dark:bg-slate-800 dark:text-slate-400">{{ __('connections.bench_no_places') }}</p>
    @else
        <div class="mb-4 flex flex-wrap items-end gap-3">
            @foreach (['a' => __('connections.bench_side_a'), 'b' => __('connections.bench_side_b')] as $side => $label)
                <label class="min-w-0 max-w-full text-sm font-medium text-gray-700 dark:text-slate-300">
                    {{ $label }}
                    <select wire:model.live="{{ $side }}" class="mt-1 block w-64 max-w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                        @if ($side === 'b')<option value="">{{ __('connections.bench_no_side_b') }}</option>@endif
                        @foreach ($places as $group => $options)
                            <optgroup label="{{ $group }}">
                                @foreach ($options as $place)<option value="{{ $place['token'] }}">{{ $place['name'] }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </label>
            @endforeach
            @if ($b !== '')
                <button type="button" wire:click="swap" class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('connections.bench_swap') }}</button>
            @endif
            <label class="flex items-center gap-2 py-2 text-sm text-gray-700 dark:text-slate-300">
                <input type="checkbox" x-model="showAll" class="rounded border-gray-300 text-indigo-600" /> {{ __('connections.bench_show_all') }}
            </label>
        </div>

        <p class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-slate-400">
            <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-sm border-2 border-gray-300 dark:border-slate-600"></span>{{ __('connections.bench_free') }}</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-sm border-2 border-gray-700 bg-gray-200 dark:border-slate-300 dark:bg-slate-600"></span>{{ __('connections.bench_busy') }}</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-full border-2 border-gray-400"></span>{{ __('connections.bench_fiber') }}</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-4 w-6 rounded-sm border-2 border-dashed border-gray-400"></span>{{ __('connections.bench_rear') }}</span>
        </p>

        @if ($canConnect)<p class="mb-3 text-sm text-gray-600 dark:text-slate-300">{{ __('connections.bench_how') }}</p>@endif

        <div x-ref="bench" @pointerdown="grab($event)" @pointermove.window="drag($event)" @pointerup.window="drop($event)" @pointercancel.window="drop(null)" @keydown="walk($event)" class="relative select-none">
            <div @class(['grid grid-cols-1 gap-6', 'lg:grid-cols-2' => $b !== ''])>
                @foreach ($sides as $side => $content)
                    <div wire:key="side-{{ $side }}" class="min-w-0 space-y-3">
                        @foreach ($content['panels'] as $panel)
                            <x-port-panel :panel="$panel" :busy="$busy" wire:key="panel-{{ $side }}-{{ $panel['id'] }}" />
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
            <template x-if="cable">
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-sm">
                    <button type="button" x-show="far.place" data-jump @click="jump()" class="text-indigo-600 hover:underline dark:text-indigo-300">{{ __('connections.bench_jump') }}</button>
                    @if ($canConnect)
                        <button type="button" data-edit @click="$wire.edit(cable.id)" class="text-indigo-600 hover:underline dark:text-indigo-300">{{ __('common.edit') }}</button>
                        <button type="button" data-decommission @click="if (confirm({{ \Illuminate\Support\Js::from(__('connections.decommission_confirm')) }})) $wire.decommission(cable.id)" class="text-amber-600 hover:underline">{{ __('connections.decommission') }}</button>
                        <button type="button" data-unplug @click="if (confirm({{ \Illuminate\Support\Js::from(__('connections.delete_confirm')) }})) $wire.delete(cable.id)" class="text-red-600 hover:underline">{{ __('connections.bench_unplug') }}</button>
                    @endif
                </div>
            </template>
        </div>
    @endif

    @if ($dialog !== null)
        <div wire:key="cable-{{ $connectionId ?? $fromId.'-'.$toId }}" x-trap="true" role="dialog" aria-modal="true" aria-labelledby="cable-title" class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
            <div class="bg-white dark:bg-slate-800 rounded-md shadow-lg my-auto w-full max-w-lg p-6">
                <h2 id="cable-title" class="text-lg font-semibold dark:text-slate-100">{{ __($connectionId !== null ? 'connections.edit_title' : 'connections.new') }}</h2>
                <p class="mt-1 mb-4 break-words text-sm text-gray-600 dark:text-slate-300">{{ $dialog['from'] }} <span aria-hidden="true">↔</span> {{ $dialog['to'] }}</p>
                <form wire:submit="save">
                    @error('cable')<p class="mb-3 text-sm text-red-600">{{ $message }}</p>@enderror
                    @if ($dialog['max'] > 1)
                        <div class="mb-4 rounded-md border border-gray-200 p-3 dark:border-slate-600">
                            <div class="flex flex-wrap items-end gap-3">
                                <label class="text-sm font-medium text-gray-700 dark:text-slate-300">
                                    {{ __('connections.series_count') }}
                                    <input type="number" min="1" max="{{ $dialog['max'] }}" wire:model.live.debounce.400ms="count" class="mt-1 block w-24 rounded-md border-gray-300 text-sm shadow-sm dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100" />
                                </label>
                                <button type="button" wire:click="pickWholeSeries" class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('connections.series_all', ['count' => $dialog['max']]) }}</button>
                                @if ($count > 1)
                                    <label class="text-sm font-medium text-gray-700 dark:text-slate-300">
                                        {{ __('connections.series_label_start') }}
                                        <input type="number" min="0" wire:model="labelStart" class="mt-1 block w-24 rounded-md border-gray-300 text-sm shadow-sm dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100" />
                                    </label>
                                @endif
                            </div>
                            @error('labelStart')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            <p class="mt-2 text-xs text-gray-500 dark:text-slate-400">{{ __($count > 1 ? 'connections.series_label_hint' : 'connections.series_hint') }}</p>
                            @if ($dialog['rows'] !== [])
                                <ul data-series class="mt-2 max-h-56 divide-y divide-gray-100 overflow-y-auto rounded border border-gray-200 text-sm dark:divide-slate-700 dark:border-slate-600">
                                    @foreach ($dialog['rows'] as $row)
                                        <li wire:key="series-{{ $row['id'] }}">
                                            <label @class(['flex items-center gap-2 px-2 py-1.5', 'text-gray-400 dark:text-slate-500' => ! $row['possible'], 'dark:text-slate-200' => $row['possible']])>
                                                <input type="checkbox" wire:model="picked" value="{{ $row['id'] }}" @disabled(! $row['possible']) class="rounded border-gray-300 text-indigo-600 disabled:opacity-40" />
                                                <span class="font-mono">{{ $row['from'] }} → {{ $row['to'] }}</span>
                                                @if ($row['problem'] !== null)<span class="ml-auto text-right text-xs text-amber-700 dark:text-amber-400">{{ __('connections.series_row_'.$row['problem']) }}</span>@endif
                                            </label>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif
                    @if ($dialog['problem'] !== null && $count <= 1)
                        <div class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                            <p>{{ __('connections.bench_problem_'.$dialog['problem']) }}</p>
                            <label class="mt-2 flex items-center gap-2"><input type="checkbox" wire:model="acceptMismatch" class="rounded border-amber-400 text-amber-600" /> {{ __('connections.bench_accept_mismatch') }}</label>
                            @error('acceptMismatch')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <x-cable-fields :color-presets="$colorPresets" :all-tags="$allTags" :color="$color" />
                    <div class="mt-6 flex justify-end gap-x-2">
                        <button type="button" wire:click="closeCable" class="rounded-md px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('common.cancel') }}</button>
                        <button type="submit" class="rounded-md bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700">@if ($count > 1){{ __('connections.series_create') }} (<span x-text="$wire.picked.length">{{ count($picked) }}</span>)@else{{ __($connectionId !== null ? 'connections.save_changes' : 'connections.create') }}@endif</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
