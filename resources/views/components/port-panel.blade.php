{{-- One device with its ports, for the patching bench.
     $panel: BenchData panel. $busy: port id => ['color', 'to' => other end].
     $beside: belongs to the second group, told apart by a light tint. --}}
@props(['panel', 'busy' => [], 'beside' => false])

<section data-device="{{ $panel['id'] }}" {{ $attributes->class([
    'scroll-mt-4 rounded-md border p-3',
    'border-gray-200 bg-white dark:border-slate-700 dark:bg-slate-800' => ! $beside,
    'border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950' => $beside,
]) }}>
    <div class="mb-2 flex items-center gap-1.5">
        <button type="button" @click="pickDevice({{ $panel['id'] }})" :aria-pressed="device === {{ $panel['id'] }}" title="{{ __('connections.bench_device_cables') }}"
                :class="device === {{ $panel['id'] }} && 'text-indigo-700 dark:text-indigo-300'"
                class="min-w-0 truncate text-left text-sm font-semibold text-gray-900 hover:underline dark:text-slate-100">
            {{ $panel['name'] }} <span class="text-xs font-normal text-gray-500 dark:text-slate-400">{{ $panel['type'] }}@if ($panel['rack']) · {{ $panel['rack'] }}@endif @if ($panel['room']) · {{ $panel['room'] }}@endif</span>
        </button>
        <a href="{{ route('equipment.show', $panel['id']) }}" target="_blank" rel="noopener" data-open-device title="{{ __('connections.bench_open_device', ['device' => $panel['name']]) }}" aria-label="{{ __('connections.bench_open_device', ['device' => $panel['name']]) }}"
           class="shrink-0 rounded p-1 text-indigo-600 hover:bg-indigo-100 dark:text-indigo-400 dark:hover:bg-slate-700">
            <x-icon name="arrow-top-right-on-square" class="h-4 w-4" />
        </a>
    </div>
    <div class="flex flex-wrap gap-1">
        @foreach ($panel['columns'] as $column)
            <div class="flex flex-col gap-1">
                @foreach ($column as $port)
                    @php($cable = $busy[$port['id']] ?? null)
                    @php($title = \App\Services\Connections\BenchData::portTitle($panel, $port, $cable))
                    <button type="button" data-port="{{ $port['id'] }}" data-kind="{{ $port['kind'] }}" tabindex="{{ $loop->first && $loop->parent->first ? 0 : -1 }}" title="{{ $title }}" aria-label="{{ $title }}" @click="pick({{ $port['id'] }})" :aria-pressed="port === {{ $port['id'] }}"
                            :class="{ 'ring-2 ring-indigo-500 ring-offset-1 dark:ring-offset-slate-800': port === {{ $port['id'] }}, 'opacity-30': dimmed($el) }"
                            @class([
                                'relative h-10 min-w-10 max-w-24 truncate border-2 px-1 text-[11px] font-medium tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                                'rounded-full' => $port['fiber'],
                                'rounded' => ! $port['fiber'],
                                'border-dashed' => $port['rear'],
                                'border-gray-700 bg-gray-200 text-gray-900 dark:border-slate-300 dark:bg-slate-600 dark:text-white' => $cable,
                                'border-gray-300 bg-white text-gray-600 hover:border-indigo-400 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300' => ! $cable,
                            ])>
                        {{ $port['label'] }}
                        @if ($cable)<span aria-hidden="true" class="absolute inset-x-2 bottom-0.5 h-1 rounded-full ring-1 ring-gray-500/40" style="background-color: {{ $cable['color'] }}"></span>@endif
                    </button>
                @endforeach
            </div>
        @endforeach
    </div>
</section>
