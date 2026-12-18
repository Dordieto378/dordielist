@if($totals)
  <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs font-normal text-gray-500 normal-case" data-stats-content>
    @foreach($totals as $unit => $metric)
      <span>{{ $metric['known'] || $itemCount === 0 ? number_format($metric['total']) : 'Unknown' }} {{ $unit }}</span>
    @endforeach
  </div>
@endif
