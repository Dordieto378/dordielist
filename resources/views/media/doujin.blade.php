@extends('layouts.app')

@section('content')
    @php
        use App\Models\Collection;
        use App\Models\CollectionItem;
        use App\Models\Favorite;
        use App\Models\Media;
        use App\Models\ReadingProgress;
        use Illuminate\Support\Facades\Storage;

        $title = $media->title_english
              ?? $media->slug
              ?? 'No Title';
        $type = 'DOUJIN';

        $readingProgress = null;
        if (auth()->check()) {
            $readingProgress = ReadingProgress::with(['chapter', 'page'])
                ->where('user_id', auth()->id())
                ->where('media_id', $media->id)
                ->latest('recorded_at')
                ->latest('updated_at')
                ->latest('id')
                ->first();

            if (!$readingProgress?->chapter || !$readingProgress?->page) {
                $readingProgress = null;
            }
        }

        $chapterRouteParam = fn ($chapter) => $chapter && $chapter->chapter_number !== null && $chapter->chapter_number !== ''
            ? rtrim(rtrim((string) $chapter->chapter_number, '0'), '.')
            : rawurlencode((string) ($chapter->chapter_title ?? ''));

        $myScore = $media->user_score === null ? 'N/A' : $media->user_score.'%';
        $storedList = $media->list_status ?: 'PLANNING';
        $currentList = old('list_status', $storedList);
        $currentList = is_string($currentList) && array_key_exists($currentList, Media::READING_LIST_OPTIONS)
            ? $currentList : $storedList;
        $currentScore = old('user_score', $media->user_score);
        $currentScore = is_scalar($currentScore) ? $currentScore : '';

        $normalizedTypeFromItem = 'doujins';

        $numericId = (int) $media->id;

        $isFavorited = Favorite::where('favoritable_type', $normalizedTypeFromItem)
                               ->where('favoritable_id',   $numericId)
                               ->exists();

        $attachedIds = CollectionItem::where('item_type', $normalizedTypeFromItem)
                                     ->where('item_id',   $numericId)
                                     ->pluck('collection_id')
                                     ->toArray();

        $allCollections = Collection::orderBy('name')->get();
        $authors = $media->doujinAuthors->pluck('name')->filter()->unique()->values();
        $authorOptions = collect($allAuthors ?? [])
            ->push($authors->first())
            ->filter()
            ->unique()
            ->values();
        $currentTitleEnglish = old('title_english', $media->title_english);
        $currentAuthor = old('author', $authors->first());
        $currentNewAuthor = old('new_author', '');
        $currentPublisherId = old('publisher_id', $media->doujin_publisher_id);
        $currentPublisherId = is_scalar($currentPublisherId) ? $currentPublisherId : null;
        $currentDescription = old('description', $media->description);
        $currentDescription = is_string($currentDescription) ? $currentDescription : '';
        $currentTags = session()->hasOldInput('metadata_present') || session()->hasOldInput('tags')
            ? old('tags', []) : $media->doujinTags->pluck('name')->all();
        $selectedEditTags = collect($currentTags)->filter(fn ($name) => is_string($name))
            ->map(fn ($name) => ['value' => $name, 'name' => $name])->values();
        $currentPrequels = session()->hasOldInput('relations_present') ? old('prequels', []) : $prequels->modelKeys();
        $currentSequels = session()->hasOldInput('relations_present') ? old('sequels', []) : $sequels->modelKeys();
        $isViewer = optional(auth()->user()?->role)->role === 'Viewer';

    @endphp

    <div class="responsive-detail-page flex flex-col items-center py-[8.5rem]">
        <div class="responsive-detail-panel w-[1280px] h-auto bg-white shadow-sm rounded-md p-6 ml-[0.5rem]">
            <div class="responsive-detail-columns flex flex-col md:flex-row">
                <h1 class="responsive-detail-title-mobile text-2xl font-bold text-red-600 mb-2">{{ $title }}</h1>
                {{-- Left Column --}}
                <div class="responsive-detail-sidebar flex flex-col items-center">
                    <div class="thumb-wrapper thumb-portrait relative w-[325px] h-[450px] overflow-hidden rounded">
                        <x-media-image :src="$coverUrl" variant="detail" />
                    </div>
                    @auth
                        @unless($isViewer)
                        <div class="mt-4 flex flex-col space-y-3 responsive-detail-actions w-[325px] font-bold">
                            @if($firstChapter)
                                @php
                                    $startReaderChapter = $readingProgress?->chapter ?: $firstChapter;
                                @endphp
                                <a href="{{ route('chapters.page', [
                'media'   => $media->id,
                'chapter' => $chapterRouteParam($startReaderChapter)
          ]) }}"
                                   class="flex items-center justify-start w-full flatGreen text-white
              py-2 rounded-sm shadow-sm h-[50px] transition-200">
                                    <svg class="ml-6 mb-[0.1rem]" width="15" height="15"
                                         viewBox="0 0 460.114 460.114" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M393.538 203.629L102.557 5.543c-9.793-6.666-22.468-7.372-32.94-1.832
                      -10.472 5.538-17.022 16.413-17.022 28.26v396.173c0 11.846 6.55
                      22.721 17.022 28.26 10.471 5.539 23.147 4.834 32.94-1.832l290.981-198.087
                      c8.746-5.954 13.98-15.848 13.98-26.428 0-10.58-5.234-20.475-13.981-26.428z"/>
                                    </svg>
                                    <span class="ml-3">Start Reading</span>
                                </a>
                            @endif

                            @if($firstChapter)
                                <a href="{{ route('doujin.download', ['media' => $media->id]) }}"
                                   class="flex items-center justify-start w-full text-blue-950 py-2 rounded-sm hover:text-[#08875b]">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                         class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4"/>
                                    </svg>
                                    <span class="ml-1">Download</span>
                                </a>
                            @endif

                            {{-- Favorites toggle --}}
                            <form action="{{ route('favorites.toggle') }}" method="POST" class="mt-2 w-full">
                                @csrf
                                <input type="hidden" name="favoritable_type" value="{{ $normalizedTypeFromItem }}">
                                <input type="hidden" name="favoritable_id"   value="{{ $media->id }}">
                                <button type="submit"
                                        class="flex items-center w-full text-blue-950 py-2 rounded-sm
                                          hover:text-red-600 transition">

                                    @if($isFavorited)
                                        {{-- Filled heart --}}
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" stroke="none"
                                             class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                             viewBox="0 0 24 24">
                                            <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5
                                          2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09
                                          C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5
                                          c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                                        </svg>
                                    @else
                                        {{-- Outline heart --}}
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor"
                                             class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                             stroke-width="2.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5
                                          2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09
                                          C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5
                                          c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                                        </svg>
                                    @endif

                                    {{ $isFavorited ? 'Remove from favorites' : 'Add to Favorites' }}
                                </button>
                            </form>

                            {{-- Add to collection --}}
                                <button id="openAddToCollection" class="flex items-center justify-start w-full text-blue-950 py-2 rounded-sm hover:text-yellow-400">
                                    <!-- folder icon (Heroicons outline) -->
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                         class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                         fill="none"
                                         viewBox="0 0 24 24"
                                         stroke="currentColor"
                                         stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M3 7a2 2 0 012-2h5l2 2h5a2 2 0 012 2v1H3V7z
                                      M3 11h18v7a2 2 0 01-2 2H5a2 2 0 01-2-2v-7z"/>
                                    </svg>
                                    <span class="ml-[0.2rem]">Add to Collection</span>
                                </button>

                                <button id="openEditEntryModal" type="button" class="flex items-center justify-start w-full text-blue-950 py-2 rounded-sm hover:text-[#08875b]">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                         class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M15.232 5.232l3.536 3.536M4 21h4.586a1 1 0 00.707-.293l10-10a1 1 0 000-1.414L14.414 4.293a1 1 0 00-1.414 0l-10 10A1 1 0 004 14.586V19a2 2 0 002 2z"/>
                                    </svg>
                                    <span class="ml-1">Edit</span>
                                </button>

                                <form action="{{ route('doujin.destroy', ['media' => $media->id]) }}"
                                      method="POST"
                                      class="w-full"
                                      data-confirm="Delete this doujin? This will remove its chapters and pages too.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="flex items-center justify-start w-full text-blue-950 py-2 rounded-sm hover:text-red-600">
                                        <svg xmlns="http://www.w3.org/2000/svg"
                                             class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-7 0v12m4-12v12m5-12-.867 12.142A2 2 0 0114.138 21H9.862a2 2 0 01-1.995-1.858L7 7m10 0H7"/>
                                        </svg>
                                        <span class="ml-1">Delete</span>
                                    </button>
                                </form>
                        </div>
                        @endunless
                    @endauth
                </div>

                {{-- Right Column --}}
                <div class="responsive-detail-copy flex flex-col justify-start ml-8 mt-4 md:mt-2 text-gray-900 font-normal">
                    <h1 class="responsive-detail-title-desktop text-2xl font-bold text-red-600 mb-2">{{ $title }}</h1>
                    <div class="responsive-info grid grid-cols-[7rem,1fr] gap-x-3 gap-y-4 text-sm mt-2 mb-2">
                        <div>Author</div>
                        <div>
                            @if($authors->isEmpty())
                                N/A
                            @else
                                @foreach($authors as $name)
                                    <a href="{{ category_filter_url('doujins', 'author', $name) }}"
                                       class="text-blue-600 hover:underline cursor-pointer">
                                        {{ $name }}
                                    </a>@if(!$loop->last), @endif
                                @endforeach
                            @endif
                        </div>

                        <div>Publisher</div>
                        <div>
                            @if($media->doujinPublisher)
                                <a href="{{ route('category', ['category' => 'doujins', 'publisher' => $media->doujin_publisher_id]) }}" class="normal-case text-blue-600 hover:underline">
                                    {{ $media->doujinPublisher->name }}
                                </a>
                            @else
                                N/A
                            @endif
                        </div>

                        <div>Pages</div>
                        <div>{{ $pageCount }}</div>

                        <div>My Score</div>
                        <div>{{ $myScore }}</div>

                        @if($prequels->isNotEmpty())
                            <div>{{ $prequels->count() === 1 ? 'Prequel' : 'Prequels' }}</div>
                            <div>
                                @foreach($prequels as $prequel)
                                    <a href="{{ route('doujins.show', ['media' => $prequel->id]) }}" class="block text-blue-600 hover:underline">
                                        {{ $prequel->title_english ?: $prequel->slug }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        @if($sequels->isNotEmpty())
                            <div>{{ $sequels->count() === 1 ? 'Sequel' : 'Sequels' }}</div>
                            <div>
                                @foreach($sequels as $sequel)
                                    <a href="{{ route('doujins.show', ['media' => $sequel->id]) }}" class="block text-blue-600 hover:underline">
                                        {{ $sequel->title_english ?: $sequel->slug }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @if(filled($media->description))
                        <div class="mt-4 mb-2 whitespace-pre-line text-sm text-gray-900 font-normal">{{ $media->description }}</div>
                    @endif
                    @if($media->doujinTags->isNotEmpty())
                        <div class="mb-2 mt-2 font-medium" aria-label="Tags">
                            <div class="flex flex-wrap gap-2 text-xs text-gray-700">
                                @foreach($media->doujinTags->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $tag)
                                    <a href="{{ route('category', ['category' => 'doujins', 'publisher' => $media->doujin_publisher_id, 'doujin_tags' => [$tag->id]]) }}"
                                       class="inline-block bg-gray-100 px-4 py-3 rounded-sm hover:bg-gray-200 transition">
                                        {{ $tag->name }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if($pagesPaginator->isNotEmpty())
            <div class="flex justify-center mb-12 mt-8 font-medium">
                <div id="pagesGrid" class="responsive-chapter-grid chapter-grid-rtl w-[1278px] ml-[13px] grid grid-cols-4 gap-4 transition-opacity duration-500 ease-in-out">
                    @foreach($pagesPaginator as $page)
                        @php
                            $isImage = in_array(strtolower(pathinfo($page->file_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
                            $thumbnail = $isImage ? Storage::url($page->file_path) : asset('images/no-image.jpg');
                        @endphp
                        <a href="{{ route('chapters.page', ['media' => $media->id, 'chapter' => $chapterRouteParam($page->chapter), 'page' => $page->page_number]) }}"
                           class="block cursor-pointer" aria-label="Read page {{ $page->page_number }}">
                            <div class="chapter-thumb-frame shadow-lg">
                                <x-media-image :src="$thumbnail" :alt="'Page '.$page->page_number" variant="chapter" />
                                <span class="absolute inset-0 z-10 pointer-events-none"
                                      style="background: linear-gradient(to top, rgba(0, 0, 0, 0.76) 0%, rgba(0, 0, 0, 0.46) 9%, rgba(0, 0, 0, 0.22) 18%, rgba(0, 0, 0, 0.08) 28%, rgba(0, 0, 0, 0.02) 36%, rgba(0, 0, 0, 0) 46%);"></span>
                                <span class="absolute z-20 text-white text-lg font-semibold leading-none"
                                      style="right: 10px; bottom: 8px; text-shadow: 0 2px 6px rgba(0, 0, 0, 0.98), 0 1px 2px rgba(0, 0, 0, 0.95);">
                                    {{ $page->page_number }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($pagesPaginator->hasPages())
            @php
                $current = $pagesPaginator->currentPage();
                $last = $pagesPaginator->lastPage();
                $start = max(1, $current - 3);
                $end = min($last, $start + 6);
                $start = max(1, $end - 6);
            @endphp
            <nav class="doujin-pages-pagination responsive-pagination flex items-center justify-center space-x-2 mt-6 mb-6 font-semibold" aria-label="Doujin pages">
                <span class="text-gray-600 text-lg font-medium">Pages</span>
                @if($current > 1)
                    <a href="{{ $pagesPaginator->url(1) }}" class="pagination-arrow mb-1" aria-label="First page group">&laquo;</a>
                    <a href="{{ $pagesPaginator->previousPageUrl() }}" class="pagination-arrow mb-1" aria-label="Previous page group">&lsaquo;</a>
                @endif
                <div class="flex space-x-2 text-lg">
                    @for($number = $start; $number <= $end; $number++)
                        @if($number === $current)
                            <span class="pagination-btn pagination-active" aria-current="page">{{ $number }}</span>
                        @else
                            <a href="{{ $pagesPaginator->url($number) }}" class="pagination-btn non-selected-page-number">{{ $number }}</a>
                        @endif
                    @endfor
                </div>
                @if($current < $last)
                    <a href="{{ $pagesPaginator->nextPageUrl() }}" class="pagination-arrow mb-1" aria-label="Next page group">&rsaquo;</a>
                    <a href="{{ $pagesPaginator->url($last) }}" class="pagination-arrow mb-1" aria-label="Last page group">&raquo;</a>
                @endif
            </nav>
        @endif
    </div>

    @auth
        @unless($isViewer)
        <div
          id="editEntryModal"
          class="app-modal bg-black bg-opacity-50 hidden z-50 px-8"
        >
            <div class="relative bg-white p-4 text-left shadow-2xl w-[800px] max-w-full rounded-lg font-normal">
                <div class="flex justify-between items-start pb-4 pt-2 border-b ml-4 mr-4 border-gray-200">
                    <h3 class="text-lg text-gray-800">Edit Doujin</h3>
                    <button id="closeEditModal" type="button" class="text-gray-400 hover:text-gray-900" aria-label="Close Edit Modal">
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="border-b border-gray-200 mr-4 ml-4">
                    <form method="POST" action="{{ route('doujin.entry.update', ['media' => $media->id]) }}" class="space-y-4 py-4" id="editEntryForm">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="relations_present" value="1">
                        <input type="hidden" name="metadata_present" value="1">

                        @if(session('doujin_update_error'))
                            <div class="app-alert app-alert-error px-4 py-3 text-sm">
                                {{ session('doujin_update_error') }}
                            </div>
                        @endif

                        @include('media._doujin-entry-fields')
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @include('media._doujin-list-field')
                            <label class="block min-w-0">
                                <span class="mb-2 block text-red-600">Score</span>
                                <input name="user_score" type="number" min="0" max="100" step="1"
                                       value="{{ $currentScore }}" placeholder="0 - 100"
                                       class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
                            </label>
                        </div>
                    </form>
                </div>

                <div class="mb-2 px-4 pt-4 flex items-center justify-end gap-3">
                    <button id="cancelEditModal" type="button" class="px-5 py-3 rounded border border-gray-200 text-gray-700 hover:bg-gray-100 transition-colors">
                        Cancel
                    </button>
                    <button form="editEntryForm" type="submit" class="flatGreen transition-200 text-white px-5 py-3 rounded font-semibold">
                        Save Changes
                    </button>
                </div>
            </div>
        </div>
        @endunless

        <div
          id="addToCollectionModal"
          class="app-modal bg-black bg-opacity-50 hidden z-50"
        >
            <div class="relative bg-white p-4 text-left shadow-2xl w-[800px] rounded-lg">
                <div class="flex justify-between items-start pb-4 pt-2 border-b ml-4 mr-4 border-gray-200">
                    <h3 class="text-lg font-bold text-gray-800">Add to Collection</h3>
                    <button id="closeAddModal" type="button" class="text-gray-400 hover:text-gray-900" aria-label="Close Add Modal">
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="border-b border-gray-200 mr-4 ml-4">
                    <form method="POST" action="{{ route('collection.attachMedia') }}" class="space-y-4" id="attachCollectionsForm">
                        @csrf
                        <input type="hidden" name="item_type" value="{{ $normalizedTypeFromItem }}">
                        <input type="hidden" name="item_id" value="{{ $media->id }}">

                        <div id="collectionCheckboxList" class="text-gray-800">
                            @foreach($allCollections as $col)
                                <label class="flex items-center justify-between w-full space-x-2 px-4 py-[15px] rounded hover:bg-gray-100 transition-colors">
                                    <div class="flex items-center space-x-2">
                                        @if($col->is_system)
                                            <input
                                              type="checkbox"
                                              name="add_to_favorites"
                                              value="1"
                                              class="sr-only peer"
                                              {{ isset($isFavorited) && $isFavorited ? 'checked' : '' }}
                                              onchange="document.getElementById('attachCollectionsForm').submit()"
                                            />
                                        @else
                                            <input
                                              type="checkbox"
                                              name="collection_ids[]"
                                              value="{{ $col->id }}"
                                              class="sr-only peer"
                                              {{ in_array($col->id, $attachedIds, true) ? 'checked' : '' }}
                                              onchange="this.form.submit()"
                                            />
                                        @endif

                                        <span class="mr-1 inline-block h-[20px] w-[20px] rounded border border-gray-600 bg-white transition peer-checked:bg-flatRed peer-checked:border-red-600 group-hover:bg-gray-100 flex items-center justify-center">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-white hidden peer-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                            </svg>
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="4" stroke="currentColor" class="size-[14px] text-white">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                        </span>

                                        <span class="font-medium pl-1">{{ $col->name }}</span>
                                    </div>

                                    <a href="{{ route('collection.show', $col) }}" class="pr-4 text-sm text-blue-600 hover:underline font-medium">
                                        View
                                    </a>
                                </label>
                            @endforeach
                        </div>
                    </form>
                </div>

                <div class="mb-2 px-4 flex justify-center">
                    <button
                      id="openInlineCreateCollection"
                      type="button"
                      class="w-full px-6 py-[15px] hover:bg-gray-100 transition-colors rounded"
                    >
                        <span class="font-medium text-gray-800">Create New Collection</span>
                    </button>
                </div>
            </div>
        </div>

        <div
          id="createCollectionModal"
          class="app-modal bg-black bg-opacity-50 hidden z-50"
        >
            <div
                class="relative bg-white p-4 text-left shadow-2xl w-[800px] responsive-compact-dialog h-[255px] rounded-lg space-y-6 overflow-auto"
                role="dialog"
                aria-modal="true"
            >
                <div class="flex justify-between items-start pb-4 pt-2 border-b border-gray-200">
                    <h2 class="text-lg font-bold text-gray-800 pl-4">Create New Collection</h2>
                    <button
                      id="closeCreateModal"
                      type="button"
                      class="text-gray-400 hover:text-gray-900 pr-4"
                      aria-label="Close Create Modal"
                    >
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="space-y-4">
                    <form id="collectionCreateForm" class="space-y-4" method="POST" action="{{ route('collection.store') }}">
                        @csrf
                        <input type="hidden" name="attach_item_type" value="doujins">
                        <input type="hidden" name="attach_item_id" value="{{ $media->id }}">
                        <label class="block relative" for="name">
                            <span class="block mb-2 label-text text-red-600 font-medium pl-4">Collection Name</span>
                            <input
                              type="text"
                              id="name"
                              name="name"
                              class="responsive-dialog-input w-[735px] ml-4 rounded-md border border-gray-200 px-3 py-2 text-base bg-gray-100 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600 text-gray-800 font-medium"
                              required
                            />

                            @error('name')
                                <span class="app-inline-error">{{ $message }}</span>
                            @enderror
                        </label>

                        <div class="block">
                            <button type="submit" class="flatGreen transition-200 text-white px-5 py-3 rounded ml-4">
                                Create Collection
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const editModal      = document.getElementById('editEntryModal');
                const addModal       = document.getElementById('addToCollectionModal');
                const createModal    = document.getElementById('createCollectionModal');
                const openEditBtn    = document.getElementById('openEditEntryModal');
                const openAddBtn     = document.getElementById('openAddToCollection');
                const closeEditBtn   = document.getElementById('closeEditModal');
                const closeAddBtn    = document.getElementById('closeAddModal');
                const cancelEditBtn  = document.getElementById('cancelEditModal');
                const openCreateBtn  = document.getElementById('openInlineCreateCollection');
                const closeCreateBtn = document.getElementById('closeCreateModal');
                const createForm     = document.getElementById('collectionCreateForm');
                const listContainer  = document.getElementById('collectionCheckboxList');
                const doujinAuthorSelect = document.getElementById('doujinAuthorSelect');
                const doujinNewAuthor = document.getElementById('doujinNewAuthor');
                const shouldOpenEditModal = @json(session('open_edit_doujin_modal', false));

                const lockBody = () => document.body.classList.add('overflow-hidden');
                const unlockBody = () => {
                    const editHidden = !editModal || editModal.classList.contains('hidden');
                    const addHidden = !addModal || addModal.classList.contains('hidden');
                    const createHidden = !createModal || createModal.classList.contains('hidden');
                    if (editHidden && addHidden && createHidden) {
                        document.body.classList.remove('overflow-hidden');
                    }
                };

                const showEdit = () => {
                    if (!editModal) return;
                    editModal.classList.remove('hidden');
                    lockBody();
                };
                const hideEdit = () => {
                    if (!editModal) return;
                    editModal.classList.add('hidden');
                    unlockBody();
                };
                const showAdd = () => {
                    if (!addModal) return;
                    addModal.classList.remove('hidden');
                    lockBody();
                };
                const hideAdd = () => {
                    if (!addModal) return;
                    addModal.classList.add('hidden');
                    unlockBody();
                };
                const showCreate = () => {
                    if (!createModal) return;
                    createModal.classList.remove('hidden');
                    lockBody();
                };
                const hideCreate = () => {
                    if (!createModal) return;
                    createModal.classList.add('hidden');
                    unlockBody();
                };
                const syncAuthorSelection = () => {
                    if (!doujinAuthorSelect) return;
                    const addingAuthor = Boolean(doujinNewAuthor?.value.trim());
                    doujinAuthorSelect.disabled = addingAuthor;
                    doujinAuthorSelect.required = !addingAuthor;
                };
                doujinNewAuthor?.addEventListener('input', syncAuthorSelection);
                syncAuthorSelection();

                if (openEditBtn) {
                    openEditBtn.addEventListener('click', showEdit);
                }
                if (closeEditBtn && editModal) {
                    closeEditBtn.addEventListener('click', hideEdit);
                    editModal.addEventListener('click', (e) => {
                        if (e.target === editModal) hideEdit();
                    });
                    document.addEventListener('keydown', (e) => {
                        if (e.key === 'Escape' && !e.repeat && !editModal.classList.contains('hidden')) hideEdit();
                    });
                }
                if (cancelEditBtn) {
                    cancelEditBtn.addEventListener('click', hideEdit);
                }
                if (shouldOpenEditModal) {
                    showEdit();
                }

                if (openAddBtn) {
                    openAddBtn.addEventListener('click', showAdd);
                }
                if (closeAddBtn && addModal) {
                    closeAddBtn.addEventListener('click', hideAdd);
                    addModal.addEventListener('click', (e) => {
                        if (e.target === addModal) hideAdd();
                    });
                    document.addEventListener('keyup', (e) => {
                        if (e.key === 'Escape' && !addModal.classList.contains('hidden')) hideAdd();
                    });
                }

                if (openCreateBtn) {
                    openCreateBtn.addEventListener('click', () => {
                        hideAdd();
                        showCreate();
                    });
                }

                if (closeCreateBtn && createModal) {
                    closeCreateBtn.addEventListener('click', hideCreate);
                    createModal.addEventListener('click', (e) => {
                        if (e.target === createModal) hideCreate();
                    });
                    document.addEventListener('keyup', (e) => {
                        if (e.key === 'Escape' && !createModal.classList.contains('hidden')) hideCreate();
                    });
                }

                if (createForm && listContainer) {
                    createForm.addEventListener('submit', async (e) => {
                        e.preventDefault();
                        const token = document.querySelector('meta[name="csrf-token"]').content;
                        const res = await fetch(createForm.action, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                            },
                            body: new FormData(createForm),
                        });

                        if (!res.ok) {
                            const err = await res.json();
                            return window.showAppAlert(err.errors?.name?.[0] || 'Create failed');
                        }

                        const newCol = await res.json();
                        listContainer.insertAdjacentHTML('beforeend', `
                            <label class="flex items-center justify-between w-full space-x-2 px-4 py-[15px] rounded hover:bg-gray-100 transition-colors">
                                <div class="flex items-center space-x-2">
                                    <input type="checkbox" name="collection_ids[]" value="${newCol.id}" class="sr-only peer" onchange="this.form.submit()" checked />
                                    <span class="mr-1 inline-block h-[20px] w-[20px] rounded border border-gray-600 bg-white transition peer-checked:bg-flatRed peer-checked:border-red-600 group-hover:bg-gray-100 flex items-center justify-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-white hidden peer-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="4" stroke="currentColor" class="size-[14px] text-white">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </span>
                                    <span class="font-medium pl-1">${newCol.name}</span>
                                </div>
                                <a href="/collection/${newCol.id}" class="pr-4 text-sm text-blue-600 hover:underline font-medium">View</a>
                            </label>
                        `);

                        const newCheckbox = listContainer.querySelector(`input[name="collection_ids[]"][value="${newCol.id}"]`);
                        if (newCheckbox) {
                            newCheckbox.checked = true;
                        }

                        hideCreate();
                        showAdd();
                    });
                }
            });
        </script>
    @endauth
@endsection
