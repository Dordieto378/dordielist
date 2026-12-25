@php
    $selected = collect($selectedIds)->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id);
    $selectedOptions = collect($options)->whereIn('id', $selected);
@endphp
<fieldset class="min-w-0 font-normal" data-doujin-relation-picker="{{ $name }}">
    <legend class="mb-2 text-red-600">{{ $label }}</legend>
    <div class="relative">
        <div class="doujin-picker-field">
            <span data-relation-summary class="font-medium @if($selectedOptions->isNotEmpty()) hidden @endif">Select {{ strtolower($label) }}</span>
            <div data-relation-selected class="flex min-w-0 flex-1 flex-wrap gap-2 @if($selectedOptions->isEmpty()) hidden @endif">
                @foreach($selectedOptions as $option)
                    <span class="doujin-picker-chip">
                        <span class="min-w-0 break-words">{{ $option['title'] }}</span>
                        <button type="button" data-remove-relation="{{ $option['id'] }}" class="doujin-picker-remove" aria-label="Remove {{ $option['title'] }}">&times;</button>
                        <input type="hidden" name="{{ $name }}[]" value="{{ $option['id'] }}">
                    </span>
                @endforeach
            </div>
            <button type="button" class="doujin-picker-toggle" data-relation-toggle
                aria-label="Select {{ strtolower($label) }}" aria-expanded="false" aria-controls="doujin-{{ $name }}-menu">
                @include('partials.field-plus')
            </button>
        </div>
        <div id="doujin-{{ $name }}-menu" data-relation-menu class="doujin-picker-menu hidden">
            <div class="p-2">
                <label class="sr-only" for="doujin-{{ $name }}-search">Search {{ strtolower($label) }}</label>
                <input id="doujin-{{ $name }}-search" type="search" data-relation-search autocomplete="off" placeholder="Search doujins..."
                    class="w-full min-w-0 rounded border border-gray-200 bg-white px-2 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-600">
            </div>
            <div data-relation-results class="max-h-[min(400px,40dvh)] overflow-y-auto" role="group" aria-label="{{ $label }} choices"></div>
            <p data-relation-empty class="hidden px-3 py-2 text-sm text-gray-500" role="status">No matching doujins.</p>
        </div>
    </div>
</fieldset>
