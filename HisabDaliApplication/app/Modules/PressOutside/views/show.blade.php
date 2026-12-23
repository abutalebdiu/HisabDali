{{-- M46.05 One paper of work given outside: what came back, the prices and the bill for who may see them. Needs $work with everything loaded, $money, $today, $key, $bills. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressOutside\Models\PressOutsideRow; use App\Modules\PressRates\Support\PressWords; use App\Support\Access\Access; use App\Support\Display;
    $n = fn (int $x) => Display::quantity($x); $open = $work->stands() ? $work->rows->filter(fn ($r) => $r->open() > 0) : collect(); $backs = $work->backs->whereNull('undone_at')->groupBy('form_key'); $unbilled = $work->rows->filter(fn ($r) => $r->billRow === null); $sum = $work->rows->sum(fn ($r) => (int) $r->sum()); $writes = Access::allows('service.press.outside.create');
@endphp
<x-layouts.panel :title="$work->number()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_outside.index') }}" class="btn-link !px-0">← {{ __('press_outside.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 @class(['text-xl font-semibold sm:text-2xl', 'line-through' => ! $work->stands()])>{{ $work->party->name }}</h1><p class="text-gray-700">{{ $work->number() }} · {{ Display::date($work->day) }} · <strong>{{ $work->stateLabel() }}</strong></p>
            @if ($work->isOut() && $work->due_on)<p @class(['text-sm', 'font-medium text-red-700' => $work->isLate()])>{{ __($work->isLate() ? 'press_outside.late' : 'press_outside.due', ['date' => Display::date($work->due_on)]) }}</p>@endif
            @if ($work->end_reason)<p class="text-sm text-gray-600">{{ $work->end_reason }}</p>@endif</div>
        @if ($work->stands())<a href="{{ route('panel.press_outside.print', $work) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('press_outside.print.open') }}</a>@endif
    </div>
    <section class="card mb-4 max-w-3xl"><ul class="divide-y divide-gray-100">
        @foreach ($work->rows as $r)
            <li class="py-3"><p class="font-medium">{{ $r->what }}</p>@if ($r->job)<p class="text-sm"><a href="{{ route('panel.press_jobs.show', $r->job) }}" class="underline">{{ $r->job->number() }}, {{ $r->job->name }}</a></p>@endif
                <p class="text-sm"><span class="mr-3">{{ __('press_outside.went', ['n' => $n($r->sent)]) }}</span><span class="mr-3">{{ __('press_outside.good', ['n' => $n($r->good())]) }}</span>@if ($r->spoilt() > 0)<span class="mr-3 text-red-700">{{ __('press_outside.spoilt', ['n' => $n($r->spoilt())]) }}</span>@endif @if ($r->open() > 0)<strong>{{ __($work->isOut() ? 'press_outside.open' : 'press_outside.not_back', ['n' => $n($r->open())]) }}</strong>@endif</p>
                @if ($money && $work->stands())
                    @if ($r->billRow)<p class="text-sm">{{ __('press_outside.in_bill', ['amount' => Money::show($r->billRow->amount_paisa)]) }}</p>
                    @else
                        <p class="text-sm">{{ __('press_outside.fields.price') }}: @if ($r->price_paisa === null)<span class="text-amber-800">{{ __('press_outside.no_price') }}</span>@else{{ PressWords::rate($r->price_paisa, __('press_outside.bases.'.$r->basis)) }}@if ($r->basis !== 'sum') = {{ Money::show((int) $r->sum()) }}@endif @endif</p>
                        <details class="mt-1"><summary class="cursor-pointer text-sm text-emerald-700">{{ __('press_outside.price_set') }}</summary><form method="POST" action="{{ route('panel.press_outside.price', $r) }}" class="mt-1 flex flex-wrap items-end gap-2" novalidate>@csrf
                            <input type="text" name="price" value="{{ Display::digits(PressWords::box($r->price_paisa)) }}" inputmode="decimal" autocomplete="off" class="input !w-28 text-right" aria-label="{{ __('press_outside.fields.price') }}"><select name="basis" class="input !w-44" aria-label="{{ __('press_outside.fields.basis') }}">@foreach (PressOutsideRow::BASES as $b)<option value="{{ $b }}" @selected(($r->basis ?? 'each') === $b)>{{ __('press_outside.bases.'.$b) }}</option>@endforeach</select><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
                    @endif
                @endif
            </li>
        @endforeach</ul>
        @foreach (['price', 'basis', 'form'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        @if ($work->note)<p class="mt-2 whitespace-pre-line border-t border-gray-100 pt-2 text-sm">{{ $work->note }}</p>@endif
        <p class="mt-2 text-xs text-gray-600">{{ __('press_outside.by', ['name' => $work->creator?->name ?? '-']) }}</p>
    </section>
    @if ($writes && $open->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_outside.back.title') }}</h2><p class="help">{{ __('press_outside.back.help') }}</p>
            <form method="POST" action="{{ route('panel.press_outside.back', $work) }}" class="mt-2 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">@error('rows')<p class="error">{{ $message }}</p>@enderror
                @foreach ($open as $r)
                    @php $id = (string) $r->getKey(); @endphp
                    <div class="border-b border-gray-100 pb-3"><p class="text-sm font-medium">{{ $r->what }}@if ($r->job), {{ $r->job->name }}@endif <span class="font-normal text-gray-600">({{ __('press_outside.open', ['n' => $n($r->open())]) }})</span></p>
                        <div class="mt-1 grid grid-cols-2 gap-3"><x-form.number :name="'rows['.$id.'][good]'" :decimals="0" :label="__('press_outside.fields.good')" :value="$open->count() === 1 ? $r->open() : null" class="text-lg" /><x-form.number :name="'rows['.$id.'][spoilt]'" :decimals="0" :label="__('press_outside.fields.spoilt')" class="text-lg" /></div></div>
                @endforeach
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('press_outside.fields.back_day')" :value="$today" :max="$today" required /><x-form.text name="back_note" :label="__('press_outside.fields.note')" maxlength="200" /></div>
                <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('press_outside.back.save') }}</button></form></section>
    @endif
    @if ($backs->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_outside.back.list') }}</h2><ul class="mt-1 divide-y divide-gray-100">
            @foreach ($backs as $formKey => $group)<li class="flex items-start justify-between gap-3 py-2 text-sm"><span class="min-w-0"><span class="font-medium">{{ Display::date($group[0]->day) }}</span>@foreach ($group as $b)<span class="block">{{ $b->row->what }}: {{ __('press_outside.good', ['n' => $n($b->good)]) }}@if ($b->spoilt > 0), {{ __('press_outside.spoilt', ['n' => $n($b->spoilt)]) }}@endif</span>@endforeach @if ($group[0]->note)<span class="block text-gray-600">{{ $group[0]->note }}</span>@endif</span>
                @if ($writes && $work->rows->whereIn('id', $group->pluck('row_id'))->every(fn ($r) => $r->billRow === null))<form method="POST" action="{{ route('panel.press_outside.back.undo', $work) }}">@csrf<input type="hidden" name="key" value="{{ $formKey }}"><button type="submit" class="btn-link !px-0 text-rose-700">{{ __('press_outside.back.undo') }}</button></form>@endif</li>@endforeach</ul></section>
    @endif
    @if ($money && $work->stands())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_outside.bill.title') }}</h2>
            @if ($sum > 0 && $unbilled->isNotEmpty())<p class="mt-1 flex justify-between gap-3 text-sm"><span>{{ __('press_outside.bill.by_price') }}</span><span class="font-semibold tabular-nums">{{ Money::show($sum) }}</span></p>@endif
            @foreach ($bills as $bill)<p class="mt-1 text-sm"><a href="{{ route('panel.press_outside.bills.show', $bill) }}" class="underline">{{ __('press_outside.bill.line', ['number' => $bill->bill_no ?? $bill->voucher?->number, 'date' => Display::date($bill->day)]) }}</a> {{ Money::show($bill->total_paisa) }}</p>@endforeach
            @if ($unbilled->isNotEmpty())<p class="mt-2"><a href="{{ route('panel.press_outside.bills.create', ['party' => $work->party_id, 'work' => $work->getKey()]) }}" @class([$work->isOut() ? 'btn-secondary' : 'btn-primary'])>{{ __('press_outside.bill.write') }}</a></p>@endif</section>
    @endif
    @if ($writes && $work->stands())
        @php $untouched = $backs->isEmpty() && $unbilled->count() === $work->rows->count(); @endphp
        @if ($untouched || $work->isOut())
            <details class="card max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-rose-700">{{ __($untouched ? 'press_outside.end.cancel' : 'press_outside.end.close') }}</summary>
                <form method="POST" action="{{ route($untouched ? 'panel.press_outside.cancel' : 'panel.press_outside.close', $work) }}" class="mt-2 max-w-md space-y-3" novalidate>@csrf<p class="help">{{ __($untouched ? 'press_outside.end.cancel_help' : 'press_outside.end.close_help') }}</p><x-form.text name="reason" :label="__('press_outside.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary text-rose-700">{{ __($untouched ? 'press_outside.end.cancel_button' : 'press_outside.end.close_button') }}</button>
                    @if ($untouched)<button type="submit" formaction="{{ route('panel.press_outside.close', $work) }}" class="btn-link">{{ __('press_outside.end.close_button') }}</button>@endif</form></details>
        @endif
    @endif
</x-layouts.panel>
