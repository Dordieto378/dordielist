@if(count($media) > 0)
    <div id="contentContainer" class="responsive-media-grid responsive-category-grid w-[1050px] grid grid-cols-4 gap-y-2 transition-opacity duration-500 ease-in-out">
        @foreach($media as $card)
            @php
                $url   = $card['url']   ?? '#';
                $cover = $card['cover'] ?? asset('images/default.jpg');
                $title = $card['title'] ?? 'No Title';
            @endphp

            <div class="block group">
                <a href="{{ $url }}" class="block">
                    <div class="thumb-wrapper thumb-portrait relative responsive-cover w-[242px] h-[339px] rounded-lg overflow-hidden shadow-lg">
                        {{-- Cover --}}
                        <x-media-image :src="$cover" alt="Cover" variant="category" />
                    </div>
                </a>

                <div class="mt-2">
                    <p class="responsive-media-title text-red-600 font-bold" title="{{ $title }}">
                        {{ $title }}
                    </p>
                </div>
            </div>
        @endforeach
    </div>
@else
    <p class="text-center text-gray-500 mt-4 font-medium">No results.</p>
@endif
