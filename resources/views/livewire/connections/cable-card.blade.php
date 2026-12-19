<div>
    @if ($path !== [])
        <div wire:key="card-{{ implode('-', $cables) }}" x-data
             @topology-card-close.window="$wire.close()"
             @topology-toggle-linking.window="$wire.close()"
             @keydown.escape.window="$wire.connectionId ? $wire.closeCable() : $wire.close()"
             data-cable-card role="dialog" aria-label="{{ __('connections.card_title') }}"
             class="fixed inset-x-3 bottom-3 z-40 mx-auto max-h-[50vh] max-w-3xl overflow-y-auto rounded-md bg-white p-3 text-sm shadow-lg ring-1 ring-black/10 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-600">
            <div class="flex items-start justify-between gap-3">
                <ul class="min-w-0 flex-1 divide-y divide-gray-200 dark:divide-slate-700">
                    @foreach ($path as $cable)
                        <li wire:key="cable-{{ $cable['id'] }}" data-cable="{{ $cable['id'] }}" class="py-3 first:pt-0 last:pb-0">
                            <p class="break-words font-medium">{{ $cable['ends'][0]['device'] }} · {{ $cable['ends'][0]['name'] }} — {{ __('connections.bench_goes_to', ['port' => $cable['ends'][1]['device'].' · '.$cable['ends'][1]['name']]) }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-600 dark:text-slate-300">
                                <span class="inline-block h-3 w-3 rounded-full ring-1 ring-gray-400" style="background-color: {{ $cable['color'] }}"></span>
                                <span>{{ implode(' · ', array_filter([$cable['type'], $cable['label'], $cable['length'] !== null ? $cable['length'].' m' : null])) }}</span>
                            </p>
                            @if ($canConnect)
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                                    <button type="button" data-edit wire:click="edit({{ $cable['id'] }})" class="text-indigo-600 hover:underline dark:text-indigo-300">{{ __('common.edit') }}</button>
                                    <button type="button" data-decommission wire:click="decommission({{ $cable['id'] }})" wire:confirm="{{ __('connections.decommission_confirm') }}" class="text-amber-600 hover:underline">{{ __('connections.decommission') }}</button>
                                    <button type="button" data-unplug wire:click="delete({{ $cable['id'] }})" wire:confirm="{{ __('connections.delete_confirm') }}" class="text-red-600 hover:underline">{{ __('connections.bench_unplug') }}</button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <button type="button" data-card-close wire:click="close" aria-label="{{ __('common.close') }}" class="px-2 text-gray-500 hover:text-gray-800 dark:hover:text-white"><x-icon name="x-mark" class="h-4 w-4" /></button>
            </div>
        </div>
        @include('livewire.connections.partials.cable-dialog')
    @endif
</div>
