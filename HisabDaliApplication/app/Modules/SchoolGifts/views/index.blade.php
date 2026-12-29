{{-- M73.05 What is given to a school or madrasa: big buttons, this month, the list. Needs what SchoolGiftController::index() gives. Added by hand (batch 43). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\SchoolGifts\Models\SchoolGift; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('school_gifts.'.$k, $v);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @allowed('education.school.gift.record')
        <div class="mb-4 grid max-w-3xl gap-3 sm:grid-cols-2"><a href="{{ route('panel.school_gifts.create') }}" class="btn-primary justify-center !py-4 text-base">{{ $w('actions.gift') }}</a><a href="{{ route('panel.school_gifts.things.create') }}" class="btn-secondary justify-center !py-4 text-base">{{ $w('actions.thing') }}</a></div>
    @endallowed
    @include('school_gifts::partials.nav', ['at' => 'index'])
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('this_month', ['month' => Fmt::month($today->format('Y-m'))]) }}: {{ Money::show(array_sum($month)) }}</h2>
        <dl class="mt-2 grid grid-cols-3 gap-3 text-sm">@foreach ($month as $key => $paisa)<div><dt class="text-gray-600">{{ $w('kinds.'.$key) }}</dt><dd class="text-base font-medium">{{ Fmt::money($paisa) }}</dd></div>@endforeach</dl></section>
    <form method="GET" action="{{ route('panel.school_gifts.index') }}" class="mb-3 flex max-w-3xl flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" class="input min-w-0 flex-1" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}">
        <select name="kind" class="input !w-auto" aria-label="{{ $w('fields.kind') }}"><option value="">{{ $w('all_kinds') }}</option>@foreach (SchoolGift::KINDS as $one)<option value="{{ $one }}" @selected($kind === $one)>{{ $w('kinds.'.$one) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' || $kind !== '' ? __('ui.no_match') : $w('none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $g) @php $v = $g->voucher; @endphp
            <li><a href="{{ route('panel.school_gifts.show', $g) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $v->party?->name }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), $g->kindLabel(), $v->fund_id ? ($names[$v->fund_id] ?? null) : null])) }}</span></span>
                <span class="shrink-0 text-right"><span @class(['block text-base font-semibold', 'line-through text-gray-500' => ! $g->counts()])>{{ Money::show((int) $v->total_paisa) }}</span>@unless ($g->counts())<span class="block text-xs text-red-700">{{ $w('taken_back') }}</span>@endunless</span></a></li>
        @endforeach</ul>
        <div class="mt-3 max-w-3xl">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
