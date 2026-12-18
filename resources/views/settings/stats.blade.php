@extends('layouts.app')

@section('content')
  <div class="bg-gray-100 mb-[50px] pt-[100px]">
    <div class="responsive-settings max-w-[1320px] mx-auto px-4 sm:px-6 lg:px-8 flex space-x-6 text-sm">
      @include('settings.partials.sidebar')

      <main class="responsive-settings-main min-w-0 w-3/4">
        <div class="bg-white shadow-md rounded-lg p-4 sm:p-8">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-4">
            <h1 class="text-2xl font-bold text-red-600">Stats</h1>
            <span class="font-normal text-gray-500 normal-case">{{ number_format($totalItems) }} items total</span>
          </div>

          <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach($categories as $type => $category)
              <section class="min-w-0 rounded-lg border border-gray-200 p-4" aria-labelledby="stats-{{ $type }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h2 id="stats-{{ $type }}" class="text-lg font-bold text-red-600">
                    <a href="{{ route('category', ['category' => $category['slug']]) }}" class="hover:underline">{{ $category['label'] }}</a>
                  </h2>
                  <span class="text-gray-500 font-normal normal-case">{{ number_format($category['total']) }} total</span>
                </div>
                @include('settings.partials.content-totals', ['totals' => $category['content'], 'itemCount' => $category['total']])

                <table class="mt-3 w-full text-gray-800">
                  <caption class="sr-only">{{ $category['label'] }} items by list</caption>
                  <thead class="sr-only">
                    <tr><th scope="col">List</th><th scope="col">Items</th></tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100">
                    @foreach($category['lists'] as $list)
                      <tr>
                        <th scope="row" class="py-2 pr-4 text-left align-top font-normal">
                          @if($list['filter'])
                            @php
                              $listParams = ['category' => $category['slug']];
                              if ($type === 'vn') {
                                  $listParams['list_filter'] = strtolower($list['filter']);
                              } else {
                                  $listParams['listFilter'] = $list['filter'];
                              }
                            @endphp
                            <a href="{{ route('category', $listParams) }}" class="hover:text-red-600 hover:underline">{{ $list['label'] }}</a>
                          @else
                            {{ $list['label'] }}
                          @endif
                          @include('settings.partials.content-totals', ['totals' => $list['content'], 'itemCount' => $list['count']])
                        </th>
                        <td class="py-2 text-right align-top font-normal tabular-nums">{{ number_format($list['count']) }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </section>
            @endforeach
          </div>

          <p class="mt-4 text-xs font-normal text-gray-500 normal-case">Content totals include known counts only. Unlisted items have no assigned list.</p>
        </div>
      </main>
    </div>
  </div>
@endsection
