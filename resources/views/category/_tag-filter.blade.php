@php
    $publisherScoped = isset($doujinTagOptions);
    $needsPublisher = $publisherScoped && !$selectedPublisher;
    $tagGroups = $publisherScoped
        ? $doujinTagOptions->groupBy('publisher_id')->map(fn ($tags) => $tags->pluck('name', 'id'))
            ->union(array_fill_keys($doujinPublishers->pluck('id')->all(), []))
        : [$allTags];
    $chosenTags = $publisherScoped ? $selectedDoujinTags->pluck('name', 'id') : ($selectedTags ?? []);
    $tagLabel = match (strtoupper($category)) {
        'MOVIES' => 'KEYWORDS',
        'VISUAL-NOVEL' => 'TAG',
        default => 'TAGS',
    };
@endphp

<div class="relative mb-4">
    <label for="dropdownButtonTags" class="block text-sm font-medium text-gray-900 mb-2">{{ $tagLabel }}</label>
    <button id="dropdownButtonTags" type="button" @disabled($needsPublisher)
            class="w-full min-h-[2.5rem] px-3 py-2 border rounded-sm bg-white text-left flex flex-wrap items-center gap-2 disabled:cursor-not-allowed disabled:opacity-50">
        <div id="selectedTags" class="flex flex-wrap gap-2 flex-1">
            @forelse($chosenTags as $key => $name)
                <span class="px-3 py-2 rounded-[0.2rem] bg-gray-200 text-gray-900 text-sm flex items-center transition-all duration-200 ease-in-out">
                    {{ $name }}
                    <span role="button" tabindex="0" data-remove-dropdown-type="Tags"
                          data-remove-dropdown-name="{{ $publisherScoped ? $key : $name }}"
                          class="ml-2 cursor-pointer text-gray-500 hover:text-gray-800 select-none">&times;</span>
                </span>
            @empty
                <span class="text-gray-900 font-medium text-sm">{{ $needsPublisher ? 'Choose a publisher first' : ($tagLabel === 'KEYWORDS' ? 'Select Keywords' : 'Select Tags') }}</span>
            @endforelse
        </div>
        @include('partials.field-plus')
    </button>
    <div id="dropdownMenuTags" class="absolute left-0 w-full bg-white border rounded-sm shadow-lg hidden z-10 max-h-[400px] overflow-y-auto">
        @foreach($tagGroups as $publisherId => $tags)
            <ul @if($publisherScoped) data-tag-publisher="{{ $publisherId }}" @if($selectedPublisher?->id !== $publisherId) hidden @endif @endif>
                @forelse($tags as $key => $name)
                    <li class="px-1.5 py-[1px] cursor-pointer text-gray-900 font-medium text-sm transition-all duration-200 ease-in-out bg-white"
                        data-dropdown-name="{{ $publisherScoped ? $key : $name }}" data-dropdown-type="Tags">
                        <span class="block w-full h-full px-3 py-2 rounded-[0.2rem] transition-all duration-200 ease-in-out hover:bg-red-600 hover:text-white hover:font-semibold">
                            {{ $name }}
                        </span>
                    </li>
                @empty
                    @if($publisherScoped)
                        <li class="px-3 py-2 text-sm font-medium normal-case text-gray-500">No tags yet</li>
                    @endif
                @endforelse
            </ul>
        @endforeach
    </div>
</div>
