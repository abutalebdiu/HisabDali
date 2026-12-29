{{-- M74.04 A month reckoned: looked at, then written (/panel/coaching_pay/month?month=2027-01). Needs what EduPaySlipController::month gives. Added by hand (batch 44). --}}
@php
    use App\Modules\EduPay\Models\EduPaySlip; use App\Modules\EduPay\Support\PayText; use App\Modules\EduPay\Support\Reckon; use App\Modules\EduPay\Support\Slips; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $again = old('form_key') !== null;
    $may = fn (array $r) => $manage && ! $r['hr'] && ($r['sum'] > 0 || $one !== null);
    $can = array_filter($rows, $may) !== [];
    $whys = fn (string $side, array $list) => collect($list)->mapWithKeys(fn (string $w) => [$w => Slips::why($side, $w)])->all();
    $here = array_filter(['teacher' => $one]);
@endphp
<x-layouts.panel :title="__('edu_pay.month.title', ['month' => Reckon::name($month)])">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_pay.month.title', ['month' => Reckon::name($month)]) }}</h1>
    @include('edu_pay::partials.nav', ['at' => 'month'])
    <p class="mb-4 flex max-w-3xl justify-between gap-3 text-sm"><a href="{{ route('panel.coaching_pay.month', ['month' => $before] + $here) }}" class="btn-secondary">← {{ Reckon::name($before) }}</a>@if ($after)<a href="{{ route('panel.coaching_pay.month', ['month' => $after] + $here) }}" class="btn-secondary">{{ Reckon::name($after) }} →</a>@endif</p>
    @if ($one)<p class="mb-3 text-sm"><a href="{{ route('panel.coaching_pay.month', ['month' => $month]) }}" class="btn-link !px-0">{{ __('edu_pay.everybody') }}</a></p>@endif
    @foreach (['rows', 'month', 'until'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach

    @if ($nobody !== [])<section class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"><p>{{ __('edu_pay.month.nobody_named') }}</p><ul class="mt-1">@foreach ($nobody as $name => $n)<li>{{ $name }}: {{ Reckon::many('lesson', $n) }}</li>@endforeach</ul></section>@endif

    <details class="mb-4 max-w-3xl text-sm" @if ($until !== $last) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('edu_pay.month.until', ['day' => Display::date(\Illuminate\Support\Carbon::parse($until))]) }}</summary>
        <form method="GET" action="{{ route('panel.coaching_pay.month') }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate><input type="hidden" name="month" value="{{ $month }}">@if ($one)<input type="hidden" name="teacher" value="{{ $one }}">@endif
            <x-form.date name="until" id="look_until" :label="__('edu_pay.fields.until')" :value="$until" /><button type="submit" class="btn-secondary">{{ __('edu_pay.buttons.show') }}</button></form></details>

    @if ($rows === [])<p class="card mb-4 max-w-3xl text-gray-600">{{ __('edu_pay.month.nothing') }}</p>
    @else
        @if ($can)<form method="POST" action="{{ route('panel.coaching_pay.month.store') }}" class="mb-4 max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="until" value="{{ $until }}">@if ($one)<input type="hidden" name="teacher" value="{{ $one }}">@endif
            <p class="text-sm text-gray-600">{{ __('edu_pay.month.help') }}</p>
        @else<div class="mb-4 max-w-3xl space-y-3">@endif
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r) @php $id = (string) $r['teacher']->getKey(); $ok = $may($r); $wide = filled(old("rows.$id.more")) || filled(old("rows.$id.less")) || $errors->has("rows.$id") || $errors->has("rows.$id.*"); @endphp
                <li class="px-4 py-3">
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex min-w-0 items-center gap-3">@if ($ok)<input type="checkbox" name="rows[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($again ? (bool) old("rows.$id.on") : true)>@endif<span class="font-medium">{{ $r['teacher']->name() }}</span></label>
                        <span class="shrink-0 font-semibold tabular-nums">{{ Money::show($r['sum']) }}</span></div>
                    @include('edu_pay::partials.open', ['row' => $r])
                    @if ($r['lines'] !== [])@include('edu_pay::partials.lines', ['lines' => $r['lines']])@elseif ($r['slips'] > 0)<p class="mt-1 text-sm text-gray-600">{{ __('edu_pay.month.all_written') }}</p>@endif
                    @if ($ok)
                        <input type="hidden" name="rows[{{ $id }}][seen]" value="{{ $r['seen'] }}">
                        <details class="mt-2" @if ($wide) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('edu_pay.month.more') }}</summary>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                <x-form.number :name="'rows['.$id.'][more]'" :label="__('edu_pay.fields.more')" />
                                <x-form.select :name="'rows['.$id.'][more_why]'" :label="__('edu_pay.fields.more_why')" :options="$whys('more', EduPaySlip::MORE)" />
                                <x-form.number :name="'rows['.$id.'][less]'" :label="__('edu_pay.fields.less')" />
                                <x-form.select :name="'rows['.$id.'][less_why]'" :label="__('edu_pay.fields.less_why')" :options="$whys('less', EduPaySlip::LESS)" />
                            </div></details>
                    @endif
                    @error("rows.$id")<p class="error" role="alert">{{ $message }}</p>@enderror</li>@endforeach</ul>
            @if ($can)<div class="card flex flex-wrap items-end justify-between gap-3"><x-form.date name="day" :label="__('edu_pay.fields.written_on')" :value="$last" :help="__('edu_pay.month.day_help')" required /><button type="submit" class="btn-primary w-full justify-center py-3 sm:w-auto">{{ __('edu_pay.buttons.write') }}</button></div>@endif
        @if ($can)</form>@else</div>@endif
    @endif

    @if ($slips->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('edu_pay.month.written') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($slips as $s)<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><a href="{{ route('panel.coaching_pay.teacher', $s->teacher_id) }}" class="font-medium hover:underline">{{ $s->teacher->name() }}</a>
                @foreach (PayText::lines($s) as $l)<span class="block text-gray-600">{{ $l['name'] }}: {{ $l['many'] }}</span>@endforeach
                <a href="{{ route('panel.coaching_pay.slip', $s) }}" class="btn-link !px-0">{{ __('edu_pay.buttons.slip') }}</a></span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show($s->total_paisa) }}</span></div>
                @if ($mayUndo)@include('edu_pay::partials.undo', ['action' => route('panel.coaching_pay.slip.undo', $s), 'title' => __('edu_pay.buttons.undo_slip'), 'id' => $s->getKey()])@endif</li>@endforeach</ul>
            <p class="mt-2 flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ __('edu_pay.total') }}</span><span class="tabular-nums">{{ Money::show((int) $slips->sum('total_paisa')) }}</span></p>
            @if ($manage)<p class="mt-3"><a href="{{ route('panel.coaching_pay.give', $here) }}" class="btn-secondary">{{ __('edu_pay.buttons.give') }}</a></p>@endif
        </section>
    @endif
</x-layouts.panel>
