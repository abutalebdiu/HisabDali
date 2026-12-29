{{-- M73.02, M74.02 Money of one guardian for all his children (/panel/school_fees/take/...). Needs what EduReceiptController::create gives. Added by hand (batch 43). --}}
@php
    use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $taka = fn (int $p) => preg_replace('/\.00$/', '', Money::toTaka($p)); $title = __('edu_fees.take.title'); $old = (array) old('sums', []);
@endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 text-gray-700">{{ $may['students'] ? __('edu_fees.take.of', ['name' => $guardian->name]) : '' }} {{ $children->map(fn ($s) => $s->plain())->implode('; ') }}</p>
    @include('edu_fees::partials.nav')
    <p @class(['mb-3 max-w-2xl rounded-lg px-3 py-2', 'bg-amber-50 text-amber-900' => $owed > 0, 'bg-gray-50' => $owed === 0])><strong>{{ $owed > 0 ? __('edu_fees.owes', ['sum' => SheetList::sum($owed)]) : __('edu_fees.owes_nothing') }}</strong></p>
    <form method="GET" action="{{ $to('fees.take', $guardian) }}" class="mb-3 flex max-w-2xl flex-wrap items-end gap-2"><div><label for="f_ahead" class="label">{{ __('edu_fees.take.ahead') }}</label><select id="f_ahead" name="ahead" class="input"><option value="0">{{ __('edu_fees.take.ahead_none') }}</option>@for ($i = 1; $i <= $aheadMax; $i++)<option value="{{ $i }}" @selected($months === $i)>{{ __('edu_fees.take.ahead_n', ['n' => Display::number($i)]) }}</option>@endfor</select></div><button type="submit" class="btn-secondary">{{ __('edu_fees.buttons.show') }}</button></form>
    @if ($total === 0)<p class="card max-w-2xl text-gray-600">{{ __('edu_fees.take.nothing') }}</p>@else
        <form method="POST" action="{{ $to('fees.take.store', $guardian) }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}"><input type="hidden" name="ahead" value="{{ $months }}">
            <x-form.number name="total" :label="__('edu_fees.fields.total')" :value="$taka($total)" :help="__('edu_fees.take.total_help')" class="!text-lg" />
            <details @if (array_filter($old) !== []) open @endif><summary class="cursor-pointer font-medium text-gray-700">{{ __('edu_fees.take.by_row') }}</summary><p class="help mt-1">{{ __('edu_fees.take.by_row_help') }}</p>
                @foreach ($children as $s)@if (($rows[(string) $s->getKey()] ?? []) !== [])
                    <h2 class="mt-3 font-semibold">{{ $who($s) }} <span class="text-sm font-normal text-gray-600">{{ $s->plain() }}</span></h2>
                    <ul class="divide-y divide-gray-100 text-sm">@foreach ($rows[(string) $s->getKey()] as $r)<li class="flex items-center gap-3 py-2"><label for="sum_{{ $loop->parent->index }}_{{ $loop->index }}" class="min-w-0 flex-1">{{ $r['label'] }}<span @class(['block', 'text-amber-800' => $r['late'], 'text-gray-600' => ! $r['late']])>{{ __('edu_fees.row.owed', ['sum' => SheetList::sum($r['owed'])]) }}</span></label>
                        <input type="text" id="sum_{{ $loop->parent->index }}_{{ $loop->index }}" name="sums[{{ $r['id'] }}]" value="{{ is_scalar($old[$r['id']] ?? null) ? $old[$r['id']] : '' }}" inputmode="decimal" autocomplete="off" class="input w-28 text-right"></li>@endforeach</ul>
                @endif @endforeach</details>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('edu_fees.fields.account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="__('edu_fees.fields.day')" :value="$today" required /></div>
            <button type="submit" class="btn-primary !px-6 !py-3 !text-base">{{ __('edu_fees.buttons.took') }}</button>
        </form>
    @endif
    <p class="mt-3 flex flex-wrap gap-3 text-sm">@foreach ($children as $s)<a href="{{ $to('fees.student', $s) }}" class="underline">{{ __('edu_fees.student.of', ['who' => $who($s)]) }}</a>@endforeach</p>
</x-layouts.panel>
