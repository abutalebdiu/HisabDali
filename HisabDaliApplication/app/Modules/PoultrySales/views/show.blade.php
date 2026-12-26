{{-- M57.04 One sale of a poultry farm. Needs $trade, $sale (PoultrySale or null), $due (what the buyer owes in all), $dealer, $message, $mayUndo, $maySell, $seesProfit. Added by hand (batch 35). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PoultrySales\Support\SaleWords; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Access\Access; use App\Support\Display;
    $line = $trade->lines->first(); $voucher = $trade->voucher; $undone = $trade->isUndone(); $eggs = $line?->what === 'eggs'; $birds = $line?->what === 'heads'; $what = $sale?->what ?? ($eggs ? 'eggs' : ($birds ? 'birds' : 'other'));
    $shares = $trade->livestock_unit_id === null && $eggs && $voucher ? $voucher->lines->where('line_kind', 'account')->whereNotNull('asset_id') : collect(); $title = SaleWords::what($trade, $sale);
    $lines = array_filter([
        'rate' => SaleWords::rate($sale), 'cut' => SaleWords::cut($sale), 'avg' => $birds && $line->heads && $line->qty ? __('poultry_sales.n_kg', ['n' => Display::quantity(round($line->qty / $line->heads, 2))]) : null, 'one_egg' => $eggs && $line->qty > 0 ? Money::show((int) round($trade->total_paisa / $line->qty)) : null,
        'total' => Money::show($trade->total_paisa), 'kept' => $trade->commission_paisa > 0 ? Money::show($trade->commission_paisa) : null, 'paid' => $voucher && ! $undone ? Money::show((int) $voucher->paid_paisa - $trade->commission_paisa) : null,
        'due' => $voucher && ! $undone && $voucher->duePaisa() > 0 ? Money::show($voucher->duePaisa()) : null, 'transport' => $trade->transport_paisa > 0 ? Money::show($trade->transport_paisa) : null,
    ]);
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.poultry_sales.index') }}" class="btn-link !px-0">← {{ __('poultry_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($trade->done_on), $trade->party?->name ?? __('poultry_sales.no_name'), SaleWords::from($trade), $trade->creator ? __('poultry_sales.show.by', ['name' => $trade->creator->name]) : null])) }}</p>
    @if ($undone)<p class="card mb-4 max-w-2xl text-sm text-red-700" role="status">{{ __('poultry_sales.show.undone', ['day' => Display::date($trade->undone_at->setTimezone('Asia/Dhaka')), 'name' => $trade->undoer?->name ?? '', 'reason' => $trade->undo_reason]) }}</p>@endif
    @if ($trade->wait_until)<p class="card mb-4 max-w-2xl text-sm text-red-700">{{ __('poultry_sales.show.waited', ['day' => Display::date($trade->wait_until), 'reason' => $trade->wait_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl text-sm">
        <dl class="divide-y divide-gray-100">@foreach ($lines as $key => $said)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => $key === 'total', 'text-amber-800' => $key === 'due', 'line-through' => $undone && $key === 'total'])><dt>{{ __('poultry_sales.show.'.$key) }}</dt><dd class="text-right">{{ $said }}</dd></div>@endforeach</dl>
        @if ($shares->isNotEmpty())<p class="mt-2 text-gray-600">{{ __('poultry_sales.show.shared') }}: {{ $shares->map(fn ($l) => $l->description.' '.Money::show((int) $l->amount_paisa))->implode(', ') }}</p>@if ($sale?->shared_from && ! $sale->shared_from->equalTo($trade->done_on))<p class="text-xs text-gray-500">{{ __('poultry_sales.show.since', ['from' => Display::date($sale->shared_from), 'to' => Display::date($trade->done_on)]) }}</p>@endif
        @elseif ($eggs && $trade->livestock_unit_id === null)<p class="mt-2 text-gray-600">{{ __('poultry_sales.show.not_shared') }}</p>@endif
        @if ($trade->note)<p class="mt-2 text-gray-700">{{ $trade->note }}</p>@endif
        @if ($due > 0 && ! $undone)<p class="mt-2 text-amber-800">{{ __('poultry_sales.show.party_due', ['name' => $trade->party->name, 'due' => Money::show($due)]) }}</p>@endif
        <p class="mt-2 flex flex-wrap gap-x-4">
            @if ($dealer && Route::has('panel.feed_dealers.show'))<a href="{{ route('panel.feed_dealers.show', $trade->party_id) }}" class="btn-link !px-0">{{ __('poultry_sales.show.dealer') }}</a>@endif
            @if ($due > 0 && ! $undone && Route::has('panel.collections.create') && Access::allows('core.sales.collection.create'))<a href="{{ route('panel.collections.create', ['party' => $trade->party_id]) }}" class="btn-link !px-0">{{ __('poultry_sales.collect') }}</a>@endif
            @if ($seesProfit && $trade->batch && Route::has('panel.poultry_profit.show'))<a href="{{ route('panel.poultry_profit.show', $trade->livestock_batch_id) }}" class="btn-link !px-0">{{ __('poultry_profit.title') }}</a>@endif
            @if ($voucher && VoucherAccess::canView($voucher->voucher_type))<a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link !px-0">{{ __('poultry_sales.show.details', ['number' => $voucher->number]) }}</a>@endif
        </p>
    </section>
    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('panel.poultry_sales.receipt', $trade) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('poultry_sales.show.receipt') }}</a>
        @if ($maySell)<a href="{{ route('panel.poultry_sales.create', ['what' => $what]) }}" class="btn-secondary">{{ __('poultry_sales.show.again') }}</a>@endif
    </div>
    @unless ($undone)
        <section class="card mb-4 max-w-2xl" data-copy><label for="message" class="font-semibold">{{ __('poultry_sales.show.message') }}</label>
            <textarea id="message" rows="7" readonly class="input mt-2 text-sm">{{ $message }}</textarea><p class="help">{{ __('poultry_sales.show.message_help') }}</p><button type="button" hidden class="btn-secondary mt-2" data-done="{{ __('poultry_sales.show.copied') }}">{{ __('poultry_sales.show.copy') }}</button></section>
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
        <details class="card max-w-2xl" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('poultry_sales.show.undo') }}</summary>
            <form method="POST" action="{{ route('panel.poultry_sales.undo', $trade) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('poultry_sales.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('poultry_sales.help.undo')" />
                <button type="submit" class="btn-danger">{{ __('poultry_sales.show.undo') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
