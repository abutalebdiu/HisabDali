{{-- M58.02 The page at the cow shed: one time of a day, a big field for each cow. Works without javascript; with it the sum moves. Needs what MilkSheet::of gives, $typed, $before, $after, $mayWrite, $maySell. Added by hand (batch 35). --}}
@php
    use App\Modules\DairyMilk\Support\Milkings; use App\Modules\DairyMilk\Support\MilkSheet; use App\Support\Display; use Carbon\CarbonImmutable;
    $l = fn ($v) => __('dairy_milk.litre', ['n' => Display::quantity($v)]); $other = $time === 'morning' ? 'evening' : 'morning'; $say = $went ?? ['calf' => 0, 'home' => 0, 'spoiled' => 0, 'sold' => 0, 'at_home' => 0, 'given' => 0, 'kept' => 0, 'note' => null];
@endphp
<x-layouts.panel :title="__('dairy_milk.title')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_milk.title') }}</h1>
    @include('dairy_milk::partials.nav', ['at' => 'day'])
    <nav class="mb-3 flex items-center gap-2" aria-label="{{ __('dairy_milk.day') }}"><a class="btn-secondary" href="{{ route('panel.dairy_milk.index', ['day' => $before, 'time' => $time]) }}" aria-label="{{ __('dairy_milk.prev') }}">←</a><span class="min-w-28 text-center font-semibold">{{ Display::date(CarbonImmutable::parse($day)) }}</span>@if ($after)<a class="btn-secondary" href="{{ route('panel.dairy_milk.index', ['day' => $after, 'time' => $time]) }}" aria-label="{{ __('dairy_milk.next') }}">→</a>@endif</nav>
    <nav class="mb-4 grid max-w-xl grid-cols-2 gap-2" aria-label="{{ __('dairy_milk.fields.time') }}">
        @foreach (['morning', 'evening'] as $t)<a href="{{ route('panel.dairy_milk.index', ['day' => $day, 'time' => $t]) }}" @if ($t === $time) aria-current="true" @endif @class(['rounded-xl border px-3 py-3 text-center', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $t === $time, 'border-gray-200 bg-white' => $t !== $time])><span class="block text-lg font-semibold">{{ __('dairy_milk.times.'.$t) }}</span><span class="block text-sm">{{ $l($sum[$t]) }} · {{ __('dairy_milk.written', ['n' => Display::number($sum['written'][$t]), 'of' => Display::number(count($rows))]) }}</span></a>@endforeach
    </nav>
    @if ($rows === [])
        <div class="card max-w-xl text-gray-600"><p>{{ __('dairy_milk.none') }}</p><p class="mt-2"><a class="btn-secondary" href="{{ route('panel.dairy_cows.index') }}">{{ __('dairy_milk.to_cows') }}</a></p></div>
    @endif
    @if (! $may)<p class="card mb-3 max-w-xl text-sm text-gray-600">{{ __('dairy_milk.old') }}</p>@endif
    <form method="POST" action="{{ route('panel.dairy_milk.save') }}" class="max-w-xl space-y-4" novalidate data-milk>@csrf
        <input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="time" value="{{ $time }}">
        @foreach (['day', 'time', 'milk', 'form', 'done_on', 'reason'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($rows !== [])
            <p class="card sticky top-2 z-10 flex items-baseline justify-between gap-3 !py-3"><span>{{ __('dairy_milk.sum') }}</span><strong class="text-2xl"><span data-sum aria-live="polite">{{ Display::quantity($sum[$time]) }}</span> {{ __('dairy_milk.litre_word') }}</strong></p>
            <ul class="card divide-y divide-gray-100 !py-0">
                @foreach ($rows as $id => $row)
                    <li class="py-3">
                        <div class="flex items-center gap-3">
                            <label for="milk_{{ $id }}" class="min-w-0 flex-1"><span class="block text-lg font-semibold">{{ $row['cow']->asset->name }}</span>
                                <span class="block text-sm text-gray-500">@if ($row['cow']->tag && $row['cow']->tag !== $row['cow']->asset->name){{ $row['cow']->tag }} · @endif{{ $row['last'] === null ? __('dairy_milk.last_none') : __('dairy_milk.last', ['time' => mb_strtolower(__('dairy_milk.times.'.$time)), 'n' => Display::quantity($row['last'])]) }}</span></label>
                            @if ($mayWrite && $row['here'])
                                <input type="hidden" name="was[{{ $id }}]" value="{{ $row['now'] === null ? '' : MilkSheet::plain($row['now']) }}">
                                <input id="milk_{{ $id }}" name="milk[{{ $id }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="6" value="{{ Display::digits((string) $typed['milk'][$id]) }}" class="input !w-28 !py-3 text-center !text-2xl font-semibold" data-litre @error('milk.'.$id) aria-invalid="true" @enderror>
                            @else<strong class="text-xl">{{ $row['now'] === null ? '–' : $l($row['now']) }}</strong>@endif
                        </div>
                        @error('milk.'.$id)<p class="error">{{ $message }}</p>@enderror
                        @if ($row['wait'])<p class="mt-1 text-sm font-semibold text-red-700">{{ __('dairy_milk.wait', ['day' => Display::date(CarbonImmutable::parse($row['wait']['until'])), 'medicine' => $row['wait']['medicine'] !== '' ? $row['wait']['medicine'] : __('livestock.records.treatment')]) }}</p>@endif
                        @if ($row['less'])<p class="mt-1 text-sm text-amber-800">{{ __('dairy_milk.less') }}</p>@endif
                        @if (! $row['here'])<p class="mt-1 text-sm text-gray-600">{{ __('dairy_milk.gone') }}</p>@endif
                    </li>
                @endforeach
            </ul>
            @if ($mayWrite)<p class="help">{{ __('dairy_milk.help') }}</p><button type="submit" class="btn-primary w-full justify-center !py-3 text-lg">{{ __('dairy_milk.save') }}</button>@endif
        @endif

        @if ($rows !== [] || $went !== null)
            <section class="card space-y-3" aria-labelledby="went"><h2 id="went" class="font-semibold">{{ __('dairy_milk.went.title') }}</h2>
                <dl class="divide-y divide-gray-100 text-sm">
                    @foreach (array_filter(['total' => $sum['total'], 'sold' => $say['sold'], 'at_home' => $say['at_home'], 'given' => $say['given'], 'kept' => $say['kept']] + ($mayWrite ? [] : ['calf' => $say['calf'], 'home' => $say['home'], 'spoiled' => $say['spoiled']]), fn ($v, $k) => $v > 0 || in_array($k, ['total', 'sold'], true), ARRAY_FILTER_USE_BOTH) as $k => $v)<div class="flex justify-between py-1.5"><dt>{{ __('dairy_milk.went.'.$k) }}</dt><dd class="font-medium">{{ $l($v) }}</dd></div>@endforeach
                    @if ($sum['blocked'] > 0)<div class="flex justify-between py-1.5 text-red-700"><dt>{{ __('dairy_milk.blocked') }}</dt><dd class="font-semibold">{{ $l($sum['blocked']) }}</dd></div>@endif
                </dl>
                @if ($mayWrite)
                    <p class="help">{{ __('dairy_milk.went.help') }}</p>
                    <div class="grid grid-cols-3 gap-2">@foreach (Milkings::WENT as $k)<div><label for="went_{{ $k }}" class="label">{{ __('dairy_milk.went.'.$k) }}</label><input type="hidden" name="went_was[{{ $k }}]" value="{{ MilkSheet::plain((float) $say[$k]) }}"><input id="went_{{ $k }}" name="went[{{ $k }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="8" value="{{ Display::digits((string) $typed['went'][$k]) }}" class="input text-center text-lg">@error('went.'.$k)<p class="error">{{ $message }}</p>@enderror @error($k)<p class="error">{{ $message }}</p>@enderror</div>@endforeach</div>
                    @if ($maySell)<p class="help">{{ __('dairy_milk.went.twice') }}</p>@endif
                    <input type="hidden" name="note_was" value="{{ $say['note'] }}">
                    <div><label for="note" class="label">{{ __('dairy_milk.went.note') }}</label><input id="note" name="note" type="text" maxlength="200" value="{{ $typed['note'] }}" class="input">@error('note')<p class="error">{{ $message }}</p>@enderror</div>
                    <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                @elseif ($say['note'])<p class="text-sm text-gray-600">{{ $say['note'] }}</p>@endif
                @if ($left >= 0)<p class="flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ __('dairy_milk.went.left') }}</span><span>{{ $l($left) }}</span></p>
                @else<p class="border-t border-gray-200 pt-2 text-sm text-amber-800">{{ __('dairy_milk.went.more', ['n' => Display::quantity(-$left)]) }}</p>@endif
                @if (\App\Support\Access\Access::allows('agri.livestock.milk.deliver'))<p><a class="btn-link !px-0" href="{{ route('panel.milk_rounds.index', ['day' => $day, 'time' => $time]) }}">{{ __('milk_rounds.title') }}</a></p>@endif
                @if ($maySell && $may && Route::has('panel.livestock_books.trades.create'))<p><a class="btn-secondary" href="{{ route('panel.livestock_books.trades.create', count($rows) === 1 ? ['kind' => 'sale', 'of' => 'u-'.array_key_first($rows), 'what' => 'milk'] : ['kind' => 'sale', 'of' => 'all-milk', 'what' => 'milk']) }}">{{ __('dairy_milk.went.sell') }}</a></p>@endif
            </section>
        @endif
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-milk]'), out = form?.querySelector('[data-sum]'); if (!out) return;
            const n = (el) => parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const show = () => { let sum = 0; form.querySelectorAll('[data-litre]').forEach((el) => sum += n(el)); out.textContent = sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2}); };
            const fields = form.querySelectorAll('[data-litre]'); if (fields.length) form.addEventListener('input', show);
        })();
    </script>
</x-layouts.panel>
