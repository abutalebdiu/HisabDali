{{-- M33.05 Assets whose depreciation cannot go on by itself, and what to do. Needs $waiting (Runs::waiting). Added by hand (batch 25). --}}
@if ($waiting['changed'] !== [] || $waiting['closed'] !== [])
    <div class="card mb-3 space-y-2 border-amber-200 bg-amber-50 text-sm" role="status">
        @foreach (['changed' => $waiting['changed'], 'closed' => array_column($waiting['closed'], 'book')] as $why => $stuck)
            @if ($stuck !== [])<div><p>{{ __('depreciation.stuck.'.$why) }}</p><ul class="list-disc ps-5">@foreach ($stuck as $b)<li><a href="{{ route('panel.depreciation.books.show', $b) }}" class="hover:underline">{{ $b->asset->label() }}</a></li>@endforeach</ul></div>@endif
        @endforeach
    </div>
@endif
