@props(['equipment', 'port', 'cable' => null])
{{-- Other end of the cable plugged into a port, with the link to edit it or
     to create one. --}}
@php $remote = $cable?->otherEndpoint($port); @endphp
<span {{ $attributes }}>
    @if ($remote?->equipment)
        <a href="{{ route('equipment.show', $remote->equipment) }}" wire:navigate class="text-indigo-700 hover:underline">{{ $remote->equipment->name }}</a>
        · <span class="font-mono">{{ $remote->name }}</span>@if ($remote->side) <span class="text-xs text-gray-500">({{ $remote->side->value }})</span>@endif
        @can('update', $cable)
            <a href="{{ route('connections.edit', ['connection' => $cable, 'from_equipment' => $equipment->id]) }}" wire:navigate class="ml-1 text-xs text-indigo-600 hover:underline">{{ __('common.edit') }}</a>
        @endcan
    @else
        <span class="text-gray-400">—</span>
        @can('create', App\Models\Connection::class)
            <a href="{{ route('connections.create', ['from_equipment' => $equipment->id, 'from_iface' => $port->id]) }}" wire:navigate class="ml-1 text-xs text-indigo-600 hover:underline">{{ __('common.create') }}</a>
        @endcan
    @endif
</span>
