<div x-data="patchBench({{ \Illuminate\Support\Js::from(['device' => $equipmentId, 'canConnect' => $canConnect, 'canOpenPlaces' => true]) }})" data-cables="{{ json_encode($cables) }}" @keydown.escape.window="$wire.fromId || $wire.connectionId ? $wire.closeCable() : clear()">
    <x-page-header :title="__('connections.bench_title')" :subtitle="__('connections.bench_subtitle')">
        <a href="{{ route('connections.index') }}" wire:navigate class="text-sm text-gray-600 hover:text-gray-800 dark:text-slate-300">{{ __('connections.bench_back') }}</a>
    </x-page-header>

    @if ($places === [])
        <div data-guide="connections.places"><p data-guide="connections.board" class="rounded-md bg-white p-6 text-sm text-gray-500 shadow ring-1 ring-black ring-opacity-5 dark:bg-slate-800 dark:text-slate-400">{{ __('connections.bench_no_places') }}</p></div>
    @else
        <div data-guide="connections.places" class="mb-4 flex flex-wrap items-end gap-3">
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
            <label x-show="showAll" x-cloak class="flex items-center gap-2 py-2 text-sm text-gray-700 dark:text-slate-300">
                <input type="checkbox" data-separate x-model="separate" class="rounded border-gray-300 text-indigo-600" /> {{ __('connections.bench_separate') }}
            </label>
            <label class="flex items-center gap-2 py-2 text-sm text-gray-700 dark:text-slate-300">
                <input type="checkbox" data-keep x-model="keep" :disabled="showAll" class="rounded border-gray-300 text-indigo-600 disabled:opacity-40" /> {{ __('connections.bench_keep') }}
            </label>
        </div>

        <div data-guide="connections.board">
            @include('livewire.connections.partials.board')
        </div>
    @endif

    @include('livewire.connections.partials.cable-dialog')
</div>
