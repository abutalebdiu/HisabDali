{{-- M49.01 The register of shares. Needs $found, $fifth, $export. Added by hand (batch 30). --}}
@php use App\Modules\CoopMembers\Support\MemberList; use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); @endphp
<x-layouts.panel :title="$w('shares.register')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('shares.register') }}</h1>
    @include('coop_members::partials.nav', ['at' => 'shares'])
    @if ($found['rows'] === [])<p class="card text-gray-600">{{ $w('shares.none') }}</p>
    @else
        <p class="mb-3 text-gray-700">{{ $w('shares.total', ['n' => Display::number($found['count'])]) }} · {{ $w('shares.paid') }} {{ Money::show($found['paisa']) }}</p>
        @foreach ($fifth as $row)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('shares.fifth', ['name' => $row['party']->name]) }}</p>@endforeach
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($found['rows'] as $row)
            @php $line = MemberList::line($row); @endphp
            <li><a href="{{ route('panel.coop_members.show', $row['party']) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span><span class="block font-medium text-emerald-800">{{ $row['number'] ? $line['number'].'. ' : '' }}{{ $line['name'] }}</span><span class="text-gray-600">{{ $w('shares.paid') }} {{ $line['paid'] }}@if ($row['due'] > 0) · <span class="text-amber-800">{{ $w('shares.due') }} {{ $line['due'] }}</span>@endif</span></span>
                <span class="shrink-0 text-right"><span class="block font-semibold">{{ $w('shares_n', ['n' => $line['shares']]) }}</span><span class="text-xs text-gray-600">{{ $line['part'] }}</span></span></a></li>
        @endforeach</ul>
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm"><a href="{{ route('panel.coop_members.shares', ['print' => 1]) }}" class="underline">{{ __('community_people.actions.print') }}</a>@if ($export)<a href="{{ route('panel.coop_members.shares', ['export' => 'xlsx']) }}" class="underline">{{ __('community_people.actions.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
