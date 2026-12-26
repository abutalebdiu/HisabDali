{{-- M58.05 The milk of one round, a big field for each customer with his usual litres in it. Works without javascript; with it the sum moves. Needs what RoundSheet::of gives, $typed, $before, $after, $sees, $manages, $maySell. Added by hand (batch 36). --}}
@php
    use App\Modules\MilkRounds\Models\MilkRoundDay; use App\Support\Display; use Carbon\CarbonImmutable;
    $l = fn ($v) => __('dairy_milk.litre', ['n' => Display::quantity($v)]); [$rests, $takes] = collect($rows)->partition(fn ($r) => $r['rests']); $kept = $round?->wait === MilkRoundDay::KEPT; $fixed = $billed && $round?->wait !== null;
    $over = $to_give !== null && $written && $given[$time] > ($round?->wait === MilkRoundDay::MIXED ? $milk : $to_give) + 0.005; $with = ['typed' => $typed, 'manages' => $manages, 'sees' => $sees, 'may' => $may, 'written' => $written, 'time' => $time];
    $restOpen = $rests->keys()->contains(fn ($id) => $errors->has('milk.'.$id) || $errors->has('price.'.$id));
@endphp
<x-layouts.panel :title="__('milk_rounds.title')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('milk_rounds.title') }}</h1>
    @include('milk_rounds::partials.nav', ['at' => 'rounds'])
    <nav class="mb-3 flex items-center gap-2" aria-label="{{ __('dairy_milk.day') }}"><a class="btn-secondary" href="{{ route('panel.milk_rounds.index', ['day' => $before, 'time' => $time]) }}" aria-label="{{ __('dairy_milk.prev') }}">←</a><span class="min-w-28 text-center font-semibold">{{ Display::date(CarbonImmutable::parse($day)) }}</span>@if ($after)<a class="btn-secondary" href="{{ route('panel.milk_rounds.index', ['day' => $after, 'time' => $time]) }}" aria-label="{{ __('dairy_milk.next') }}">→</a>@endif</nav>
    <nav class="mb-4 grid max-w-xl grid-cols-2 gap-2" aria-label="{{ __('dairy_milk.fields.time') }}">
        @foreach (['morning', 'evening'] as $t)<a href="{{ route('panel.milk_rounds.index', ['day' => $day, 'time' => $t]) }}" @if ($t === $time) aria-current="true" @endif @class(['rounded-xl border px-3 py-3 text-center', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $t === $time, 'border-gray-200 bg-white' => $t !== $time])><span class="block text-lg font-semibold">{{ __('dairy_milk.times.'.$t) }}</span><span class="block text-sm">{{ __('milk_rounds.given', ['n' => Display::quantity($given[$t])]) }}</span></a>@endforeach
    </nav>
    @if ($rows === [])
        <div class="card max-w-xl text-gray-600"><p>{{ __($customers === 0 ? 'milk_rounds.none' : 'milk_rounds.none_today') }}</p>@if ($manages)<p class="mt-2"><a class="btn-secondary" href="{{ route('panel.milk_customers.create') }}">{{ __('milk_customers.add') }}</a></p>@endif</div>
    @else
        @if (! $may)<p class="card mb-3 max-w-xl text-sm text-gray-600">{{ __('milk_rounds.old') }}</p>@endif
        <form method="POST" action="{{ route('panel.milk_rounds.save') }}" class="max-w-xl space-y-4" novalidate data-round>@csrf
            <input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="time" value="{{ $time }}">
            @foreach (['day', 'time', 'milk', 'form'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <section class="card !py-3 text-sm" aria-label="{{ __('milk_rounds.sums.label') }}">
                <dl>
                    <div class="flex justify-between py-1"><dt>{{ __('milk_rounds.sums.milk') }}</dt><dd class="font-medium">{{ $milk === null ? __('dairy_milk.card.open') : $l($milk) }}</dd></div>
                    @if ($waiting !== [] && $milk !== null && $round?->wait !== MilkRoundDay::MIXED)<div class="flex justify-between py-1 text-red-700"><dt>{{ __('milk_rounds.sums.apart') }}</dt><dd class="font-medium">{{ $l($apart) }}</dd></div><div class="flex justify-between py-1"><dt>{{ __('milk_rounds.sums.to_give') }}</dt><dd class="font-medium">{{ $l(max(0, $to_give)) }}</dd></div>@endif
                    <div class="flex items-baseline justify-between py-1"><dt>{{ __($written ? 'milk_rounds.sums.given' : 'milk_rounds.sums.will') }}</dt><dd class="text-2xl font-semibold"><span data-sum aria-live="polite">{{ Display::quantity($written ? $given[$time] : collect($rows)->sum('start')) }}</span> {{ __('dairy_milk.litre_word') }}</dd></div>
                    @if ($to_give !== null && $written && ! $over)<div class="flex justify-between py-1"><dt>{{ __('milk_rounds.sums.left') }}</dt><dd class="font-medium">{{ $l(round(($round?->wait === MilkRoundDay::MIXED ? $milk : $to_give) - $given[$time], 2)) }}</dd></div>@endif
                </dl>
                @if ($over)<p class="mt-1 text-amber-800">{{ __('milk_rounds.over') }}</p>@endif
            </section>
            @if ($waiting !== [])
                <fieldset class="card space-y-3 border-red-300"><legend class="float-left mb-1 w-full font-semibold text-red-800">{{ __('milk_rounds.wait.title') }}</legend>
                    <ul class="clear-both text-sm">@foreach ($waiting as $cow)<li>{{ __('milk_rounds.wait.cow', ['name' => $cow['name'], 'day' => Display::date(CarbonImmutable::parse($cow['until']))]) }}: {{ $cow['litre'] === null ? __('milk_rounds.wait.no_litre') : $l($cow['litre']) }}</li>@endforeach</ul>
                    @if ($fixed || ! $may)<p class="text-sm">{{ $round?->wait === null ? __('milk_rounds.wait.nobody') : __('milk_rounds.wait.said_'.$round->wait) }}@if ($round?->wait_reason) {{ __('milk_rounds.wait.why', ['reason' => $round->wait_reason]) }}@endif</p>
                    @else
                        <label class="flex items-start gap-2"><input type="radio" name="wait" value="kept" class="mt-0.5 h-5 w-5" @checked($typed['wait'] === 'kept')> <span>{{ __('milk_rounds.wait.kept') }}<span class="block text-sm text-gray-600">{{ __('milk_rounds.wait.kept_help') }}</span></span></label>
                        <label class="flex items-start gap-2"><input type="radio" name="wait" value="mixed" class="mt-0.5 h-5 w-5" @checked($typed['wait'] === 'mixed')> <span>{{ __('milk_rounds.wait.mixed') }}<span class="block text-sm text-gray-600">{{ __('milk_rounds.wait.mixed_help') }}</span></span></label>
                        @error('wait')<p class="error" role="alert">{{ $message }}</p>@enderror
                        <div><label for="wait_reason" class="label">{{ __('milk_rounds.fields.wait_reason') }}</label><input id="wait_reason" name="wait_reason" type="text" maxlength="200" value="{{ $typed['reason'] }}" class="input">@error('wait_reason')<p class="error">{{ $message }}</p>@enderror</div>
                    @endif
                </fieldset>
            @endif
            @if ($takes->isNotEmpty())<ul class="card divide-y divide-gray-100 !py-0">@foreach ($takes as $id => $row)@include('milk_rounds::partials.row', $with)@endforeach</ul>@endif
            @if ($rests->isNotEmpty())<details class="card !py-3" @if ($takes->isEmpty() || $restOpen) open @endif><summary class="cursor-pointer font-medium">{{ __('milk_rounds.rests', ['n' => Display::number($rests->count())]) }}</summary><ul class="divide-y divide-gray-100">@foreach ($rests as $id => $row)@include('milk_rounds::partials.row', $with)@endforeach</ul></details>@endif
            @if ($may)<p class="help">{{ __('milk_rounds.help') }}</p><button type="submit" class="btn-primary w-full justify-center !py-3 text-lg">{{ __($written ? 'milk_rounds.save_again' : 'milk_rounds.save') }}</button>@endif
        </form>
        @if ($maySell && Route::has('panel.livestock_books.trades.create'))<p class="mt-4 max-w-xl text-sm text-gray-600">{{ __('milk_rounds.gate') }} <a class="btn-link !px-0" href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => 'all-milk', 'what' => 'milk']) }}">{{ __('milk_rounds.gate_link') }}</a></p>@endif
    @endif
    <script>
        (() => {
            const form = document.querySelector('[data-round]'), out = form?.querySelector('[data-sum]'); if (!out) return;
            const n = (el) => parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const closed = {{ json_encode((float) collect($rows)->filter(fn ($r) => $r['billed'])->sum('now')) }};
            const show = () => { let sum = closed; form.querySelectorAll('[data-litre]').forEach((el) => sum += n(el)); out.textContent = sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2}); };
            if (form.querySelector('[data-litre]')) form.addEventListener('input', show);
        })();
    </script>
</x-layouts.panel>
