{{--
    M57.04 Eggs of one day, flock by flock, and eggs in hand (/panel/poultry_eggs).
    Needs $day, $today, $before, $after, $rows (EggSheet::rows), $hand, $mayWrite,
    $tooOld, $maySell, $moves, $gone, $waits, $formKey. Added by hand (batch 35).
--}}
@php
    use App\Modules\PoultryEggs\Support\EggSettings; use App\Modules\PoultryEggs\Support\EggWords; use App\Modules\PoultryEggs\Support\EggStore; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $tray = EggSettings::tray(); $url = fn (?string $d) => route('panel.poultry_eggs.index', $d === null || $d === $today ? [] : ['day' => $d]); $said = Display::date(CarbonImmutable::parse($day));
    $writes = $mayWrite && $rows->contains(fn ($r) => $r->open); $sum = (int) $rows->sum('good'); $broken = (int) $rows->sum('broken'); $mayCancel = Access::allows('agri.livestock.record.cancel');
@endphp
<x-layouts.panel :title="__('poultry_eggs.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('poultry_eggs.title') }}: {{ $day === $today ? __('poultry_eggs.today').' ' : '' }}{{ $said }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('poultry_eggs.intro') }}</p>
    @include('poultry_flocks::partials.nav', ['at' => 'eggs'])
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ $url($before) }}" class="btn-secondary !px-3 !py-1.5">← {{ __('poultry_eggs.before') }}</a>
        @if ($after)<a href="{{ $url($after) }}" class="btn-secondary !px-3 !py-1.5">{{ __('poultry_eggs.after') }} →</a>@if ($after !== $today)<a href="{{ $url(null) }}" class="btn-link">{{ __('poultry_eggs.today') }}</a>@endif @endif
        <a href="{{ route('panel.poultry_eggs.days') }}" class="btn-link">{{ __('poultry_eggs.days_title') }}</a>
    </div>

    <section class="card mb-4 max-w-3xl" aria-label="{{ __('poultry_eggs.hand') }}">
        <p class="text-sm text-gray-600">{{ __('poultry_eggs.hand') }}</p><p class="text-2xl font-semibold">{{ EggWords::both(max(0, $hand['left'])) }}</p>
        @if ($hand['left'] < 0)<p class="text-sm text-amber-800">{{ __('poultry_eggs.hand_minus', ['n' => Display::number(-$hand['left'])]) }}</p>@endif
        <p class="mt-1 text-xs text-gray-600">@foreach (array_filter(array_diff_key($hand, ['left' => 0])) as $part => $n){{ __('poultry_eggs.hand_from.'.$part) }} {{ Display::number($n) }}@if (! $loop->last) · @endif @endforeach</p>
        @if ($maySell && $hand['left'] > 0)<a href="{{ route('panel.poultry_sales.create', ['what' => 'eggs']) }}" class="btn-primary mt-3">{{ __('poultry_eggs.sell') }}</a>@endif
    </section>

    @if ($tooOld)<p class="card mb-3 max-w-3xl !p-3 text-sm text-gray-700">{{ __('poultry_eggs.too_old') }}</p>@endif
    @if ($rows->isEmpty())
        <div class="card max-w-3xl"><p class="text-gray-600">{{ __('poultry_eggs.none') }}</p>@if (Route::has('panel.poultry_flocks.create'))@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.poultry_flocks.create') }}" class="btn-primary mt-3">{{ __('poultry_eggs.add_flock') }}</a>@endallowed @endif</div>
    @else
        <form method="POST" action="{{ route('panel.poultry_eggs.store') }}" class="max-w-3xl space-y-4" novalidate data-eggs data-tray="{{ $tray }}">
            @csrf
            <input type="hidden" name="day" value="{{ $day }}">@error('day')<p class="error" role="alert">{{ $message }}</p>@enderror @error('rows')<p class="error" role="alert">{{ $message }}</p>@enderror
            <p class="card !p-3 text-sm" aria-live="polite">{{ __('poultry_eggs.day_sum') }}: <strong data-sum data-tray-word="{{ __('poultry_eggs.n_trays', ['n' => '#']) }}" data-egg-word="{{ __('poultry_eggs.n_eggs', ['n' => '#']) }}">{{ EggWords::both($sum) }}</strong>@if ($broken > 0) · {{ __('poultry_eggs.broken_n', ['n' => Display::number($broken)]) }}@endif</p>
            @foreach ($rows as $id => $r)
                <section class="card" aria-label="{{ $r->name }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 class="font-semibold">{{ $r->name }}</h2><span class="text-sm text-gray-600">{{ __('poultry_eggs.birds', ['n' => Display::number($r->birds)]) }}</span></div>
                    @if ($r->share !== null)<p class="text-sm">{{ EggWords::both($r->good) }} · <span title="{{ __('poultry_eggs.share_help') }}">{{ __('poultry_eggs.share', ['n' => $r->share]) }}</span></p>@endif
                    @if ($r->birds > 0 && $r->good + $r->broken > $r->birds)<p class="mt-1 text-sm text-amber-800">{{ __('poultry_eggs.more_than_birds') }}</p>@endif
                    @if ($r->wait)<p class="mt-2 rounded-lg border border-red-300 p-2 text-sm text-red-800" role="note">{{ __('poultry_eggs.wait', ['day' => Display::date(CarbonImmutable::parse($r->wait))]) }}</p>@endif
                    @foreach ($r->times as $time => $there)
                        @php $f = 'rows['.$id.']['.$time.']'; $good = $there === null ? null : (int) $there->qty; $extra = ($there?->detail('broken') || $there?->detail('small') || $errors->has('rows.'.$id.'.'.$time.'.small') || $errors->has('rows.'.$id.'.'.$time.'.broken')); @endphp
                        @if ($mayWrite && $r->open)
                            <fieldset class="mt-3 border-t border-gray-100 pt-3"><legend class="float-left mb-1 w-full text-sm font-medium">{{ __('poultry_eggs.times.'.$time) }}</legend>
                                <input type="hidden" name="{{ $f }}[seen]" value="{{ $there?->id }}">
                                <div class="clear-both grid grid-cols-3 gap-2">
                                    <x-form.number :name="$f.'[trays]'" :label="__('poultry_eggs.fields.trays')" :decimals="0" :value="$good === null || $good < $tray ? null : intdiv($good, $tray)" class="text-lg" data-trays />
                                    <x-form.number :name="$f.'[loose]'" :label="__('poultry_eggs.fields.loose')" :decimals="0" :value="$good === null ? null : ($good < $tray ? $good : ($good % $tray ?: null))" class="text-lg" data-loose />
                                    <x-form.number :name="$f.'[broken]'" :label="__('poultry_eggs.fields.broken')" :decimals="0" :value="$there?->detail('broken')" class="text-lg" />
                                </div>
                                <details class="mt-1 text-sm" @if ($extra) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('poultry_eggs.fields.small') }}</summary><div class="mt-1 w-1/3"><x-form.number :name="$f.'[small]'" :decimals="0" :value="$there?->detail('small')" :aria-label="__('poultry_eggs.fields.small')" /></div></details>
                                @if ($there && old('rows'))<p class="help">{{ __('poultry_eggs.now_there', ['said' => EggWords::both($good)]) }}</p>@endif
                            </fieldset>
                        @elseif ($there)<p class="mt-2 text-sm">{{ __('poultry_eggs.times.'.$time) }}: {{ EggWords::both($good) }}@if ($there->detail('broken')) · {{ __('poultry_eggs.broken_n', ['n' => Display::number($there->detail('broken'))]) }}@endif @if ($there->detail('small')) · {{ __('poultry_eggs.small_n', ['n' => Display::number($there->detail('small'))]) }}@endif</p>@endif
                    @endforeach
                    @if ($r->others->isNotEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('poultry_eggs.others', ['list' => $r->others->map(fn ($o) => EggWords::both((int) $o->qty))->implode(', ')]) }} @foreach ($r->others as $o)<a href="{{ route('panel.livestock.records.show', $o) }}" class="underline">{{ __('ui.view') }}</a> @endforeach</p>@endif
                    @if (! $r->open)<p class="help">{{ __('poultry_eggs.closed') }}</p>@endif
                    @include('poultry_eggs::partials.line', ['line' => $r->line])
                </section>
            @endforeach
            @if ($writes)<p class="help">{{ __('poultry_eggs.tray_note', ['n' => Display::number($tray)]) }}</p><button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('poultry_eggs.save') }}</button>@endif
        </form>
    @endif

    @if ($gone !== [])
        <details class="card mt-4 max-w-3xl" @if ($errors->hasAny(['what', 'pieces', 'trays', 'loose', 'wait_ok', 'wait_reason', 'note', 'done_on'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('poultry_eggs.gone_title') }}</summary>
            <form method="POST" action="{{ route('panel.poultry_eggs.gone') }}" class="mt-3 space-y-3" novalidate>
                @csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                <p class="help">{{ __('poultry_eggs.gone_help') }}</p>
                <div class="grid gap-2 text-sm sm:grid-cols-2">@foreach ($gone as $w)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="what" value="{{ $w }}" class="h-5 w-5" @checked(old('what', $gone[0]) === $w)> {{ __('poultry_eggs.gone.'.$w) }}</label>@endforeach</div>
                @error('what')<p class="error">{{ $message }}</p>@enderror
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <x-form.number name="trays" :label="__('poultry_eggs.fields.trays')" :decimals="0" /><x-form.number name="loose" :label="__('poultry_eggs.fields.loose')" :decimals="0" />
                    <x-form.date name="done_on" :label="__('poultry_eggs.fields.done_on')" :value="$today" :max="$today" />
                </div>
                @error('pieces')<p class="error" role="alert">{{ $message }}</p>@enderror
                @if ($waits || $errors->has('wait_ok') || $errors->has('wait_reason'))
                    <p class="text-sm text-red-800">{{ __('poultry_eggs.wait_gone') }}</p>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ __('poultry_eggs.fields.wait_ok') }}</label>@error('wait_ok')<p class="error">{{ $message }}</p>@enderror
                    <x-form.text name="wait_reason" :label="__('poultry_eggs.fields.wait_reason')" maxlength="200" />
                @endif
                <x-form.text name="note" :label="__('poultry_eggs.fields.note')" maxlength="200" />
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </form>
        </details>
    @endif
    @if ($moves->isNotEmpty())
        <section class="card mt-4 max-w-3xl text-sm" aria-label="{{ __('poultry_eggs.moves_title') }}"><h2 class="font-semibold">{{ __('poultry_eggs.moves_title') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($moves as $m)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ Display::date($m->done_on) }} · {{ __('poultry_eggs.moves.'.$m->kind) }}: {{ $m->kind === 'count' ? __('poultry_eggs.move_count', ['found' => EggWords::both((int) $m->found), 'diff' => __($m->pieces >= 0 ? 'poultry_eggs.more' : 'poultry_eggs.less', ['n' => Display::number(abs($m->pieces))])]) : EggWords::both(-$m->pieces) }}@if ($m->note) · {{ $m->note }}@endif @if ($m->creator)<span class="text-gray-500">({{ $m->creator->name }})</span>@endif</span>
                        @if ($mayCancel)<form method="POST" action="{{ route('panel.poultry_eggs.gone.cancel', $m) }}">@csrf<button type="submit" class="btn-link !px-0 text-red-700">{{ __('poultry_eggs.cancel') }}</button></form>@endif</li>
                @endforeach
            </ul></section>
    @endif
    <script>
        (() => {
            const form = document.querySelector('[data-eggs]'), out = form?.querySelector('[data-sum]');
            if (!out || !form.querySelector('[data-loose]')) return;
            const tray = parseInt(form.dataset.tray, 10), n = (el) => parseInt(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, ''), 10) || 0, say = (v) => v.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {useGrouping: false});
            form.addEventListener('input', () => {
                let sum = 0;
                form.querySelectorAll('[data-trays]').forEach((el) => sum += n(el) * tray);
                form.querySelectorAll('[data-loose]').forEach((el) => sum += n(el));
                const word = (el, v) => el.replace('#', say(v)), parts = [Math.floor(sum / tray), sum % tray];
                out.textContent = word(out.dataset.eggWord, sum) + (sum < tray ? '' : ' (' + word(out.dataset.trayWord, parts[0]) + (parts[1] ? ' ' + word(out.dataset.eggWord, parts[1]) : '') + ')');
            });
        })();
    </script>
</x-layouts.panel>
