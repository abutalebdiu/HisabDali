{{-- M40.04 Bills by the month: who has none yet, ticked and made with one press, and what is made. Needs $month, $waiting (MonthBills::waiting), $made, $accounts, $day, $today. Added by hand (batch 26). --}}
@php
    use App\Modules\Budgets\Support\Months; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use App\Support\TickBox; use Illuminate\Support\Carbon;
    $may = Access::allows('transport.charging.log.create');
    $picked = TickBox::picked('picked', collect($waiting)->filter(fn ($r) => $r['price'] !== null)->map(fn ($r) => (string) $r['vehicle']->id)->all());
@endphp
<x-layouts.panel :title="__('charging.nav.bills')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('charging.nav.bills') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('charging.bills.intro') }}</p>
    @include('charging_garage::partials.nav', ['at' => 'bills'])
    @include('charging_garage::partials.month', ['go' => fn (string $m) => route('panel.charging.bills', ['month' => $m])])
    @foreach (['picked', 'month', 'day', 'account_id'] as $field)@error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($waiting !== [])
        <form method="POST" action="{{ route('panel.charging.bills.store') }}" novalidate>
            @csrf <input type="hidden" name="month" value="{{ $month }}">{{ TickBox::mark('picked') }}
            <h2 class="mb-2 font-semibold">{{ __('charging.bills.waiting', ['count' => Display::number(count($waiting))]) }}</h2>
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($waiting as $r)
                    @php $v = $r['vehicle']; $id = (string) $v->id; $bad = $errors->first('rows.'.$id); $typed = old("rows.{$id}", []); @endphp
                    <li @class(['px-3 py-3 sm:px-4', 'bg-rose-50' => $bad])>
                        <label class="flex items-start gap-3">@if ($may)<input type="checkbox" name="picked[]" value="{{ $id }}" class="mt-0.5 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked(in_array($id, $picked, true))>@endif
                            <span class="min-w-0 flex-1"><span class="font-medium">{{ $v->name }}</span><span class="block text-xs text-gray-600">{{ $v->party?->name }}</span>
                                <span class="block text-xs text-gray-500">{{ implode(' · ', array_filter([trans_choice('charging.bills.came', $r['nights'], ['count' => Display::number($r['nights'])]), $r['absent'] > 0 ? trans_choice('charging.bills.absent', $r['absent'], ['count' => Display::number($r['absent'])]) : null, $r['since'] ? __('charging.bills.since', ['day' => Display::date(Carbon::parse($r['since']))]) : null, $v->left_on ? __('charging.bills.left', ['day' => Display::date($v->left_on)]) : null])) }}</span></span>
                            <span class="shrink-0 text-right font-semibold">{{ $r['price'] === null ? __('charging.no_price') : Money::show($r['price']) }}</span></label>
                        @if ($may)
                            <details class="mt-1 text-sm" @if ($bad || $r['price'] === null || array_filter((array) $typed)) open @endif><summary class="cursor-pointer py-1 text-xs text-gray-600">{{ __('charging.bills.less_or_other') }}</summary>
                                <div class="mt-1 grid grid-cols-2 gap-2 rounded-lg bg-gray-50 p-2 sm:grid-cols-4">
                                    @foreach (['price', 'less'] as $f)<label class="text-xs text-gray-600">{{ __('charging.fields.'.$f) }}<input type="text" name="rows[{{ $id }}][{{ $f }}]" value="{{ Display::number($typed[$f] ?? '') }}" inputmode="decimal" autocomplete="off" @if ($f === 'price' && $r['price'] !== null) placeholder="{{ Display::number(Words::short($r['price'])) }}" @endif class="input mt-0.5"></label>@endforeach
                                    <label class="col-span-2 text-xs text-gray-600">{{ __('charging.fields.less_reason') }}<input type="text" name="rows[{{ $id }}][reason]" value="{{ $typed['reason'] ?? '' }}" maxlength="200" class="input mt-0.5"></label>
                                </div></details>
                        @endif
                        @if ($bad)<p class="error" role="alert">{{ $bad }}</p>@endif
                    </li>
                @endforeach
            </ul>
            @if ($may)
                <div class="card mt-3 space-y-3">
                    <div class="grid gap-3 sm:grid-cols-3"><x-form.date name="day" :label="__('charging.fields.day')" :value="$day" :min="Months::first($month)" :max="$today" required />
                        <x-form.select name="paid_by" :label="__('charging.fields.paid_by')" :options="['credit' => __('charging.paid_choice.credit'), 'now' => __('charging.paid_choice.now')]" value="credit" required />
                        <x-form.select name="account_id" :label="__('charging.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" /></div>
                    <button type="submit" class="btn-primary w-full py-3 text-base sm:w-auto sm:px-8">{{ __('charging.bills.make') }}</button>
                </div>
            @endif
        </form>
    @elseif ($made->isEmpty())<div class="card"><p class="text-sm text-gray-600">{{ __('charging.bills.none') }}</p></div>
    @else<p class="card mb-3 text-sm text-emerald-800">{{ __('charging.bills.all_made') }}</p>@endif

    @if ($made->isNotEmpty())
        <section class="card mt-4" aria-labelledby="made-title"><h2 id="made-title" class="font-semibold">{{ __('charging.bills.made', ['count' => Display::number($made->count()), 'sum' => Money::show((int) $made->sum('amount_paisa'))]) }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($made as $bill)<li class="py-2.5"><a href="{{ route('panel.charging.bills.show', $bill) }}" class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium hover:underline">{{ $bill->vehicle->name }}</span><span class="block text-xs text-gray-600">{{ $bill->party->name }}@if ($bill->reason) · {{ $bill->reason }}@endif</span></span>
                <span class="shrink-0 text-right text-sm"><span class="block font-semibold">{{ Money::show($bill->amount_paisa) }}</span><span @class(['block text-xs', 'text-amber-800' => $bill->duePaisa() > 0, 'text-emerald-700' => $bill->duePaisa() === 0])>{{ Words::paid($bill) }}</span></span></a></li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
