{{-- M48.03 One person: owed, pay with its history, months, money given (/panel/mosque_pay/people/{staff}). Needs what PayStaffController::show gives. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\Ledger\Support\Money; use App\Modules\MosquePay\Support\MosquePay; use App\Support\Access\Access; use App\Support\Display; $change = $own && $manage; $gone = ! $staff->isThere(); @endphp
<x-layouts.panel :title="$staff->name()">
    <p class="mb-2 text-sm"><a href="{{ PayHouses::route('index') }}" class="btn-link !px-0">← {{ PayHouses::say('title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $staff->name() }}</h1>
            <p class="text-gray-700">{{ implode(' · ', array_filter([$staff->postLabel(), $staff->placeName()])) }}@if ($staff->pay_day) · {{ PayHouses::say('on_day', ['n' => MosquePay::n($staff->pay_day)]) }}@endif</p>
            <p class="text-sm text-gray-600">@foreach ($staff->times() as [$from, $until]){{ $until ? PayHouses::say('there', ['from' => Display::date(\Illuminate\Support\Carbon::parse($from)), 'until' => Display::date(\Illuminate\Support\Carbon::parse($until))]) : PayHouses::say('since', ['from' => Display::date(\Illuminate\Support\Carbon::parse($from))]) }}@unless ($loop->last)<br>@endunless @endforeach</p>
            @if ($manage && $staff->party?->mobile)<p class="text-sm"><a href="tel:{{ $staff->party->mobile }}" class="btn-link !px-0">{{ Display::digits($staff->party->mobile) }}</a></p>@endif
            @if ($staff->note)<p class="text-sm text-gray-600">{{ $staff->note }}</p>@endif</div>
        @if ($balance['owed'] > 0 && $manage)<a href="{{ PayHouses::route('pay', ['person' => $staff->getKey()]) }}" class="btn-primary">{{ PayHouses::say('buttons.pay') }}</a>@endif
    </div>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <dl class="mb-2 grid max-w-3xl grid-cols-3 gap-2 text-sm">
        @foreach (['earned', 'paid', 'owed'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ PayHouses::say('figures.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::show($balance[$k]) }}</dd></div>@endforeach
    </dl>
    @if ($balance['books'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ PayHouses::say('books_more', ['sum' => Money::show($balance['books'] - $balance['owed'])]) }}</p>@elseif ($balance['earned'] - $balance['paid'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ PayHouses::say('books_less') }}</p>@endif

    <section id="rate" class="card mb-4 mt-3 max-w-3xl"><h2 class="font-semibold">{{ PayHouses::say('rates.title') }}</h2>
        @if ($staff->rates->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ PayHouses::say('no_rate') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($staff->rates->reverse() as $r)<li class="flex justify-between gap-3 py-2"><span>{{ PayHouses::say('rates.from', ['date' => Display::date($r->from_on)]) }}</span><span class="font-semibold tabular-nums">{{ Money::show($r->monthly_paisa) }}</span></li>@endforeach</ul>@endif
        @if ($change && ! $gone)
            <details class="mt-2 border-t border-gray-100 pt-3" @if ($errors->hasAny(['monthly', 'rate_from']) || $staff->rates->isEmpty()) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ PayHouses::say('buttons.rate') }}</summary>
                <form method="POST" action="{{ PayHouses::route('person.rate', $staff) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                    <x-form.number name="monthly" :label="PayHouses::say('fields.monthly')" required />
                    <x-form.date name="rate_from" :label="PayHouses::say('fields.rate_from')" :value="substr($today, 0, 8).'01'" :help="PayHouses::say('rates.help')" required />
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ PayHouses::say('buttons.keep') }}</button></div>
                </form></details>
        @endif
    </section>

    <section id="months" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ PayHouses::say('months.title') }}</h2>
        @if ($wages->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ PayHouses::say('months.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($wages as $w)<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><a href="{{ PayHouses::route('sheet', ['month' => $w->month]) }}" class="font-medium hover:underline">{{ MosquePay::month($w->month) }}</a>
            @if ($w->isPart())<span class="block text-gray-600">{{ PayHouses::say('days', ['n' => MosquePay::n($w->days), 'of' => MosquePay::n($w->of_days)]) }}</span>@endif
            @if ($w->add_paisa)<span class="block text-gray-600">+ {{ $w->add_words }}: {{ Money::show($w->add_paisa) }}</span>@endif
            @if ($w->less_paisa)<span class="block text-gray-600">− {{ $w->less_words }}: {{ Money::show($w->less_paisa) }}</span>@endif
            @unless ($w->stands())<span class="block text-red-700">{{ PayHouses::say('undone') }}</span>@endunless</span>
            <span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $w->stands()])>{{ Money::show($w->total_paisa) }}</span></li>@endforeach</ul>
        <p class="mt-2 text-sm"><a href="{{ PayHouses::route('report', ['person' => $staff->getKey()]) }}" class="btn-link !px-0">{{ PayHouses::say('buttons.year') }}</a></p>@endif
    </section>

    <section id="paid" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ PayHouses::say('payments.title') }}</h2>
        @if ($payments->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ PayHouses::say('payments.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($payments as $p)<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><a href="{{ PayHouses::route('payment', $p->run_id) }}" class="font-medium hover:underline">{{ Display::date($p->run->paid_on) }}</a><span class="block text-gray-600">{{ implode(' · ', array_filter([$p->run->account?->label(), $p->run->fund?->label(), $p->run->reference, $p->run->note])) }}</span>
            @if ($p->stands())<a href="{{ PayHouses::route('slip', $p) }}" class="btn-link !px-0">{{ PayHouses::say('buttons.slip') }}</a>@else<span class="block text-red-700">{{ PayHouses::say('undone') }}</span>@endif</span>
            <span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></div>
            @if ($mayUndo && $p->stands())@include('mosque_pay::partials.undo', ['action' => PayHouses::route('slip.undo', $p), 'title' => PayHouses::say('buttons.undo_pay'), 'id' => $p->getKey()])@endif</li>@endforeach</ul>@endif
    </section>

    @if ($change)
        <details id="change" class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'post', 'post_words', 'from', 'pay_day', 'note'])) open @endif><summary class="cursor-pointer font-semibold">{{ PayHouses::say('people.change') }}</summary>
            <form method="POST" action="{{ PayHouses::route('person.update', $staff) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')
                @include('mosque_pay::partials.person_form', ['s' => $staff])
                <x-form.text name="note" :label="PayHouses::say('fields.note')" :value="$staff->note" maxlength="200" />
                <button type="submit" class="btn-primary">{{ PayHouses::say('buttons.keep') }}</button>
            </form></details>
        <details id="leave" class="card mb-4 max-w-3xl" @if ($errors->hasAny(['until', 'back'])) open @endif><summary class="cursor-pointer font-semibold">{{ PayHouses::say('people.'.($staff->until_on ? 'back' : 'leave')) }}</summary>
            @if ($staff->until_on)
                <form method="POST" action="{{ PayHouses::route('person.back', $staff) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="back" :label="PayHouses::say('fields.back')" :value="$today" required /><button type="submit" class="btn-primary">{{ PayHouses::say('buttons.back') }}</button></form>
            @else
                <form method="POST" action="{{ PayHouses::route('person.leave', $staff) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="until" :label="PayHouses::say('fields.until')" :value="$today" :help="PayHouses::say('people.leave_help')" required /><button type="submit" class="btn-primary">{{ PayHouses::say('buttons.leave') }}</button></form>
            @endif</details>
    @endif
</x-layouts.panel>
