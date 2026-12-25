<fieldset class="min-w-0 {{ $mode === 'filter' ? 'font-medium' : 'font-normal' }}" data-doujin-tags-mode="{{ $mode }}"
    data-publisher-input="{{ $publisherInputId }}" data-input-name="{{ $inputName }}">
    <legend class="mb-2 {{ $mode === 'filter' ? 'text-sm text-gray-900' : 'text-red-600' }}">{{ $mode === 'filter' ? 'TAGS' : 'Tags' }}</legend>
    <div class="relative">
        <div class="doujin-picker-field">
            <span data-doujin-tag-summary class="font-medium @if(count($selectedTags)) hidden @endif">{{ $publisherSelected ? 'Select Tags' : 'Choose a publisher first' }}</span>
            <div data-doujin-tag-selected class="flex min-w-0 flex-1 flex-wrap gap-2 @unless(count($selectedTags)) hidden @endunless">
                @foreach($selectedTags as $tag)
                    <span class="doujin-picker-chip">
                        <span class="min-w-0 break-words">{{ $tag['name'] }}</span>
                        <button type="button" data-remove-doujin-tag="{{ $tag['value'] }}" class="doujin-picker-remove" aria-label="Remove {{ $tag['name'] }}">&times;</button>
                        <input type="hidden" name="{{ $inputName }}[]" value="{{ $tag['value'] }}">
                    </span>
                @endforeach
            </div>
            <button type="button" class="doujin-picker-toggle" data-doujin-tag-toggle @disabled(!$publisherSelected)
                aria-label="Select tags" aria-expanded="false" aria-controls="doujin-tag-menu-{{ $mode }}">
                @include('partials.field-plus')
            </button>
        </div>
        <div id="doujin-tag-menu-{{ $mode }}" data-doujin-tag-menu class="doujin-picker-menu hidden">
            <div class="p-2">
                <label class="sr-only" for="doujin-tag-search-{{ $mode }}">Search tags</label>
                <input id="doujin-tag-search-{{ $mode }}" type="search" data-doujin-tag-search autocomplete="off" maxlength="255"
                    aria-controls="doujin-tag-results-{{ $mode }}"
                    placeholder="{{ $mode === 'edit' ? 'Search or add a tag...' : 'Search tags...' }}"
                    class="w-full min-w-0 rounded border border-gray-200 bg-white px-2 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-600">
            </div>
            <div id="doujin-tag-results-{{ $mode }}" data-doujin-tag-results class="max-h-[min(400px,40dvh)] overflow-y-auto" role="group" aria-label="Publisher tags"></div>
            <button type="button" data-add-doujin-tag class="doujin-picker-option hidden w-full text-left"><span>Add tag</span></button>
            <p data-doujin-tag-empty class="hidden px-3 py-2 text-sm text-gray-500" role="status">No tags for this publisher yet.</p>
        </div>
    </div>
    <script type="application/json" data-doujin-tag-options>@json($tagOptions)</script>
</fieldset>
