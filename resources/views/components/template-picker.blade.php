@props(['options', 'preview' => null])

{{-- "Da template" search field of the device create forms (see UsesEquipmentTemplate). --}}
@if ($options['available'])
    <div x-data="templatePicker" @click.outside="close()" class="rounded-md border border-indigo-100 bg-indigo-50/50 dark:border-slate-600 dark:bg-slate-700/40 p-3">
        <label for="template-search" class="block text-sm font-medium text-gray-700 dark:text-slate-300">{{ __('templates.picker_label') }}</label>
        @if ($options['chosen'])
            <div wire:key="template-chosen" data-template-chosen x-init="appeared($el)" tabindex="-1" class="mt-1 flex items-center gap-2 rounded-md border border-indigo-300 bg-white dark:border-indigo-500 dark:bg-slate-700 pl-3 shadow-sm focus:outline-none">
                <div class="min-w-0 flex-1 py-1.5">
                    <div class="text-sm font-medium text-gray-900 dark:text-slate-100 break-words">{{ $options['chosen']['name'] }}</div>
                    <div class="text-xs text-gray-500 dark:text-slate-400">{{ $options['chosen']['meta'] }}</div>
                </div>
                <button type="button" @click="clear()" title="{{ __('templates.picker_clear') }}" aria-label="{{ __('templates.picker_clear') }}"
                        class="shrink-0 self-stretch px-3 text-lg leading-none text-gray-500 hover:text-gray-800 dark:text-slate-400 dark:hover:text-slate-100">&times;</button>
            </div>
        @else
            <div wire:key="template-search" class="relative mt-1">
                <input id="template-search" x-ref="input" x-init="appeared($el)" type="text" wire:model.live.debounce.300ms="templateSearch" autocomplete="off"
                       role="combobox" aria-autocomplete="list" aria-controls="template-results" :aria-expanded="open"
                       :aria-activedescendant="open && active >= 0 ? 'template-option-' + active : null"
                       @focus="open = true" @click="open = true" @input="typed()"
                       @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                       @keydown.enter.prevent="enter()" @keydown.escape="close()" @keydown.tab="close()"
                       placeholder="{{ __('templates.picker_search') }}"
                       class="block w-full rounded-md border-gray-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100 shadow-sm text-sm" />
                <div x-ref="list" x-show="open" x-cloak id="template-results" role="listbox" aria-label="{{ __('templates.picker_label') }}" data-query="{{ $options['query'] }}"
                     class="absolute inset-x-0 top-full z-10 mt-1 max-h-64 overflow-y-auto rounded-md bg-white dark:bg-slate-800 shadow-lg ring-1 ring-black/10 dark:ring-slate-600">
                    @foreach ($options['groups'] as $label => $rows)
                        <div wire:key="template-group-{{ $label }}" role="group" aria-label="{{ $label }}">
                            <div class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">{{ $label }}</div>
                            @foreach ($rows as $index => $row)
                                <div wire:key="template-{{ $index }}-{{ $row['id'] }}" id="template-option-{{ $index }}" role="option" data-id="{{ $row['id'] }}"
                                     :aria-selected="active === {{ $index }}" :class="active === {{ $index }} && 'bg-indigo-50 dark:bg-slate-700'"
                                     @mouseenter="active = {{ $index }}" @click="choose({{ $row['id'] }})"
                                     class="cursor-pointer px-3 py-2">
                                    <div class="text-sm text-gray-900 dark:text-slate-100">{{ $row['name'] }}</div>
                                    <div class="text-xs text-gray-500 dark:text-slate-400">{{ $row['meta'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    @if ($options['note'])
                        <p class="px-3 py-2 text-xs text-gray-500 dark:text-slate-400">{{ $options['note'] }}</p>
                    @endif
                </div>
            </div>
        @endif
        @error('templateId')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        @if ($preview)
            <p class="mt-2 text-xs text-gray-600 dark:text-slate-400">
                {{ trans_choice('templates.picker_preview', $preview['count'], ['count' => $preview['count']]) }}@if ($preview['count'] > 0): <span class="font-mono">{{ implode(', ', $preview['names']) }}</span>@if ($preview['more'] > 0) {{ __('templates.picker_more', ['count' => $preview['more']]) }}@endif @endif
            </p>
        @endif
    </div>
@endif
