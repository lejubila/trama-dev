<div>
    <x-page-header :title="__('templates.title')" :subtitle="__('templates.subtitle')">
        @can('import', App\Models\EquipmentTemplate::class)
            <a href="{{ route('templates.import', ['scope' => $scope]) }}" wire:navigate
               class="inline-flex items-center gap-x-1.5 rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                {{ __('templates.import') }}
            </a>
        @endcan
        @can('create', App\Models\EquipmentTemplate::class)
            @if ($scope === 'global' || $tenant)
                <a href="{{ route('templates.create', ['scope' => $scope]) }}" wire:navigate
                   class="inline-flex items-center gap-x-1.5 rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
                    <x-icon name="plus" class="h-4 w-4" />
                    {{ __('templates.new') }}
                </a>
            @endif
        @endcan
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="inline-flex rounded-md border border-gray-300 dark:border-slate-600 text-sm overflow-hidden">
            <button type="button" wire:click="setScope('global')"
                    class="px-3 py-1.5 {{ $scope === 'global' ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-slate-300' }}">
                {{ __('templates.scope_global') }}
            </button>
            <button type="button" wire:click="setScope('tenant')"
                    class="px-3 py-1.5 {{ $scope === 'tenant' ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-slate-300' }}">
                {{ __('templates.scope_tenant') }}{{ $tenant ? ' — '.$tenant->name : '' }}
            </button>
        </div>
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ __('templates.search_placeholder') }}"
               class="block w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm" />
        <select wire:model.live="typeFilter" class="max-w-full rounded-md border-gray-300 shadow-sm text-sm">
            <option value="">{{ __('common.all_types') }}</option>
            @foreach ($types as $t)
                <option value="{{ $t->value }}">{{ $t->label() }}</option>
            @endforeach
        </select>
        <div class="ml-auto flex items-center gap-3 text-sm">
            @if ($exportSelectedUrl)
                <a href="{{ $exportSelectedUrl }}" class="text-indigo-700 hover:underline">{{ trans_choice('templates.export_selected', count($selected), ['count' => count($selected)]) }}</a>
            @endif
            @if ($templates->total() > 0)
                <a href="{{ route('templates.export', ['scope' => $scope]) }}" class="text-indigo-700 hover:underline">{{ __('templates.export_all') }}</a>
            @endif
        </div>
    </div>

    @if ($scope === 'tenant' && ! $tenant)
        <p class="text-sm italic text-gray-500">{{ __('templates.no_tenant') }}</p>
    @else
        <div class="bg-white shadow ring-1 ring-black ring-opacity-5 rounded-md overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="w-8 px-4 py-3"></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('common.name') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('common.type') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('templates.col_vendor_model') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('templates.col_units') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('templates.col_interfaces') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('templates.col_revision') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('common.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200 text-sm">
                    @forelse ($templates as $template)
                        <tr wire:key="tpl-{{ $template->id }}">
                            <td class="px-4 py-3"><input type="checkbox" value="{{ $template->id }}" wire:model.live="selected" class="rounded border-gray-300 text-indigo-600" aria-label="{{ __('templates.select_row', ['name' => $template->name]) }}" /></td>
                            <td class="px-4 py-3 font-medium text-gray-900">
                                <div class="flex items-center gap-2">
                                    @if ($template->icon_path)
                                        <img src="/storage/{{ ltrim($template->icon_path, '/') }}" alt="" class="h-6 w-6 object-contain" />
                                    @endif
                                    @can('update', $template)
                                        <a href="{{ route('templates.edit', $template) }}" wire:navigate class="text-indigo-700 hover:underline">{{ $template->name }}</a>
                                    @else
                                        {{ $template->name }}
                                    @endcan
                                    @if ($template->source === App\Models\EquipmentTemplate::SOURCE_IMPORTED)
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-600">{{ __('templates.badge_imported') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $template->type->label() }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ trim(($template->vendor ?? '').' '.($template->model ?? '')) ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $template->mounted ? $template->position_u_height.'U' : '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $template->interfaces_count }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $template->revision }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                @can('export', $template)
                                    <a href="{{ route('templates.export', ['ids' => [$template->id]]) }}" class="text-xs text-indigo-600 hover:underline">{{ __('templates.export') }}</a>
                                @endcan
                                @can('create', App\Models\EquipmentTemplate::class)
                                    <button wire:click="duplicate({{ $template->id }})" class="text-xs text-indigo-600 hover:underline">{{ __('common.duplicate') }}</button>
                                    @if ($template->isGlobal() && $tenant)
                                        <button wire:click="copyToTenant({{ $template->id }})" class="text-xs text-indigo-600 hover:underline" title="{{ __('templates.copy_to_tenant_title') }}">{{ __('templates.copy_to_tenant') }}</button>
                                    @elseif (! $template->isGlobal())
                                        <button wire:click="copyToGlobal({{ $template->id }})" class="text-xs text-indigo-600 hover:underline" title="{{ __('templates.copy_to_global_title') }}">{{ __('templates.copy_to_global') }}</button>
                                    @endif
                                @endcan
                                @can('update', $template)
                                    <a href="{{ route('templates.edit', $template) }}" wire:navigate class="text-indigo-600 hover:text-indigo-800"><x-icon name="pencil" class="h-4 w-4 inline" /></a>
                                @endcan
                                @can('delete', $template)
                                    <button wire:click="delete({{ $template->id }})" wire:confirm="{{ __('templates.delete_confirm', ['name' => $template->name]) }}" class="text-red-600 hover:text-red-800"><x-icon name="trash" class="h-4 w-4 inline" /></button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">{{ __('templates.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $templates->links() }}</div>
    @endif
</div>
