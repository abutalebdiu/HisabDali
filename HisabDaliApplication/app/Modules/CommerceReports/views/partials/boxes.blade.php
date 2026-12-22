{{-- M23.05 The sums above a report: @include('commerce_reports::partials.boxes', ['boxes' => [key => text]]). Added by hand (batch 16). --}}
<dl class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">
    @foreach ($boxes as $k => $v)
        <div class="card !p-3">
            <dt class="text-xs text-gray-500">{{ __('commerce_reports.boxes.'.$k) }}</dt>
            <dd class="text-lg font-semibold break-words">{{ $v }}</dd>
        </div>
    @endforeach
</dl>
