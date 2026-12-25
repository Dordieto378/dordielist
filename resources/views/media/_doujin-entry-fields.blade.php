<label class="block">
    <span class="mb-2 block text-red-600">Title</span>
    <input type="text" name="title_english" value="{{ $currentTitleEnglish ?? '' }}" required maxlength="255"
           class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
</label>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <label class="block min-w-0">
        <span class="mb-2 block text-red-600">Author</span>
        <select id="doujinAuthorSelect" name="author" @disabled(filled($currentNewAuthor)) @required(blank($currentNewAuthor))
                class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600 disabled:opacity-50">
            <option value="" disabled @selected(!$currentAuthor)>Select author</option>
            @foreach($authorOptions as $authorName)
                <option value="{{ $authorName }}" @selected(($currentAuthor ?? '') === $authorName)>{{ $authorName }}</option>
            @endforeach
        </select>
    </label>
    <label class="block min-w-0">
        <span class="mb-2 block text-red-600">New Author</span>
        <input id="doujinNewAuthor" type="text" name="new_author" value="{{ $currentNewAuthor }}" maxlength="255" placeholder="Add a new author"
               class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
    </label>
</div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <label class="block min-w-0">
        <span class="mb-2 block text-red-600">Publisher</span>
        <select id="doujinPublisherSelect" name="publisher_id"
                class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 normal-case focus:outline-none focus:ring-2 focus:ring-red-600">
            <option value="">Not set</option>
            @foreach($doujinPublishers as $publisher)
                <option value="{{ $publisher->id }}" @selected((string) $currentPublisherId === (string) $publisher->id)>{{ $publisher->name }}</option>
            @endforeach
        </select>
    </label>
    @include('media._doujin-tags', ['mode' => 'edit', 'publisherInputId' => 'doujinPublisherSelect', 'inputName' => 'tags', 'publisherSelected' => filled($currentPublisherId), 'selectedTags' => $selectedEditTags, 'tagOptions' => $doujinTagOptions])
</div>
<label class="block">
    <span class="mb-2 block text-red-600">Description</span>
    <textarea name="description" rows="4" maxlength="10000"
              class="w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-600">{{ $currentDescription }}</textarea>
</label>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    @include('media._doujin-relation-picker', ['name' => 'prequels', 'label' => 'Prequels', 'selectedIds' => $currentPrequels, 'options' => $doujinOptions])
    @include('media._doujin-relation-picker', ['name' => 'sequels', 'label' => 'Sequels', 'selectedIds' => $currentSequels, 'options' => $doujinOptions])
</div>
<script type="application/json" data-doujin-relation-options>@json($doujinOptions)</script>
