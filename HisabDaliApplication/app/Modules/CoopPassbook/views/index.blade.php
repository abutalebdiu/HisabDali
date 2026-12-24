{{-- M49.04 Every member with savings, shares and loan. Needs $people, $words, $sums, $loans. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_passbook.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p></div>
        @if (Access::allows('community.association.passbook.sms'))<a href="{{ route('panel.coop_passbook.sms') }}" class="btn-secondary">{{ $w('sms.title') }}</a>@endif</div>
    @include('coop_members::partials.nav', ['at' => 'passbook'])
    <form method="GET" action="{{ route('panel.coop_passbook.index') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ __('community_people.search.member') }}" aria-label="{{ __('community_people.search.member') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($people->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : __('community_people.none.member') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($people as $party)
            @php $s = $sums[(string) $party->getKey()]; @endphp
            <li><a href="{{ route('panel.coop_passbook.show', $party) }}" class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1 px-4 py-3 hover:bg-gray-50"><span class="text-base font-medium text-emerald-800">{{ $party->member_number ? Display::number($party->member_number).'. ' : '' }}{{ $party->name }}</span>
                <span class="flex flex-wrap gap-x-4 tabular-nums text-gray-700"><span>{{ $w('saving') }} <strong>{{ Money::show($s['saving']) }}</strong></span>@if ($s['share'] !== 0)<span>{{ $w('share') }} <strong>{{ Money::show($s['share']) }}</strong></span>@endif @if ($s['loan'] !== 0)<span class="text-amber-800">{{ $w('loan') }} <strong>{{ Money::show($s['loan']) }}</strong></span>@endif</span></a></li>
        @endforeach</ul>
        <div class="mt-3">{{ $people->links() }}</div>
    @endif
    @unless ($loans)<p class="help mt-3">{{ $w('no_loans') }}</p>@endunless
</x-layouts.panel>
