<div>
    @if ($devices !== [])
        <div wire:key="link-{{ implode('-', $devices) }}" x-data="patchBench({{ \Illuminate\Support\Js::from(['canConnect' => $canConnect]) }})" data-cables="{{ json_encode($cables) }}"
             @keydown.escape.window="$wire.fromId || $wire.connectionId ? $wire.closeCable() : (port !== null ? clear() : $wire.close())"
             role="dialog" aria-modal="true" aria-labelledby="link-title" class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
            <div data-guide="connections.link-devices" class="my-auto w-full max-w-5xl rounded-md bg-gray-100 p-4 shadow-lg sm:p-6 dark:bg-slate-900">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <h2 id="link-title" class="text-lg font-semibold dark:text-slate-100">{{ __('connections.link_title') }}</h2>
                    <button type="button" data-link-close wire:click="close" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ __('connections.link_done') }}</button>
                </div>
                @include('livewire.connections.partials.board')
            </div>
            @include('livewire.connections.partials.cable-dialog')
        </div>
    @endif
</div>
