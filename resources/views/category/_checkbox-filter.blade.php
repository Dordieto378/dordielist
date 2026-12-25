<div class="mt-4" data-checkbox-filter>
    <ul class="space-y-2">
        @foreach($filterOptions as $value => $label)
            <li class="group">
                <label class="flex items-center font-boldness py-2 text-sm font cursor-pointer">
                    <input type="checkbox" name="{{ $filterName }}" value="{{ $value }}" class="sr-only peer"
                        @checked($selectedFilter === $value)>
                    <span class="mr-1 inline-block h-4 w-4 rounded border border-gray-300 bg-gray-50 transition
                        peer-checked:bg-red-600 peer-checked:border-red-600 group-hover:bg-gray-100 flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-white hidden peer-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-6">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                    </span>
                    <span @class(['text-gray-900 ml-3', 'normal-case' => $filterName === 'doujin_tag_filter'])>{{ $label }}</span>
                </label>
            </li>
        @endforeach
    </ul>
</div>
