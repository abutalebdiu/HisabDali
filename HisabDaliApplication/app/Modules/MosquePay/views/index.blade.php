{{-- M48.03 Who the mosque pays, what they are owed, months still to be written (/panel/mosque_pay). Needs what PayStaffController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\Ledger\Support\Money; use App\Modules\MosquePay\Support\MosquePay; $none = $here->isEmpty() && $left->isEmpty(); $adding = $errors->hasAny(['name', 'mobile', 'post', 'post_words', 'from', 'pay_day', 'note', 'monthly', 'rate_from', 'same']); @endphp
<x-layouts.panel :title="PayHouses::say('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ PayHouses::say('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ PayHouses::say('intro') }}</p>
    @include('mosque_pay::partials.nav', ['at' => 'index'])
    @unless ($own)@include('mosque_pay::partials.hr')@endunless

    @if ($manage && ($months !== [] || $total > 0))
        <div class="mb-4 flex max-w-3xl flex-col gap-2 sm:flex-row sm:flex-wrap">
            @foreach ($months as $m)<a href="{{ PayHouses::route('sheet', ['month' => $m]) }}" @class(['justify-center py-3', $loop->first ? 'btn-primary' : 'btn-secondary'])>{{ PayHouses::say('buttons.write_month', ['month' => MosquePay::month($m)]) }}</a>@endforeach
            @if ($total > 0)<a href="{{ PayHouses::route('pay') }}" @class(['justify-center py-3', $months === [] ? 'btn-primary' : 'btn-secondary'])>{{ PayHouses::say('buttons.pay') }}</a>@endif
        </div>
    @endif
    @unless ($none)<div class="card mb-4 max-w-3xl !p-3"><p class="text-sm text-gray-600">{{ PayHouses::say('owed_all') }}</p><p class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</p></div>@endunless

    @foreach (['here' => $here, 'left' => $left] as $group => $people) @if ($people->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ PayHouses::say('people.'.$group) }}</h2>
        <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $s) @php $o = $balances[(string) $s->getKey()]['owed']; $rate = $s->rates->last(fn ($r) => $r->from_on->toDateString() <= $today); @endphp
                <li><a href="{{ PayHouses::route('person', $s) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ $s->name() }}</span><span class="text-sm text-gray-600">{{ implode(' · ', array_filter([$s->postLabel(), $s->placeName(), $group === 'here' && $rate ? PayHouses::say('per_month', ['sum' => Money::show($rate->monthly_paisa)]) : null, $group === 'here' && $s->pay_day ? PayHouses::say('on_day', ['n' => MosquePay::n($s->pay_day)]) : null])) }}</span>
                        @if ($group === 'here' && $s->rates->isEmpty() && $own)<span class="block text-sm text-amber-800">{{ PayHouses::say('no_rate') }}</span>@endif</span>
                    <span class="shrink-0 text-right text-sm">@if ($o > 0)<span class="block text-xs text-gray-600">{{ PayHouses::say('owed') }}</span><span class="font-semibold tabular-nums">{{ Money::show($o) }}</span>@else<span class="text-gray-500">{{ PayHouses::say('nothing_owed') }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
    @endif @endforeach
    @if ($none)<p class="card mb-4 max-w-3xl text-gray-600">{{ PayHouses::say('people.none') }}</p>@endif

    @if ($own && $manage)
        <details id="add" class="card mb-4 max-w-3xl" @if ($adding || $none) open @endif><summary class="cursor-pointer font-semibold">+ {{ PayHouses::say('buttons.add_person') }}</summary>
            <form method="POST" action="{{ PayHouses::route('person.store') }}" class="mt-3 space-y-3" novalidate>@csrf
                @include('mosque_pay::partials.person_form', ['s' => null])
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.number name="monthly" :label="PayHouses::say('fields.monthly')" />
                    <x-form.date name="rate_from" :label="PayHouses::say('fields.rate_from')" :value="$monthStart" :help="PayHouses::say('people.rate_help')" />
                    <x-form.text name="note" :label="PayHouses::say('fields.note')" maxlength="200" />
                </div>
                @error('same')<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="same" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ PayHouses::say('people.same') }}</label></div>@enderror
                <button type="submit" class="btn-primary">{{ PayHouses::say('buttons.add') }}</button>
            </form>
        </details>
        @if ($hint)<p class="max-w-3xl text-xs text-gray-600">{{ PayHouses::say('grades') }}</p>@endif
    @endif
</x-layouts.panel>
