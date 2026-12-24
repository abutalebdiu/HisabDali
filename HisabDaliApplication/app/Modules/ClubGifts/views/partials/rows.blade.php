{{-- M51.02 A list of gifts. Needs $rows (pages, with voucher.party). Added by hand (batch 31). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; @endphp
<ul class="card divide-y divide-gray-100 !p-0 text-sm">
    @foreach ($rows as $g)
        <li><a href="{{ route('panel.club_gifts.show', $g) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $g->voucher->party?->name }}</span><span class="block text-gray-600">{{ Fmt::date($g->voucher->voucher_date->toDateString()) }} · {{ $g->kindLabel() }}@if ($g->foreign_country) · {{ $g->foreign_country }}@endif</span></span>
            <span class="shrink-0 text-right"><span @class(['block text-base font-semibold', 'line-through text-gray-500' => ! $g->counts()])>{{ Money::show((int) $g->voucher->total_paisa) }}</span>@unless ($g->counts())<span class="block text-xs text-red-700">{{ __('club_gifts.taken_back') }}</span>@endunless</span></a></li>
    @endforeach
</ul>
<div class="mt-3">{{ $rows->links() }}</div>
