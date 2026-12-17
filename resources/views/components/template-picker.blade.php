@props(['options', 'preview' => null])

{{-- "Da template" select of the device create forms (see UsesEquipmentTemplate). --}}
@if ($options['tenant']->isNotEmpty() || $options['global']->isNotEmpty())
    <div class="rounded-md border border-indigo-100 bg-indigo-50/50 dark:border-slate-600 dark:bg-slate-700/40 p-3">
        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300">{{ __('templates.picker_label') }}</label>
        <select wire:model.live="templateId" class="mt-1 block w-full rounded-md border-gray-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100 shadow-sm text-sm">
            <option value="">{{ __('templates.picker_none') }}</option>
            @foreach (['tenant' => __('templates.scope_tenant'), 'global' => __('templates.scope_global')] as $group => $label)
                @if ($options[$group]->isNotEmpty())
                    <optgroup label="{{ $label }}">
                        @foreach ($options[$group] as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}@if ($t->vendor || $t->model) — {{ trim($t->vendor.' '.$t->model) }}@endif</option>
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
        @error('templateId')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        @if ($preview)
            <p class="mt-2 text-xs text-gray-600 dark:text-slate-400">
                {{ trans_choice('templates.picker_preview', $preview['count'], ['count' => $preview['count']]) }}@if ($preview['count'] > 0): <span class="font-mono">{{ implode(', ', $preview['names']) }}</span>@if ($preview['more'] > 0) {{ __('templates.picker_more', ['count' => $preview['more']]) }}@endif @endif
            </p>
        @endif
    </div>
@endif
