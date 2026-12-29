{{-- M73.02, M74.02 Who has paid months that are still to come. Needs $rows. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\FlatCharges\Support\Rates as Months; @endphp
<x-layouts.panel :title="$w('edu_fees.ahead.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('edu_fees.ahead.title') }}</h1>
    @include('edu_fees::partials.nav')
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('edu_fees.ahead.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $r)<li><a href="{{ $to('fees.student', $r->student) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $who($r->student) }}</strong><span class="block text-gray-600">{{ $r->student->plain() }} · {{ $w('edu_fees.ahead.until', ['month' => Months::month($r->until)]) }}</span></span><strong class="shrink-0 tabular-nums">{{ SheetList::sum($r->paisa) }}</strong></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
