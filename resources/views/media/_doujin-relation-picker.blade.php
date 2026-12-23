@php
    $selected = collect($selectedIds)->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id);
    $selectedOptions = collect($options)->whereIn('id', $selected);
@endphp
<fieldset class="min-w-0 font-normal" data-doujin-relation-picker="{{ $name }}">
    <legend class="mb-2 text-red-600">{{ $label }}</legend>
    <div data-relation-selected class="mb-2 flex flex-wrap gap-2 {{ $selectedOptions->isEmpty() ? 'hidden' : '' }}">
        @foreach($selectedOptions as $option)
            <span class="inline-flex max-w-full items-center gap-1 rounded bg-gray-100 px-2 py-1 text-sm text-gray-800">
                <span class="min-w-0 break-words">{{ $option['title'] }}</span>
                <button type="button" data-remove-relation="{{ $option['id'] }}" class="shrink-0 px-1 text-red-600" aria-label="Remove {{ $option['title'] }}">&times;</button>
                <input type="hidden" name="{{ $name }}[]" value="{{ $option['id'] }}">
            </span>
        @endforeach
    </div>
    <details class="rounded-md border border-gray-200 bg-gray-100" data-relation-menu>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-gray-800">
            <span data-relation-summary data-placeholder="Select {{ strtolower($label) }}">Select {{ strtolower($label) }}</span>
            <span aria-hidden="true">+</span>
        </summary>
        <div class="border-t border-gray-200 p-2">
            <label class="sr-only" for="doujin-{{ $name }}-search">Search {{ strtolower($label) }}</label>
            <input id="doujin-{{ $name }}-search" type="search" data-relation-search autocomplete="off" placeholder="Search doujins..."
                class="mb-2 w-full min-w-0 rounded border border-gray-200 bg-white px-2 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-600">
            <div data-relation-results class="max-h-48 overflow-y-auto" role="group" aria-label="{{ $label }} choices"></div>
            <p data-relation-empty class="hidden px-2 py-2 text-sm text-gray-500" role="status">No matching doujins.</p>
        </div>
    </details>
</fieldset>
