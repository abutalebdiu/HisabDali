{{-- M48.02 On the page of a donor or member: what came this year, the last gifts, the subscription. Private: include it under community.mosque.donation.view only. Needs $party. Added by hand (batch 30). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\DonationReport; use App\Modules\MosqueDonations\Support\Donations; use App\Modules\MosqueDonations\Support\DonationSettings; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mosque_donations.donor.'.$k, $v); $business = CurrentBusiness::get(); $year = substr(DonationSettings::today(), 0, 4);
    $last = Donations::of($party, 5); $sub = Subscriptions::one($business, $party); $given = DonationReport::givenBy($business, $party, $year.'-01-01', DonationSettings::today());
@endphp
<section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('title') }}</h2>
    <p class="mt-2 text-sm">{{ $w('year', ['year' => Display::digits($year)]) }}: <strong>{{ Fmt::money($given) }}</strong></p>
    @if ($sub)<p class="mt-1 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.show', $party) }}" class="underline">{{ Subscriptions::rate($sub['now'] ?? $sub['plans']->last()) }}</a> · {{ Subscriptions::until($sub) }}</p>
    @else @allowed('community.mosque.donation.manage')<p class="mt-1 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.create', ['party' => $party->getKey()]) }}" class="underline">{{ $w('start_sub') }}</a></p>@endallowed @endif
    @if ($last->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ $w('none') }}</p>
    @else<h3 class="mt-3 text-sm font-medium">{{ $w('last') }}</h3><ul class="mt-1 space-y-1 text-sm">@foreach ($last as $d)<li class="flex justify-between gap-3"><a href="{{ route('panel.mosque_donations.show', $d) }}" class="underline">{{ Fmt::date($d->voucher->voucher_date->toDateString()) }} · {{ $d->kindLabel() }}</a><span @class(['line-through text-gray-500' => ! $d->counts()])>{{ Money::show((int) $d->voucher->total_paisa) }}</span></li>@endforeach</ul>@endif
    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@allowed('community.mosque.donation.record')<a href="{{ route('panel.mosque_donations.create', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ __('mosque_donations.actions.gift') }}</a>@endallowed @if ($last->isNotEmpty())<a href="{{ route('panel.mosque_donations.statement', $party) }}" class="self-center underline">{{ $w('statement') }}</a>@endif</p>
</section>
