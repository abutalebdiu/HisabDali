{{-- M74.04 One teacher: owed, this month so far, rates, slips, money given (/panel/coaching_pay/teachers/{teacher}). Needs what EduPayController::teacher gives. Added by hand (batch 44). --}}
@php use App\Modules\EduPay\Support\PayText; use App\Modules\EduPay\Support\Reckon; use App\Modules\EduPay\Support\Slips; use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = (string) $teacher->getKey(); @endphp
<x-layouts.panel :title="$teacher->name()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coaching_pay.index') }}" class="btn-link !px-0">← {{ __('edu_pay.title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $teacher->name() }}</h1>@if ($teacher->subject)<p class="text-gray-700">{{ $teacher->subject }}</p>@endif @unless ($teacher->isActive())<p class="text-sm text-gray-600">{{ __('edu_pay.left') }}</p>@endunless</div>
        @if ($balance['owed'] > 0 && $manage)<a href="{{ route('panel.coaching_pay.give', ['teacher' => $id]) }}" class="btn-primary !py-3">{{ __('edu_pay.buttons.give') }}</a>@endif
    </div>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <dl class="mb-2 grid max-w-3xl grid-cols-3 gap-2 text-sm">
        @foreach (['earned', 'paid', 'owed'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ __('edu_pay.figures.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::show($balance[$k]) }}</dd></div>@endforeach
    </dl>
    @if ($balance['books'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('edu_pay.books_more', ['sum' => Money::show($balance['books'] - $balance['owed'])]) }}</p>@elseif ($balance['earned'] - $balance['paid'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('edu_pay.books_less') }}</p>@endif

    <section id="now" class="card mb-4 mt-3 max-w-3xl"><div class="flex justify-between gap-3"><h2 class="font-semibold">{{ __('edu_pay.now_title', ['month' => Reckon::name($month)]) }}</h2><span class="font-semibold tabular-nums">{{ Money::show($now['sum']) }}</span></div>
        @include('edu_pay::partials.open', ['row' => $now])
        @if ($now['lines'] !== [])@include('edu_pay::partials.lines', ['lines' => $now['lines']])@elseif ($now['open'] === [] && ! $now['hr'])<p class="mt-1 text-sm text-gray-600">{{ __('edu_pay.now_none') }}</p>@endif
        @if ($manage && ! $now['hr'])<p class="mt-2 text-sm"><a href="{{ route('panel.coaching_pay.month', ['month' => $month, 'teacher' => $id]) }}" class="btn-link !px-0">{{ __('edu_pay.buttons.reckon', ['month' => Reckon::name($month)]) }}</a></p>@endif
    </section>

    <section id="rates" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('edu_pay_rates.title') }}</h2>
        @if ($rates->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('edu_pay.rates.none_yet') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rates as $r)@include('edu_pay::edu_pay_rates._row', ['r' => $r, 'word' => $states[(string) $r->getKey()], 'named' => false])@endforeach</ul>@endif
        @if ($manage)<p class="mt-2"><a href="{{ route('panel.coaching_pay.rates.create', ['teacher' => $id]) }}" class="btn-secondary">+ {{ __('edu_pay.buttons.rate') }}</a></p>@endif
    </section>

    <section id="slips" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('edu_pay.slips.title') }}</h2>
        @if ($slips->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('edu_pay.slips.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($slips as $s)<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Reckon::name($s->month) }}</span>
            @foreach (PayText::lines($s) as $l)<span class="block text-gray-600">{{ $l['name'] }}: {{ $l['many'] }} × {{ Money::show($l['rate']) }}</span>@endforeach
            @if ($s->more_paisa)<span class="block text-gray-600">+ {{ Slips::why('more', $s->more_why) }}: {{ Money::show($s->more_paisa) }}</span>@endif
            @if ($s->less_paisa)<span class="block text-gray-600">− {{ Slips::why('less', $s->less_why) }}: {{ Money::show($s->less_paisa) }}</span>@endif
            @if ($s->stands())<a href="{{ route('panel.coaching_pay.slip', $s) }}" class="btn-link !px-0">{{ __('edu_pay.buttons.slip') }}</a>@else<span class="block text-red-700">{{ __('edu_pay.undone') }}</span>@endif</span>
            <span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $s->stands()])>{{ Money::show($s->total_paisa) }}</span></div>
            @if ($mayUndo && $s->stands())@include('edu_pay::partials.undo', ['action' => route('panel.coaching_pay.slip.undo', $s), 'title' => __('edu_pay.buttons.undo_slip'), 'id' => $s->getKey()])@endif</li>@endforeach</ul>
        <p class="mt-2 text-sm"><a href="{{ route('panel.coaching_pay.report', ['teacher' => $id]) }}" class="btn-link !px-0">{{ __('edu_pay.buttons.year') }}</a></p>@endif
    </section>

    <section id="paid" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('edu_pay.payments.title') }}</h2>
        @if ($payments->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('edu_pay.payments.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($payments as $p)@include('edu_pay::partials.payment', ['p' => $p, 'named' => false])@endforeach</ul>@endif
    </section>
</x-layouts.panel>
