<div x-data="patchBench({{ \Illuminate\Support\Js::from($equipmentId) }})" data-cables="{{ json_encode($cables) }}" @keydown.escape.window="clear()">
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

        <div x-ref="bench" class="relative">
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
            <template x-if="cable && far.place">
                <button type="button" @click="jump()" class="mt-2 text-sm text-indigo-600 hover:underline dark:text-indigo-300">{{ __('connections.bench_jump') }}</button>
            </template>
        </div>
    @endif
</div>
