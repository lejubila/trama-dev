<div>
    <x-page-header :title="__('templates.import_title')" :subtitle="__('templates.import_subtitle')">
        <a href="{{ route('templates.index', ['scope' => $destination]) }}" wire:navigate class="px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">{{ __('common.back') }}</a>
    </x-page-header>

    <div class="bg-white shadow ring-1 ring-black ring-opacity-5 rounded-md p-4 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('templates.import_file') }}</label>
                <input type="file" accept=".zip" wire:model="package" @disabled($step === 2) class="mt-1 block w-full text-sm" />
                <p class="mt-1 text-xs text-gray-500">{{ __('templates.import_file_hint', ['mb' => $maxMb]) }}</p>
                <div wire:loading wire:target="package" class="text-xs text-indigo-600 mt-1">{{ __('common.uploading') }}</div>
                @error('package')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('templates.import_destination') }}</label>
                <select wire:model.live="destination" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm">
                    <option value="global">{{ __('templates.scope_global') }}</option>
                    @if ($tenant)
                        <option value="tenant">{{ __('templates.scope_tenant') }} — {{ $tenant->name }}</option>
                    @endif
                </select>
                @error('destination')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        @if ($step === 1)
            <div class="flex justify-end">
                <button type="button" wire:click="toPreview" wire:loading.attr="disabled" class="px-3 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700">{{ __('templates.import_preview') }}</button>
            </div>
        @else
            <p class="text-xs text-gray-500">
                {{ trans_choice('templates.import_found', count($rows), ['count' => count($rows)]) }}
                @if ($source['app_version']) · {{ __('templates.import_source_version', ['version' => $source['app_version']]) }}@endif
                @if ($source['exported_at']) · {{ __('templates.import_exported_at', ['date' => \Illuminate\Support\Carbon::parse($source['exported_at'])->format('d/m/Y H:i')]) }}@endif
            </p>

            @foreach ($warnings as $warning)
                <p class="text-xs text-amber-700">⚠ {{ $warning }}</p>
            @endforeach

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-medium text-gray-500 uppercase">
                            <th class="px-3 py-2">{{ __('common.name') }}</th>
                            <th class="px-3 py-2">{{ __('templates.col_vendor_model') }}</th>
                            <th class="px-3 py-2">{{ __('templates.col_interfaces') }}</th>
                            <th class="px-3 py-2">{{ __('templates.import_col_status') }}</th>
                            <th class="px-3 py-2">{{ __('templates.col_revision') }}</th>
                            <th class="px-3 py-2">{{ __('templates.import_col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($rows as $row)
                            <tr wire:key="pkg-{{ $row['uuid'] }}">
                                <td class="px-3 py-2 font-medium text-gray-900">{{ $row['name'] }}</td>
                                <td class="px-3 py-2 text-gray-600">{{ trim(($row['vendor'] ?? '').' '.($row['model'] ?? '')) ?: '—' }}</td>
                                <td class="px-3 py-2 text-gray-600">{{ $row['interfaces'] }}</td>
                                <td class="px-3 py-2">
                                    <span @class([
                                        'rounded px-1.5 py-0.5 text-xs',
                                        'bg-green-100 text-green-800' => $row['status'] === 'new',
                                        'bg-blue-100 text-blue-800' => $row['status'] === 'update',
                                        'bg-gray-100 text-gray-600' => $row['status'] === 'unchanged',
                                        'bg-amber-100 text-amber-800' => $row['status'] === 'conflict',
                                    ])>{{ __('templates.status_'.$row['status']) }}</span>
                                    @if ($row['reason'])
                                        <span class="block text-xs text-gray-500 mt-0.5">{{ __('templates.reason_'.$row['reason']) }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-gray-600 whitespace-nowrap">
                                    {{ $row['package_revision'] }}@if ($row['local_revision'] !== null) <span class="text-gray-400">({{ __('templates.import_local_revision', ['revision' => $row['local_revision']]) }})</span>@endif
                                </td>
                                <td class="px-3 py-2">
                                    <select wire:model="choices.{{ $row['uuid'] }}" class="rounded-md border-gray-300 shadow-sm text-xs">
                                        @foreach ($row['actions'] as $action)
                                            <option value="{{ $action }}">{{ __('templates.action_'.$action) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($importError)
                <p class="text-sm text-red-600">{{ $importError }}</p>
            @endif

            <div class="flex justify-end gap-x-2">
                <button type="button" wire:click="restart" class="px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">{{ __('templates.import_restart') }}</button>
                <button type="button" wire:click="runImport" wire:loading.attr="disabled" class="px-3 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700">{{ __('templates.import_run') }}</button>
            </div>
        @endif
    </div>
</div>
