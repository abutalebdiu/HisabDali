{{-- M83.04 Medicine given back to companies: what waits for an answer, what is settled. Needs what MedReturnController::index gives; $waits is null when costs may not be seen. Written by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $more = array_filter(['company' => $company]); @endphp
<x-layouts.panel :title="__('med_returns.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('med_returns.title') }}</h1>
        @if ($mayWrite)<a href="{{ route('panel.med_returns.create', $more) }}" class="btn-primary">+ {{ __('med_returns.new') }}</a>@endif
    </div>
    @include('feed_goods::partials.nav', ['at' => 'returns'])
    <p class="mb-3 text-sm text-gray-600">{{ __('med_returns.intro') }}</p>
    <nav class="mb-3 grid grid-cols-3 gap-2 text-sm" aria-label="{{ __('med_returns.title') }}">
        @foreach (__('med_returns.tabs') as $key => $label)<a href="{{ route('panel.med_returns.index', ['tab' => $key] + $more) }}" @if ($key === $tab) aria-current="page" @endif @class(['rounded-xl border px-2 py-2 text-center', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $tab, 'border-gray-200 bg-white text-gray-700' => $key !== $tab])>{{ $label }}</a>@endforeach
    </nav>
    @if (count($companies) > 1)
        <form method="GET" action="{{ route('panel.med_returns.index') }}" class="mb-3 flex gap-2" role="search"><input type="hidden" name="tab" value="{{ $tab }}">
            <select name="company" class="input min-w-0 flex-1 sm:max-w-72" aria-label="{{ __('med_returns.fields.party_id') }}"><option value="">{{ __('med_returns.all_companies') }}</option>@foreach ($companies as $id => $name)<option value="{{ $id }}" @selected($company === $id)>{{ $name }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('med_returns.show') }}</button></form>
    @endif
    @if ($tab === 'waiting' && $waits)
        <section class="card mb-3 text-sm"><p class="flex justify-between gap-3 font-semibold"><span>{{ __('med_returns.waits_cost') }}</span><span>{{ Money::show(array_sum($waits)) }}</span></p>
            @if (count($waits) > 1)<ul class="mt-1">@foreach ($waits as $id => $sum)<li class="flex justify-between gap-3 text-gray-700"><span>{{ $companies[$id] ?? '' }}</span><span>{{ Money::show($sum) }}</span></li>@endforeach</ul>@endif</section>
    @endif
    @if ($papers->isEmpty())
        <p class="card text-gray-600">{{ __('med_returns.none.'.$tab) }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($papers as $paper)
                @php $f = $figures[(string) $paper->id]; $days = (int) $paper->given_on->diffInDays(CarbonImmutable::parse($today), false); @endphp
                <li><a href="{{ route('panel.med_returns.show', $paper) }}" class="card block space-y-1 text-sm">
                    <span class="flex items-start justify-between gap-3"><span class="font-semibold">{{ $paper->party->name }}</span><span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-800' => in_array($f['state'], ['waiting', 'part'], true), 'bg-emerald-50 text-emerald-700' => $f['state'] === 'done', 'bg-gray-100 text-gray-600' => $f['state'] === 'undone'])>{{ __('med_returns.states.'.$f['state']) }}</span></span>
                    <span class="block text-gray-700">{{ __('med_returns.paper_no', ['no' => Display::number($paper->number)]) }} · {{ Display::date($paper->given_on) }} · {{ __('med_returns.things', ['n' => Display::number($paper->lines->count())]) }}</span>
                    @if (in_array($f['state'], ['waiting', 'part'], true))<span @class(['block', 'font-medium text-amber-800' => $days >= 30, 'text-gray-600' => $days < 30])>{{ $days > 0 ? __('med_returns.days', ['n' => Display::number($days)]) : __('med_returns.today') }}@if ($f['state'] === 'part') · {{ __('med_returns.left_things', ['n' => Display::number($f['waits'])]) }}@endif</span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $papers->links() }}</div>
    @endif
    <p class="mt-4 text-sm text-gray-600">{{ __('med_returns.fresh') }} @allowed('core.purchase.purchase.view')<a href="{{ route('panel.purchases.index') }}" class="btn-link !p-0">{{ __('med_returns.to_purchases') }}</a>@endallowed</p>
</x-layouts.panel>
