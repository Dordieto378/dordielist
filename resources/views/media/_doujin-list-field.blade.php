<label class="block min-w-0">
    <span class="mb-2 block text-red-600">List</span>
    <select name="list_status" required
            class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
        @foreach(\App\Models\Media::READING_LIST_OPTIONS as $value => $label)
            <option value="{{ $value }}" @selected($currentList === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
