{{-- M48.02 Donations of a mosque: three big buttons, this month, and the list. Needs $rows, $words, $kind, $month, $today, $funds. Added by hand (batch 30). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Funds\Support\Funds; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Models\MosqueDonation; use App\Modules\MosqueDonations\Support\DonationList; use App\Support\Access\CurrentBusiness;
    $w = fn (string $k, array $v = []) => __('mosque_donations.'.$k, $v); $names = $funds ? Funds::options(CurrentBusiness::get()) : [];
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @allowed('community.mosque.donation.record')
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <a href="{{ route('panel.mosque_donations.create') }}" class="btn-primary justify-center !py-4 text-base">{{ $w('actions.gift') }}</a>
            <a href="{{ route('panel.mosque_donations.box') }}" class="btn-primary justify-center !py-4 text-base">{{ $w('actions.box') }}</a>
            <a href="{{ route('panel.mosque_donations.subscriptions.sheet') }}" class="btn-primary justify-center !py-4 text-base">{{ $w('actions.sheet') }}</a>
        </div>
    @endallowed
    @include('mosque_donations::partials.nav', ['at' => 'index'])
    <section class="card mb-4"><h2 class="font-semibold">{{ $w('this_month', ['month' => Fmt::month($today->format('Y-m'))]) }}: {{ Money::show(array_sum($month)) }}</h2>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach ($month as $key => $paisa)<div><dt class="text-gray-600">{{ $w('figures.'.$key) }}</dt><dd class="text-base font-medium">{{ Fmt::money($paisa) }}</dd></div>@endforeach</dl></section>
    <form method="GET" action="{{ route('panel.mosque_donations.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" class="input min-w-0 flex-1 sm:max-w-xs" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}">
        <select name="kind" class="input !w-auto" aria-label="{{ $w('fields.kind') }}"><option value="">{{ $w('all_kinds') }}</option>@foreach (array_keys(MosqueDonation::ACCOUNTS) as $one)<option value="{{ $one }}" @selected($kind === $one)>{{ $w('kinds.'.$one) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $words !== '' || $kind !== '' ? __('ui.no_match') : $w('none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($rows as $d)
                <li><a href="{{ route('panel.mosque_donations.show', $d) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $d->kind === 'box' ? $d->box : $d->voucher->party?->name }}</span>
                        <span class="block text-gray-600">{{ Fmt::date($d->voucher->voucher_date->toDateString()) }} · {{ $d->kindLabel() }}@if ($d->voucher->fund_id && isset($names[$d->voucher->fund_id])) · {{ $names[$d->voucher->fund_id] }}@endif</span></span>
                    <span class="shrink-0 text-right"><span @class(['block text-base font-semibold', 'line-through text-gray-500' => ! $d->counts()])>{{ Money::show((int) $d->voucher->total_paisa) }}</span>@unless ($d->counts())<span class="block text-xs text-red-700">{{ $w('taken_back') }}</span>@endunless</span></a></li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
