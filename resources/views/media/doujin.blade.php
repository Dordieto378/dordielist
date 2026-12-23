@extends('layouts.app')

@section('content')
    @php
        use App\Models\Collection;
        use App\Models\CollectionItem;
        use App\Models\Favorite;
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

        $releaseDate = $media->released ?? 'N/A';
        $averageScore = $media->average ? $media->average.'%' : 'N/A';
        $myScore = 'N/A';

        $status = $media->status ?? 'N/A';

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
        $isAdmin = optional(auth()->user()?->role)->role === 'Admin';
        $contentUploadRoute = route('chapters.upload', ['media' => $media->id]);
        $contentUploadChunkRoute = route('chapters.upload.chunk', ['media' => $media->id]);
        $contentUploadCompleteRoute = route('chapters.upload.complete', ['media' => $media->id]);
        $contentResetRoute = route('chapters.reset', ['media' => $media->id]);
        $contentUploadTitle = 'Upload Chapters';
        $contentResetLabel = 'Reset Chapters';
        $contentResetConfirm = 'Remove all uploaded chapters for this doujin?';
        $isViewer = optional(auth()->user()?->role)->role === 'Viewer';

    @endphp

    <div class="responsive-detail-page flex flex-col items-center py-[8.5rem]">
        <div class="responsive-detail-panel w-[1280px] h-auto bg-white shadow-sm rounded-md p-6 ml-[0.5rem]">
            <div class="responsive-detail-columns flex flex-col md:flex-row">
                <h1 class="responsive-detail-title-mobile text-2xl font-bold text-red-600 mb-2">{{ $title }}</h1>
                {{-- Left Column --}}
                <div class="responsive-detail-sidebar flex flex-col items-center">
                    <div class="thumb-wrapper thumb-portrait relative w-[325px] h-[450px] overflow-hidden rounded">
                        <img
                            src="{{ $coverUrl ?? asset('images/no-image.jpg') }}"
                            alt="Cover Image"
                            class="thumb-img w-full h-full">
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

                                @if($isAdmin)
                                    <button id="openMediaContentUploadModal" type="button" class="flex items-center justify-start w-full text-blue-950 py-2 rounded-sm hover:text-[#08875b]">
                                        <svg xmlns="http://www.w3.org/2000/svg"
                                             class="ml-[1.4rem] h-[1.1rem] w-[1.1rem] mr-[0.5rem] mb-[0.1rem]"
                                             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M12 5v14m-7-7h14" />
                                        </svg>
                                        <span class="ml-1">Upload Chapter(s)</span>
                                    </button>
                                @endif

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
                                <a href="{{ route('category', ['category' => 'doujins', 'publisher' => $media->doujin_publisher_id]) }}" class="text-blue-600 hover:underline">
                                    {{ $media->doujinPublisher->name }}
                                </a>
                            @else
                                N/A
                            @endif
                        </div>

                        <div>Pages</div>
                        <div>{{ $pageCount }}</div>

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
                                <img src="{{ $thumbnail }}" alt="Page {{ $page->page_number }}" class="chapter-thumb-img" loading="lazy" decoding="async">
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

                        <label class="block">
                            <span class="block mb-2 text-red-600">Title</span>
                            <input type="text" name="title_english" value="{{ $currentTitleEnglish ?? '' }}" required maxlength="255"
                                   class="w-full rounded-md border border-gray-200 px-3 py-2 text-base bg-gray-100 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600 text-gray-800" />
                        </label>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <label class="block">
                                <span class="block mb-2 text-red-600">Author</span>
                                <select id="doujinAuthorSelect" name="author"
                                        {{ filled($currentNewAuthor) ? 'disabled' : 'required' }}
                                        class="w-full rounded-md border border-gray-200 px-3 py-2 text-base bg-gray-100 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600 text-gray-800 disabled:opacity-50">
                                    <option value="" disabled {{ $currentAuthor ? '' : 'selected' }}>Select author</option>
                                    @foreach($authorOptions as $authorName)
                                        <option value="{{ $authorName }}" {{ ($currentAuthor ?? '') === $authorName ? 'selected' : '' }}>{{ $authorName }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="block mb-2 text-red-600">New Author</span>
                                <input id="doujinNewAuthor" type="text" name="new_author" value="{{ $currentNewAuthor }}" maxlength="255"
                                       placeholder="Add a new author"
                                       class="w-full rounded-md border border-gray-200 px-3 py-2 text-base bg-gray-100 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600 text-gray-800" />
                            </label>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <label class="block min-w-0">
                                <span class="block mb-2 text-red-600">Publisher</span>
                                <select id="doujinPublisherSelect" name="publisher_id" class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-600">
                                    <option value="">Not set</option>
                                    @foreach($doujinPublishers as $publisher)
                                        <option value="{{ $publisher->id }}" {{ (string) $currentPublisherId === (string) $publisher->id ? 'selected' : '' }}>{{ $publisher->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @include('media._doujin-tags', ['mode' => 'edit', 'publisherInputId' => 'doujinPublisherSelect', 'inputName' => 'tags', 'publisherSelected' => filled($currentPublisherId), 'selectedTags' => $selectedEditTags, 'tagOptions' => $doujinTagOptions])
                        </div>
                        <label class="block">
                            <span class="block mb-2 text-red-600">Description</span>
                            <textarea name="description" rows="4" maxlength="10000" class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-600">{{ $currentDescription }}</textarea>
                        </label>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @include('media._doujin-relation-picker', ['name' => 'prequels', 'label' => 'Prequels', 'selectedIds' => $currentPrequels, 'options' => $doujinOptions])
                            @include('media._doujin-relation-picker', ['name' => 'sequels', 'label' => 'Sequels', 'selectedIds' => $currentSequels, 'options' => $doujinOptions])
                        </div>
                        <script type="application/json" data-doujin-relation-options>@json($doujinOptions)</script>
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

        @if($isAdmin)
            <div
              id="mediaContentUploadModal"
              class="app-modal bg-black bg-opacity-50 hidden z-50"
            >
                <div class="relative bg-white p-4 text-left shadow-2xl w-[800px] rounded-lg">
                    <div class="flex justify-between items-start pb-4 pt-2 border-b ml-4 mr-4 border-gray-200">
                        <h3 class="text-lg font-bold text-gray-800">{{ $contentUploadTitle }}</h3>
                        <button id="closeMediaContentUploadModal" type="button" class="text-gray-400 hover:text-gray-900" aria-label="Close Upload Modal">
                            <span class="sr-only">Close</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="border-b border-gray-200 mr-4 ml-4">
                        <form method="POST" action="{{ $contentUploadRoute }}" enctype="multipart/form-data" class="space-y-4 py-4" id="mediaContentUploadForm">
                            @csrf
                            <input type="hidden" name="replace_existing" id="mediaContentReplaceExisting" value="0">

                            <div id="mediaContentUploadError" class="app-alert app-alert-error px-4 py-3 text-sm {{ session('media_content_upload_error') ? '' : 'hidden' }}">
                                <span id="mediaContentUploadErrorText">{{ session('media_content_upload_error') }}</span>
                            </div>

                            <div>
                                <span class="block mb-2 text-red-600 font-medium">ZIP File</span>
                                <input
                                  id="mediaContentArchiveInput"
                                  type="file"
                                  name="archive"
                                  accept=".zip"
                                  class="sr-only"
                                />
                                <label
                                  for="mediaContentArchiveInput"
                                  class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 font-medium focus-within:ring-[0.2rem] focus-within:ring-red-600"
                                >
                                    <span
                                      id="mediaContentArchiveName"
                                      class="min-w-0 flex-1 truncate text-gray-500"
                                      data-placeholder="No ZIP selected"
                                    >
                                        No ZIP selected
                                    </span>
                                    <span class="flatGreen shrink-0 rounded-[0.19rem] px-3 py-2 text-sm font-medium text-white">
                                        Select ZIP
                                    </span>
                                </label>
                            </div>
                        </form>
                    </div>

                    <div class="mb-2 px-4 pt-4 flex items-center justify-between gap-3">
                        <form method="POST" action="{{ $contentResetRoute }}" data-confirm="{{ $contentResetConfirm }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded bg-red-600 px-5 py-3 text-white transition-colors hover:bg-red-700">
                                {{ $contentResetLabel }}
                            </button>
                        </form>

                        <div class="flex items-center gap-3">
                            <button id="cancelMediaContentUploadModal" type="button" class="px-5 py-3 rounded border border-gray-200 text-gray-700 font-medium hover:bg-gray-100 transition-colors">
                                Cancel
                            </button>
                            <button id="submitMediaContentUploadBtn" form="mediaContentUploadForm" type="submit" class="flatGreen transition-200 text-white px-5 py-3 rounded" data-default-label="Upload ZIP" data-replace-label="Replace Existing">
                                Upload ZIP
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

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
                const uploadModal    = document.getElementById('mediaContentUploadModal');
                const openEditBtn    = document.getElementById('openEditEntryModal');
                const openAddBtn     = document.getElementById('openAddToCollection');
                const openUploadBtn  = document.getElementById('openMediaContentUploadModal');
                const closeEditBtn   = document.getElementById('closeEditModal');
                const closeAddBtn    = document.getElementById('closeAddModal');
                const closeUploadBtn = document.getElementById('closeMediaContentUploadModal');
                const cancelEditBtn  = document.getElementById('cancelEditModal');
                const cancelUploadBtn = document.getElementById('cancelMediaContentUploadModal');
                const openCreateBtn  = document.getElementById('openInlineCreateCollection');
                const closeCreateBtn = document.getElementById('closeCreateModal');
                const createForm     = document.getElementById('collectionCreateForm');
                const listContainer  = document.getElementById('collectionCheckboxList');
                const mediaContentUploadForm = document.getElementById('mediaContentUploadForm');
                const archiveInput   = document.getElementById('mediaContentArchiveInput');
                const archiveName    = document.getElementById('mediaContentArchiveName');
                const uploadError    = document.getElementById('mediaContentUploadError');
                const uploadErrorText = document.getElementById('mediaContentUploadErrorText');
                const replaceExistingInput = document.getElementById('mediaContentReplaceExisting');
                const submitUploadBtn = document.getElementById('submitMediaContentUploadBtn');
                const uploadChunkRoute = @json($contentUploadChunkRoute);
                const uploadCompleteRoute = @json($contentUploadCompleteRoute);
                const uploadChunkSizeBytes = 8 * 1024 * 1024;
                let currentUploadSession = null;
                const doujinAuthorSelect = document.getElementById('doujinAuthorSelect');
                const doujinNewAuthor = document.getElementById('doujinNewAuthor');
                const shouldOpenEditModal = @json(session('open_edit_doujin_modal', false));
                const shouldOpenUploadModal = @json(session('open_media_content_upload_modal', false));

                const lockBody = () => document.body.classList.add('overflow-hidden');
                const unlockBody = () => {
                    const editHidden = !editModal || editModal.classList.contains('hidden');
                    const addHidden = !addModal || addModal.classList.contains('hidden');
                    const createHidden = !createModal || createModal.classList.contains('hidden');
                    const uploadHidden = !uploadModal || uploadModal.classList.contains('hidden');
                    if (editHidden && addHidden && createHidden && uploadHidden) {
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
                const showUpload = () => {
                    if (!uploadModal) return;
                    uploadModal.classList.remove('hidden');
                    lockBody();
                };
                const hideUpload = () => {
                    if (!uploadModal) return;
                    uploadModal.classList.add('hidden');
                    resetUploadState();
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
                const syncArchiveName = () => {
                    if (!archiveInput || !archiveName) return;
                    const selectedFile = archiveInput.files?.[0];
                    const placeholder = archiveName.dataset.placeholder ?? 'No ZIP selected';
                    archiveName.textContent = selectedFile ? selectedFile.name : placeholder;
                    archiveName.classList.toggle('text-gray-500', !selectedFile);
                    archiveName.classList.toggle('text-gray-800', Boolean(selectedFile));
                };
                const setUploadBusy = (isBusy, label = null) => {
                    if (!submitUploadBtn) return;
                    submitUploadBtn.disabled = isBusy;
                    submitUploadBtn.classList.toggle('opacity-60', isBusy);
                    submitUploadBtn.classList.toggle('cursor-not-allowed', isBusy);
                    if (isBusy && label) {
                        submitUploadBtn.textContent = label;
                    } else if (!isBusy) {
                        setReplaceMode(replaceExistingInput?.value === '1');
                    }
                };
                const setReplaceMode = (canReplace) => {
                    if (replaceExistingInput) {
                        replaceExistingInput.value = canReplace ? '1' : '0';
                    }
                    if (!submitUploadBtn) return;

                    submitUploadBtn.textContent = canReplace
                        ? (submitUploadBtn.dataset.replaceLabel || 'Replace Existing')
                        : (submitUploadBtn.dataset.defaultLabel || 'Upload ZIP');

                    submitUploadBtn.classList.toggle('flatGreen', !canReplace);
                    submitUploadBtn.classList.toggle('bg-red-600', canReplace);
                    submitUploadBtn.classList.toggle('hover:bg-red-700', canReplace);
                };
                const setUploadError = (message, canReplace = false) => {
                    if (uploadErrorText) {
                        uploadErrorText.textContent = message;
                    }
                    if (uploadError) {
                        uploadError.classList.remove('hidden');
                    }
                    setReplaceMode(canReplace);
                };
                const clearUploadError = () => {
                    if (uploadErrorText) {
                        uploadErrorText.textContent = '';
                    }
                    if (uploadError) {
                        uploadError.classList.add('hidden');
                    }
                };
                const resetUploadState = (keepError = false) => {
                    setUploadBusy(false);
                    setReplaceMode(false);
                    currentUploadSession = null;
                    if (!keepError) {
                        clearUploadError();
                    }
                };
                const createUploadId = () => {
                    const fallback = `${Date.now()}-${Math.random().toString(36).slice(2)}`;
                    const value = window.crypto?.randomUUID ? window.crypto.randomUUID() : fallback;
                    return value.replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 80);
                };
                const uploadFileKey = (file) => [file.name, file.size, file.lastModified].join(':');
                const parseUploadResponse = async (response) => {
                    let payload = {};
                    try {
                        payload = await response.json();
                    } catch (err) {
                        payload = {};
                    }

                    if (!response.ok) {
                        throw {
                            message: payload.message || 'Upload failed.',
                            canReplace: Boolean(payload.can_replace),
                        };
                    }

                    return payload;
                };
                const uploadChunks = async (file, session, token) => {
                    for (let chunkIndex = 0; chunkIndex < session.totalChunks; chunkIndex++) {
                        const start = chunkIndex * uploadChunkSizeBytes;
                        const end = Math.min(file.size, start + uploadChunkSizeBytes);
                        const chunk = file.slice(start, end);
                        const formData = new FormData();
                        formData.append('upload_id', session.uploadId);
                        formData.append('chunk_index', String(chunkIndex));
                        formData.append('total_chunks', String(session.totalChunks));
                        formData.append('archive_chunk', chunk, `${file.name}.part${chunkIndex}`);

                        const res = await fetch(uploadChunkRoute, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                            },
                            body: formData,
                        });

                        await parseUploadResponse(res);

                        const percent = Math.max(1, Math.min(99, Math.round(((chunkIndex + 1) / session.totalChunks) * 100)));
                        setUploadBusy(true, `Uploading ${percent}%`);
                    }
                };
                const completeUpload = async (session, file, token) => {
                    const formData = new FormData();
                    formData.append('upload_id', session.uploadId);
                    formData.append('total_chunks', String(session.totalChunks));
                    formData.append('original_name', file.name);
                    formData.append('replace_existing', replaceExistingInput?.value === '1' ? '1' : '0');

                    const res = await fetch(uploadCompleteRoute, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                        },
                        body: formData,
                    });

                    return parseUploadResponse(res);
                };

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
                if (openUploadBtn) {
                    openUploadBtn.addEventListener('click', () => {
                        resetUploadState();
                        showUpload();
                    });
                }
                if (closeUploadBtn && uploadModal) {
                    closeUploadBtn.addEventListener('click', hideUpload);
                    uploadModal.addEventListener('click', (e) => {
                        if (e.target === uploadModal) hideUpload();
                    });
                    document.addEventListener('keyup', (e) => {
                        if (e.key === 'Escape' && !uploadModal.classList.contains('hidden')) hideUpload();
                    });
                }
                if (cancelUploadBtn) {
                    cancelUploadBtn.addEventListener('click', hideUpload);
                }
                if (archiveInput) {
                    syncArchiveName();
                    archiveInput.addEventListener('change', () => {
                        syncArchiveName();
                        resetUploadState();
                    });
                }
                if (shouldOpenUploadModal) {
                    resetUploadState(true);
                    showUpload();
                    syncArchiveName();
                }
                if (mediaContentUploadForm) {
                    mediaContentUploadForm.addEventListener('submit', async (e) => {
                        e.preventDefault();

                        if (!archiveInput?.files?.length) {
                            setUploadError('Upload a ZIP archive.');
                            showUpload();
                            return;
                        }

                        const token = document.querySelector('meta[name="csrf-token"]')?.content;
                        const selectedFile = archiveInput.files[0];
                        const fileKey = uploadFileKey(selectedFile);
                        const canReuseUpload = currentUploadSession
                            && currentUploadSession.fileKey === fileKey;
                        setUploadBusy(true, submitUploadBtn?.dataset.defaultLabel || 'Upload ZIP');

                        try {
                            if (!canReuseUpload) {
                                currentUploadSession = {
                                    uploadId: createUploadId(),
                                    totalChunks: Math.max(1, Math.ceil(selectedFile.size / uploadChunkSizeBytes)),
                                    fileKey,
                                };
                                await uploadChunks(selectedFile, currentUploadSession, token);
                            }

                            await completeUpload(currentUploadSession, selectedFile, token);
                            currentUploadSession = null;
                            window.location.reload();
                            return;
                        } catch (err) {
                            const canReplace = Boolean(err?.canReplace);
                            const message = canReplace
                                ? `${err?.message || 'This number already exists.'} Click Replace Existing to overwrite it, or Cancel to keep the current one.`
                                : (err?.message || 'Upload failed.');

                            if (!canReplace) {
                                currentUploadSession = null;
                            }
                            setUploadError(message, canReplace);
                            showUpload();
                        } finally {
                            setUploadBusy(false);
                        }
                    });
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
