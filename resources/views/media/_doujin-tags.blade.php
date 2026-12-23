<fieldset class="min-w-0 {{ $mode === 'filter' ? 'font-medium' : 'font-normal' }}" data-doujin-tags-mode="{{ $mode }}"
    data-publisher-input="{{ $publisherInputId }}" data-input-name="{{ $inputName }}">
    <legend class="mb-2 {{ $mode === 'filter' ? 'text-sm text-gray-900' : 'text-red-600' }}">{{ $mode === 'filter' ? 'TAGS' : 'Tags' }}</legend>
    <div data-doujin-tag-selected class="mb-2 flex flex-wrap gap-2 {{ collect($selectedTags)->isEmpty() ? 'hidden' : '' }}">
        @foreach($selectedTags as $tag)
            <span class="inline-flex max-w-full items-center gap-1 rounded bg-gray-100 px-2 py-1 text-sm text-gray-800">
                <span class="min-w-0 break-words">{{ $tag['name'] }}</span>
                <button type="button" data-remove-doujin-tag="{{ $tag['value'] }}" class="shrink-0 px-1 text-red-600" aria-label="Remove {{ $tag['name'] }}">&times;</button>
                <input type="hidden" name="{{ $inputName }}[]" value="{{ $tag['value'] }}">
            </span>
        @endforeach
    </div>
    <button type="button" data-doujin-tag-toggle {{ $publisherSelected ? '' : 'disabled' }} aria-expanded="false"
        class="flex w-full items-center justify-between gap-2 rounded-md border border-gray-200 {{ $mode === 'filter' ? 'bg-white' : 'bg-gray-100' }} px-3 py-2 text-left text-gray-800 disabled:cursor-not-allowed disabled:opacity-50">
        <span data-doujin-tag-summary>{{ $publisherSelected ? 'Select Tags' : 'Choose a publisher first' }}</span>
        <span aria-hidden="true">+</span>
    </button>
    <div data-doujin-tag-menu class="mt-2 hidden rounded-md border border-gray-200 bg-white p-2">
        <label class="sr-only" for="doujin-tag-search-{{ $mode }}">Search tags</label>
        <input id="doujin-tag-search-{{ $mode }}" type="search" data-doujin-tag-search autocomplete="off" maxlength="255"
            aria-controls="doujin-tag-results-{{ $mode }}"
            placeholder="{{ $mode === 'edit' ? 'Search or add a tag...' : 'Search tags...' }}"
            class="mb-2 w-full min-w-0 rounded border border-gray-200 bg-white px-2 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-600">
        <div id="doujin-tag-results-{{ $mode }}" data-doujin-tag-results class="max-h-48 overflow-y-auto" role="group" aria-label="Publisher tags"></div>
        <button type="button" data-add-doujin-tag class="hidden w-full rounded px-2 py-2 text-left text-sm text-red-600 hover:bg-gray-100">Add tag</button>
        <p data-doujin-tag-empty class="hidden px-2 py-2 text-sm text-gray-500" role="status">No tags for this publisher yet.</p>
    </div>
    <script type="application/json" data-doujin-tag-options>@json($tagOptions)</script>
</fieldset>
