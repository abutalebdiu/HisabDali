{{-- M65.02 "দিন মিলান": what should be there, he types what is there; first a look (differences, where to look), then closing. Needs $day, $today, $can, $rows, $checked, $found, $notes, $hints, $denominations, $key, $reopened, $back. Written by hand (batch 39). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MfsDays\Support\DayReport; use App\Support\Display; use Carbon\CarbonImmutable;
    $title = __('mfs_days.of', ['day' => Display::date(CarbonImmutable::parse($day))]);
    $off = $checked ? array_filter($rows, fn ($r) => $r['difference'] !== 0) : [];
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.mfs_days.index') }}" class="btn-link !px-0">← {{ __('mfs_days.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('mfs_days.how') }}</p>
    @if ($reopened)<p class="mb-3 max-w-2xl text-sm text-gray-700">{{ __('mfs_days.was_open', ['name' => $reopened->openedBy?->name ?? '', 'word' => $reopened->opened_word]) }}</p>@endif
    @unless ($today)<p class="mb-3 max-w-2xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('mfs_days.past') }}</p>@endunless
    @foreach (['day', 'write', 'found', 'notes'] as $field)@error($field)<p class="error mb-2">{{ $message }}</p>@enderror @endforeach

    <form method="POST" action="{{ route('panel.mfs_days.check', $day) }}" class="max-w-2xl space-y-3" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($checked)
            <p @class(['rounded-lg p-3 font-semibold', 'bg-emerald-50 text-emerald-800' => $off === [], 'bg-red-50 text-red-800' => $off !== []]) role="status">{{ $off === [] ? __('mfs_days.all_same') : __('mfs_days.some_off') }}</p>
        @endif
        @foreach ($rows as $r)
            <section @class(['card !p-4', 'border-red-300' => $checked && $r['difference'] !== 0])>
                <h2 class="font-semibold">{{ $r['name'] }}</h2>
                <dl class="mt-1 grid grid-cols-2 gap-x-3 text-sm text-gray-600">
                    <dt>{{ __('mfs_days.start') }}</dt><dd class="text-right">{{ Money::signed($r['start']) }}</dd>
                    @foreach (['in', 'out', 'recharge', 'commission', 'other'] as $k)@if ($r[$k] !== 0)<dt>{{ __('mfs_days.moves.'.$k) }}</dt><dd class="text-right">{{ $r[$k] > 0 ? '+' : '' }}{{ Money::signed($r[$k]) }}</dd>@endif @endforeach
                    <dt class="font-semibold text-gray-900">{{ __('mfs_days.should') }}</dt><dd class="text-right font-semibold text-gray-900">{{ Money::signed($r['balance']) }}</dd>
                </dl>
                @if ($can)
                    <div class="mt-3">
                        @if ($r['kind'] === 'drawer')
                            <details class="mb-3" @if ($notes !== [] || is_array(old('notes')) && array_filter(old('notes')) !== []) open @endif><summary class="cursor-pointer text-sm font-medium">{{ __('mfs_days.notes') }}</summary>
                                <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-5">@foreach ($denominations as $n)<div><label class="label" for="note_{{ $n }}">{{ __('cash_counts.note_label', ['note' => Display::digits((string) $n)]) }}</label><input type="text" inputmode="numeric" id="note_{{ $n }}" name="notes[{{ $n }}]" value="{{ is_scalar(old('notes.'.$n)) ? old('notes.'.$n) : (isset($notes[$n]) ? Display::digits((string) $notes[$n]) : '') }}" class="input" maxlength="5" data-note="{{ $n }}"></div>@endforeach</div></details>
                        @endif
                        <x-form.number :id="'found_'.$loop->index" name="found[{{ $r['id'] }}]" :label="$r['kind'] === 'drawer' ? __('mfs_days.found_cash') : __('mfs_days.found_phone')" :value="isset($found[$r['id']]) ? Money::toTaka($found[$r['id']]) : null" :decimals="2" class="!text-xl" />
                    </div>
                @endif
                @if ($checked)
                    <input type="hidden" name="seen[{{ $r['id'] }}]" value="{{ $r['balance'] }}"><input type="hidden" name="looked[{{ $r['id'] }}]" value="{{ $r['found'] }}">
                    <p @class(['mt-2 text-lg font-semibold', 'text-emerald-700' => $r['difference'] === 0, 'text-red-700' => $r['difference'] !== 0])>{{ DayReport::words($r['difference']) }}</p>
                    @if ($r['difference'] !== 0 && $today)<label class="mt-1 flex items-start gap-2 text-sm"><input type="checkbox" name="write[]" value="{{ $r['id'] }}" class="mt-0.5 h-5 w-5"> <span>{{ __('mfs_days.write_it') }}</span></label>@endif
                @endif
            </section>
        @endforeach

        @if ($hints !== [])
            <section class="card !p-4"><h2 class="font-semibold">{{ __('mfs_days.hints.title') }}</h2>
                <ul class="mt-2 space-y-2 text-sm">@foreach ($hints as $h)<li>@allowed('commerce.mfs_agent.float.view')<a class="btn-link !px-0" href="{{ route('panel.mfs_entries.all', ['day' => $day, 'float' => $h['entry']->float_id]) }}#e-{{ $h['entry']->getKey() }}">@endallowed{{ Display::digits($h['entry']->entered_at->timezone('Asia/Dhaka')->format('H:i')) }} · {{ $h['entry']->float->name }} · {{ __('mfs_entries.kinds.'.$h['entry']->kind) }} · {{ Money::show($h['entry']->amount_paisa) }}@allowed('commerce.mfs_agent.float.view')</a>@endallowed<span class="block text-gray-600">{{ __('mfs_days.hints.'.$h['why']) }}</span></li>@endforeach</ul></section>
        @endif

        @if (! $can)<p class="card text-gray-600">{{ __('mfs_days.too_old', ['days' => Display::number($back)]) }}</p>
        @else
            @if ($checked)
                <x-form.text name="note" :label="__('mfs_days.fields.note')" maxlength="200" :help="__('mfs_floats.no_names')" />
                <button type="submit" class="btn-secondary w-full">{{ __('mfs_days.check_again') }}</button>
                <button type="submit" formaction="{{ route('panel.mfs_days.close', $day) }}" class="btn-primary w-full">{{ __('mfs_days.close') }}</button>
            @else<button type="submit" class="btn-primary w-full">{{ __('mfs_days.check') }}</button>@endif
        @endif
    </form>
</x-layouts.panel>
