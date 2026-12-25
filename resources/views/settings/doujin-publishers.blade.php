@extends('layouts.app')

@section('content')
    @php
        use Illuminate\Support\Str;

        $editingId = session('edit_publisher_id');
        $oldName = is_string(old('name')) ? old('name') : '';
    @endphp

    <div class="bg-gray-100 mb-[50px] pt-[100px]">
        <div class="responsive-settings max-w-[1320px] mx-auto px-4 sm:px-6 lg:px-8 flex space-x-6 text-sm">
            @include('settings.partials.sidebar')

            <main class="responsive-settings-main min-w-0 w-3/4">
                <div class="bg-white shadow-md rounded-lg p-4 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-4">
                        <h1 class="text-2xl font-bold text-red-600">Doujin Publishers</h1>
                        <span class="font-normal text-gray-500 normal-case">
                            {{ $publishers->count() }} {{ Str::plural('publisher', $publishers->count()) }}
                        </span>
                    </div>

                    @if(session('status'))
                        <div class="app-alert app-alert-success mt-4" role="status">{{ session('status') }}</div>
                    @endif
                    @error('delete')
                        <div class="app-alert app-alert-error mt-4" role="alert">{{ $message }}</div>
                    @enderror

                    <form method="POST" action="{{ route('settings.doujin-publishers.store') }}" class="my-5">
                        @csrf
                        <label for="newPublisher" class="mb-2 block font-medium text-red-600">Publisher Name</label>
                        <div class="flex flex-col gap-3 sm:flex-row">
                            <input id="newPublisher" type="text" name="name" required maxlength="255"
                                   value="{{ $editingId ? '' : $oldName }}" placeholder="Enter a publisher name"
                                   class="min-w-0 flex-1 rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base font-normal text-gray-800 normal-case focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
                            <button type="submit" class="flatGreen rounded px-5 py-3 font-medium text-white">Add Publisher</button>
                        </div>
                        @unless($editingId)
                            @error('name') <span class="app-inline-error mt-2" role="alert">{{ $message }}</span> @enderror
                        @endunless
                    </form>

                    <ul class="divide-y divide-gray-200 border-t border-gray-200 text-gray-800 normal-case">
                        @forelse($publishers as $publisher)
                            @php
                                $editing = $editingId === $publisher->id;
                                $doujins = number_format($publisher->doujins_count).' '.Str::plural('doujin', $publisher->doujins_count);
                                $tags = number_format($publisher->tags_count).' '.Str::plural('tag', $publisher->tags_count);
                                $warning = 'Delete “'.$publisher->name.'”?';
                                if ($publisher->doujins_count) {
                                    $warning .= ' This will clear the publisher on '.$doujins.'. The doujins and their pages will stay in your library.';
                                }
                                if ($publisher->tags_count) {
                                    $warning .= ' This will permanently delete '.$tags.' belonging to this publisher.';
                                }
                            @endphp
                            <li class="py-4" data-publisher-row>
                                <div data-publisher-summary @if($editing) hidden @endif>
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                        <div class="min-w-0">
                                            <h2 class="break-words text-base font-medium">{{ $publisher->name }}</h2>
                                            <div class="mt-1 flex flex-wrap gap-x-3 font-normal text-gray-500">
                                                <a class="hover:text-red-600 hover:underline"
                                                   href="{{ route('category', ['category' => 'doujins', 'publisher' => $publisher->id]) }}">{{ $doujins }}</a>
                                                <span>{{ $tags }}</span>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-4 font-medium">
                                            <button type="button" class="py-2 text-blue-600 hover:underline" data-edit-publisher
                                                    aria-label="Edit {{ $publisher->name }}">Edit</button>
                                            <form method="POST" action="{{ route('settings.doujin-publishers.destroy', $publisher) }}"
                                                  data-confirm="{{ $warning }}">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="confirm_publisher_id" value="{{ $publisher->id }}">
                                                <button type="submit" class="py-2 text-red-600 hover:underline"
                                                        aria-label="Delete {{ $publisher->name }}">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('settings.doujin-publishers.update', $publisher) }}"
                                      data-publisher-editor @unless($editing) hidden @endunless>
                                    @csrf
                                    @method('PUT')
                                    <div class="flex flex-col gap-3 sm:flex-row">
                                        <input name="name" type="text" required maxlength="255" aria-label="Rename {{ $publisher->name }}"
                                               value="{{ $editing ? $oldName : $publisher->name }}" @if($editing) autofocus @endif
                                               class="min-w-0 flex-1 rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-base font-normal text-gray-800 normal-case focus:outline-none focus:ring-[0.2rem] focus:ring-red-600">
                                        <div class="flex items-center gap-4">
                                            <button type="submit" class="flatGreen rounded px-5 py-3 font-medium text-white">Save Changes</button>
                                            <button type="button" class="py-2 font-medium text-gray-600 hover:underline" data-cancel-publisher>Cancel</button>
                                        </div>
                                    </div>
                                    @if($editing)
                                        @error('name') <span class="app-inline-error mt-2" role="alert">{{ $message }}</span> @enderror
                                    @endif
                                </form>
                            </li>
                        @empty
                            <li class="py-8 text-center font-normal text-gray-500">No publishers yet.</li>
                        @endforelse
                    </ul>
                </div>
            </main>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-publisher-row]').forEach(row => {
            const summary = row.querySelector('[data-publisher-summary]');
            const editor = row.querySelector('[data-publisher-editor]');
            const edit = row.querySelector('[data-edit-publisher]');
            const input = editor.elements.namedItem('name');

            edit.addEventListener('click', () => {
                summary.hidden = true;
                editor.hidden = false;
                input.focus();
                input.select();
            });

            function cancelEdit() {
                input.value = summary.querySelector('h2').textContent;
                editor.querySelector('[role="alert"]')?.remove();
                editor.hidden = true;
                summary.hidden = false;
                edit.focus();
            }

            row.querySelector('[data-cancel-publisher]').addEventListener('click', cancelEdit);
            editor.addEventListener('keydown', event => {
                if (event.key === 'Escape') cancelEdit();
            });
        });
    </script>
@endpush
