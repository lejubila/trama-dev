@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500';
    $cell = 'block w-full rounded border-gray-300 text-xs py-1 px-1.5 focus:border-indigo-500 focus:ring-indigo-500';
@endphp
<div>
    <x-page-header
        :title="$templateId ? __('templates.form_edit', ['name' => $name]) : __('templates.form_new')"
        :subtitle="$scope === 'global' ? __('templates.scope_global_hint') : __('templates.scope_tenant_hint', ['name' => $tenant?->name ?? ''])">
        <a href="{{ route('templates.index', ['scope' => $scope]) }}" wire:navigate class="px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">{{ __('common.back') }}</a>
    </x-page-header>

    <form wire:submit="save" class="space-y-6">
        <section class="bg-white shadow ring-1 ring-black ring-opacity-5 rounded-md p-4">
            <h2 class="text-base font-semibold mb-3">{{ __('templates.section_device') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('common.name') }}</label>
                    <input type="text" wire:model="name" class="{{ $input }}" />
                    @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('common.type') }}</label>
                    <select wire:model.live="type" class="{{ $input }}">
                        @foreach ($types as $t)
                            <option value="{{ $t->value }}">{{ $t->label() }}</option>
                        @endforeach
                    </select>
                    @error('type')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('templates.label_units') }}</label>
                        <input type="number" min="1" max="60" wire:model="uHeight" class="{{ $input }}" />
                        @error('uHeight')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-center gap-2 mt-6 text-sm text-gray-700">
                        <input type="checkbox" wire:model="mounted" class="rounded border-gray-300 text-indigo-600" />
                        {{ __('templates.label_mounted') }}
                    </label>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('common.vendor') }}</label>
                    <input type="text" wire:model="vendor" class="{{ $input }}" />
                    @error('vendor')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('common.model') }}</label>
                    <input type="text" wire:model="model" class="{{ $input }}" />
                    @error('model')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('templates.label_icon') }}</label>
                    <div class="mt-1 flex items-center gap-3">
                        <div class="h-10 w-10 shrink-0 rounded border border-gray-200 bg-gray-50 flex items-center justify-center overflow-hidden">
                            @if ($iconUpload)
                                <img src="{{ $iconUpload->temporaryUrl() }}" alt="{{ __('common.preview_alt') }}" class="max-h-full max-w-full object-contain" />
                            @elseif ($existingIconPath && ! $removeIcon)
                                <img src="/storage/{{ ltrim($existingIconPath, '/') }}" alt="{{ __('common.current_icon_alt') }}" class="max-h-full max-w-full object-contain" />
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </div>
                        <input type="file" accept="image/*" wire:model="iconUpload" class="block w-full text-xs" />
                    </div>
                    @if ($existingIconPath && ! $iconUpload)
                        <label class="mt-1 flex items-center gap-1 text-xs text-gray-600">
                            <input type="checkbox" wire:model.live="removeIcon" class="rounded border-gray-300 text-red-600" /> {{ __('common.remove') }}
                        </label>
                    @endif
                    @error('iconUpload')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-gray-700">{{ __('common.description') }}</label>
                    <textarea wire:model="description" rows="2" class="{{ $input }}"></textarea>
                    @error('description')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="bg-white shadow ring-1 ring-black ring-opacity-5 rounded-md p-4">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
                <h2 class="text-base font-semibold">{{ $passthrough ? __('equipment.ports') : __('equipment.tab_interfaces') }} ({{ count($rows) }})</h2>
                <div class="flex flex-wrap items-end gap-2 text-xs">
                    <div>
                        <label class="block text-gray-600">{{ __('templates.bulk_pattern') }}</label>
                        <input type="text" wire:model.live.debounce.300ms="bulkPattern" placeholder="Gi0/%" class="{{ $cell }} w-28" />
                    </div>
                    <div>
                        <label class="block text-gray-600">{{ __('templates.bulk_start') }}</label>
                        <input type="number" min="0" wire:model.live.debounce.300ms="bulkStart" class="{{ $cell }} w-16" />
                    </div>
                    <div>
                        <label class="block text-gray-600">{{ __('templates.bulk_quantity') }}</label>
                        <input type="number" min="1" max="256" wire:model="bulkQuantity" class="{{ $cell }} w-16" />
                    </div>
                    <button type="button" wire:click="addBulk" class="rounded-md border border-indigo-600 px-2 py-1 text-indigo-700 hover:bg-indigo-50">{{ __('templates.bulk_add') }}</button>
                    <button type="button" wire:click="addRow" class="rounded-md bg-indigo-600 px-2 py-1 text-white hover:bg-indigo-700">
                        <x-icon name="plus" class="h-3 w-3 inline" /> {{ __('templates.add_row') }}
                    </button>
                </div>
            </div>
            @if ($bulkPreview !== [])
                <p class="text-xs text-gray-500 mb-2">{{ __('templates.bulk_preview') }}: {{ implode(', ', $bulkPreview) }}…</p>
            @endif
            @error('bulkPattern')<p class="text-xs text-red-600 mb-2">{{ $message }}</p>@enderror
            @error('rows')<p class="text-xs text-red-600 mb-2">{{ $message }}</p>@enderror

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-gray-500 uppercase">
                            <th class="px-2 py-2">#</th>
                            <th class="px-2 py-2">{{ __('templates.col_if_name') }}</th>
                            <th class="px-2 py-2">{{ __('common.type') }}</th>
                            <th class="px-2 py-2">{{ __('equipment.label_media') }}</th>
                            <th class="px-2 py-2">{{ __('equipment.col_connector') }}</th>
                            @unless ($passthrough)
                                <th class="px-2 py-2">{{ __('equipment.label_speed') }}</th>
                                <th class="px-2 py-2">PoE</th>
                                <th class="px-2 py-2">{{ __('templates.col_vlan_mode') }}</th>
                                <th class="px-2 py-2">{{ __('templates.col_vlan_default') }}</th>
                                <th class="px-2 py-2">{{ __('templates.col_vlans_allowed') }}</th>
                                <th class="px-2 py-2">{{ __('templates.col_backed_by') }}</th>
                            @endunless
                            <th class="px-2 py-2">{{ __('common.description') }}</th>
                            <th class="px-2 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $i => $row)
                            <tr wire:key="row-{{ $row['key'] }}" class="align-top">
                                <td class="px-2 py-1.5 text-gray-400">{{ $i + 1 }}</td>
                                <td class="px-2 py-1.5 min-w-[7rem]">
                                    <input type="text" wire:model="rows.{{ $i }}.name" class="{{ $cell }} font-mono" />
                                    @error("rows.$i.name")<p class="text-red-600 mt-0.5">{{ $message }}</p>@enderror
                                </td>
                                <td class="px-2 py-1.5">
                                    <select wire:model.live="rows.{{ $i }}.type" class="{{ $cell }}">
                                        @foreach ($ifTypes as $t)<option value="{{ $t->value }}">{{ $t->value }}</option>@endforeach
                                    </select>
                                </td>
                                <td class="px-2 py-1.5">
                                    <select wire:model="rows.{{ $i }}.media" class="{{ $cell }}">
                                        @foreach ($medias as $m)<option value="{{ $m->value }}">{{ $m->value }}</option>@endforeach
                                    </select>
                                </td>
                                <td class="px-2 py-1.5">
                                    <select wire:model="rows.{{ $i }}.connector" class="{{ $cell }}">
                                        <option value="">—</option>
                                        @foreach ($connectors as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                                    </select>
                                </td>
                                @unless ($passthrough)
                                    <td class="px-2 py-1.5"><input type="number" min="0" wire:model="rows.{{ $i }}.speed_mbps" class="{{ $cell }} w-20" /></td>
                                    <td class="px-2 py-1.5">
                                        <select wire:model="rows.{{ $i }}.poe" class="{{ $cell }}">
                                            @foreach ($poes as $p)<option value="{{ $p->value }}">{{ $p->value }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <select wire:model.live="rows.{{ $i }}.vlan_mode" class="{{ $cell }}">
                                            @foreach ($vlanModes as $v)<option value="{{ $v->value }}">{{ $v->value }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <input type="number" min="1" max="4094" wire:model="rows.{{ $i }}.vlan_default" class="{{ $cell }} w-16"
                                               @disabled(in_array($row['vlan_mode'], ['none', 'transparent'], true)) />
                                        @error("rows.$i.vlan_default")<p class="text-red-600 mt-0.5">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <input type="text" wire:model="rows.{{ $i }}.vlans_allowed_text" placeholder="10, 20-30" class="{{ $cell }} w-28"
                                               @disabled(! in_array($row['vlan_mode'], ['trunk', 'hybrid'], true)) />
                                        @error("rows.$i.vlans_allowed_text")<p class="text-red-600 mt-0.5">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="px-2 py-1.5">
                                        @if ($row['type'] === 'virtual')
                                            <select wire:model="rows.{{ $i }}.backed_by_key" class="{{ $cell }}">
                                                <option value="">—</option>
                                                @foreach ($rows as $other)
                                                    @if ($other['key'] !== $row['key'] && $other['type'] !== 'virtual')
                                                        <option value="{{ $other['key'] }}">{{ $other['name'] }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                @endunless
                                <td class="px-2 py-1.5 min-w-[8rem]"><input type="text" wire:model="rows.{{ $i }}.description" class="{{ $cell }}" /></td>
                                <td class="px-2 py-1.5 whitespace-nowrap text-right">
                                    <button type="button" wire:click="moveRow({{ $i }}, -1)" @disabled($i === 0) class="px-1 text-gray-500 hover:text-gray-800 disabled:opacity-30" title="{{ __('templates.move_up') }}">↑</button>
                                    <button type="button" wire:click="moveRow({{ $i }}, 1)" @disabled($i === count($rows) - 1) class="px-1 text-gray-500 hover:text-gray-800 disabled:opacity-30" title="{{ __('templates.move_down') }}">↓</button>
                                    <button type="button" wire:click="removeRow({{ $i }})" class="px-1 text-red-600 hover:text-red-800" title="{{ __('common.remove') }}"><x-icon name="trash" class="h-3.5 w-3.5 inline" /></button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="px-2 py-6 text-center text-gray-500">{{ __('templates.no_rows') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($passthrough)
                <p class="text-xs text-gray-500 mt-2">{{ __('templates.passthrough_hint') }}</p>
            @endif
        </section>

        <div class="flex justify-end gap-x-2">
            <a href="{{ route('templates.index', ['scope' => $scope]) }}" wire:navigate class="px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">{{ __('common.cancel') }}</a>
            <button type="submit" class="px-3 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700">{{ __('common.save') }}</button>
        </div>
    </form>
</div>
