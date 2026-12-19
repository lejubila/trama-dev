@props(['params' => []])

<a href="{{ route('connections.bench', $params) }}" wire:navigate {{ $attributes->merge(['class' => 'inline-flex items-center gap-x-1.5 whitespace-nowrap rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200']) }}>
    <x-icon name="link" class="h-4 w-4" /> {{ __('connections.bench_title') }}
</a>
