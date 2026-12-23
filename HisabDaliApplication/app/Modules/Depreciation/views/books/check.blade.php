{{-- M33.05 What the entry would do, before it is written. Needs $asset, $plan (Books::plan), $fields, $ahead, $period, $names, $party. Added by hand (batch 25). --}}
@php
    use App\Modules\Depreciation\Models\AssetBook; use App\Modules\Depreciation\Support\Books; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $term = $plan['term'];
@endphp
<x-layouts.panel :title="__('depreciation.check.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.check.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $asset->label() }}</p>
    <div class="max-w-3xl space-y-4">
        <section class="card text-sm">
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div><dt class="text-xs text-gray-500">{{ __('depreciation.fields.cost') }}</dt><dd class="font-semibold">{{ Money::show($plan['cost']) }}</dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('depreciation.check.lost_before') }}</dt><dd class="font-semibold">{{ Money::show($plan['opening']) }}@if ($plan['worked_out'] && $plan['opening'] > 0)<span class="block text-xs font-normal text-gray-500">{{ __('depreciation.check.worked_out') }}</span>@endif</dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('depreciation.register.columns.value') }}</dt><dd class="font-semibold">{{ Money::show($plan['cost'] - $plan['opening']) }}</dd></div>
                <div class="col-span-2"><dt class="text-xs text-gray-500">{{ __('depreciation.fields.rule') }}</dt><dd class="font-medium">{{ Books::rule($term) }}</dd></div>
                @if ($term->wears())<div><dt class="text-xs text-gray-500">{{ __('depreciation.check.from') }}</dt><dd class="font-medium">{{ Display::date($term->effective_on) }}</dd></div>@endif
            </dl>
        </section>
        <section class="card text-sm" aria-labelledby="books-title">
            <h2 id="books-title" class="font-semibold">{{ __('depreciation.check.books') }}</h2>
            @if ($plan['lines'] === [])<p class="mt-1 text-gray-600">{{ __('depreciation.check.nothing') }}</p>
            @else
                <p class="mt-1 text-gray-600">{{ __('depreciation.check.day', ['date' => Display::date(CarbonImmutable::parse($plan['day']))]) }}</p>
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($plan['lines'] as $l)<li class="flex justify-between gap-3 py-1.5"><span>{{ $names[$l['account_id'] ?? $l['code']] ?? __('depreciation.accounts.'.$l['code']) }}@if ($l['party_id'] && $party) ({{ $party->name }})@endif <span class="text-xs text-gray-500">{{ __('vouchers.sides.'.$l['side']) }}@if ($plan['way'] === AssetBook::UNTAGGED && isset($l['account_id'])), {{ __('depreciation.check.'.($l['asset'] ? 'with_name' : 'without_name')) }}@endif</span></span><span class="whitespace-nowrap font-medium">{{ Money::show($l['paisa']) }}</span></li>@endforeach</ul>
            @endif
        </section>
        @if ($term->wears())
            <section class="card" aria-labelledby="ahead-title"><h2 id="ahead-title" class="mb-2 font-semibold">{{ __('depreciation.check.ahead') }}</h2>@include('depreciation::partials.plan_rows')
                <p class="mt-2 text-xs text-gray-500">{{ __('depreciation.days_rule') }} {{ __('depreciation.check.post_'.$period) }}</p></section>
        @endif
        <form method="POST" action="{{ route('panel.depreciation.books.store', $asset) }}" class="card space-y-3">@csrf
            @foreach ($fields as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" class="mt-1" required><span>{{ __($term->wears() ? 'depreciation.check.agree' : 'depreciation.check.agree_cost') }}</span></label>
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('depreciation.check.write') }}</button><a href="{{ route('panel.depreciation.books.create', $asset) }}" class="btn-secondary">{{ __('depreciation.check.again') }}</a></div>
        </form>
    </div>
</x-layouts.panel>
