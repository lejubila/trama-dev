{{-- Dialog for one cable or a series of them; data from PatchesPorts::board(). --}}
@if ($dialog !== null)
    <div wire:key="cable-{{ $connectionId ?? $fromId.'-'.$toId }}" x-trap="true" role="dialog" aria-modal="true" aria-labelledby="cable-title" class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
        <div data-guide="connections.cable-form" class="bg-white dark:bg-slate-800 rounded-md shadow-lg my-auto w-full max-w-lg p-6">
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
