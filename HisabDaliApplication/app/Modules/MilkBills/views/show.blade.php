{{-- M58.05 One bill. Needs $bill, $money (BillMoney), $lines, $message, $mayUndo, $shares. Added by hand (batch 36). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MilkBills\Support\BillPaper; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Access\Access; use App\Support\Display;
    $undone = $bill->isUndone(); $voucher = $bill->trade->voucher; $party = $bill->customer->party; $l = fn ($v) => __('dairy_milk.litre', ['n' => Display::quantity($v)]); $before = $money['due'] - $money['owed'];
    $said = array_filter(['litres' => $l($bill->litres), 'gross' => $bill->less_paisa > 0 ? Money::show($bill->gross_paisa) : null, 'less' => $bill->less_paisa > 0 ? '− '.Money::show($bill->less_paisa).($bill->less_note ? ' ('.$bill->less_note.')' : '') : null, 'total' => Money::show($bill->total_paisa)]
        + ($undone ? [] : ['paid' => Money::show($money['paid']), 'owed' => Money::show($money['owed']), 'before' => $before > 0 ? Money::show($before) : null, 'due' => $before > 0 ? Money::show($money['due']) : null, 'ahead' => $money['due'] < 0 ? Money::show(-$money['due']) : null]));
@endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.milk_bills.index', ['month' => $bill->to_on->format('Y-m')]) }}" class="btn-link !px-0">← {{ __('milk_bills.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl"><a class="hover:underline" href="{{ route('panel.milk_customers.show', $bill->customer) }}">{{ $party->name }}</a></h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([BillPaper::period($bill), $voucher ? __('milk_bills.number', ['number' => $voucher->number]) : null, $bill->creator ? __('milk_bills.by', ['name' => $bill->creator->name]) : null])) }}</p>
    @if ($undone)<p class="card mb-4 max-w-2xl text-sm text-red-700" role="status">{{ __('milk_bills.undone', ['day' => Display::date($bill->trade->undone_at->setTimezone('Asia/Dhaka')), 'reason' => $bill->trade->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl"><dl class="divide-y divide-gray-100 text-sm">@foreach ($said as $k => $v)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => in_array($k, ['total', 'due'], true), 'text-amber-800' => $k === 'owed' && $money['owed'] > 0, 'line-through' => $undone && $k === 'total'])><dt>{{ __('milk_bills.columns.'.$k) }}</dt><dd class="text-right">{{ $v }}</dd></div>@endforeach</dl>
        @unless ($undone)<p class="help">{{ __('milk_bills.help.paid') }}</p>@endunless
        @unless ($undone)<div class="mt-3 flex flex-wrap gap-2">
            @if ($money['due'] > 0 && Access::allows('core.sales.collection.create'))<a href="{{ route('panel.collections.create', ['party' => $party->getKey()]) }}" class="btn-primary">{{ __('milk_bills.collect') }}</a>@endif
            <a href="{{ route('panel.milk_bills.print', $bill) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('milk_bills.print') }}</a>
            @if ($money['due'] > 0 && $party->mobile && Access::allows('core.party.reminder.create'))<a href="{{ route('panel.parties.reminder_create', ['party' => [$party->getKey()]]) }}" class="btn-secondary">{{ __('milk_bills.remind') }}</a>@endif
        </div>@endunless
        @if ($voucher && VoucherAccess::canView($voucher->voucher_type))<p class="mt-2"><a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link !px-0">{{ __('milk_bills.details') }}</a></p>@endif
    </section>
    @if ($lines !== [])<section class="card mb-4 max-w-2xl overflow-x-auto"><h2 class="mb-2 font-semibold">{{ __('milk_bills.by_day') }}</h2>@include('milk_bills::partials.lines', ['rows' => $lines])</section>@endif
    @if ($shares->isNotEmpty() && ! $undone)<section class="card mb-4 max-w-2xl text-sm"><h2 class="font-semibold">{{ __('milk_bills.shares') }}</h2><p class="mt-1">{{ $shares->map(fn ($s) => $s->description.' '.Money::show((int) $s->amount_paisa))->implode(', ') }}</p><p class="help">{{ __('milk_bills.help.shares') }}</p></section>@endif
    @unless ($undone)
        <section class="card mb-4 max-w-2xl" data-copy><label for="message" class="font-semibold">{{ __('milk_bills.message.title') }}</label>
            <textarea id="message" rows="8" readonly class="input mt-2 text-sm">{{ $message }}</textarea><p class="help">{{ __('milk_bills.message.help') }}</p><button type="button" hidden class="btn-secondary mt-2" data-done="{{ __('milk_bills.message.copied') }}">{{ __('milk_bills.message.copy') }}</button></section>
        <script>
            (() => {
                const box = document.querySelector('[data-copy]'), button = box?.querySelector('button');
                if (!button || !navigator.clipboard) return;
                button.hidden = false;
                button.addEventListener('click', () => navigator.clipboard.writeText(box.querySelector('textarea').value).then(() => { button.textContent = button.dataset.done; }));
            })();
        </script>
    @endunless
    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('milk_bills.undo') }}</summary>
            <form method="POST" action="{{ route('panel.milk_bills.undo', $bill) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('milk_bills.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('milk_bills.help.undo')" />
                <button type="submit" class="btn-danger">{{ __('milk_bills.undo') }}</button></form>
        </details>
    @endif
</x-layouts.panel>
