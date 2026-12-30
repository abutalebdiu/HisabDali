{{-- M85.04 One harvest: what came out, its slips, its costs. Needs $sale, $left, $costs, $names, $payments, $payment, $today, $formKey, $arot, $maySell, $mayUndo, $mayCollect. Added by hand (batch 47). --}}
@php
    use App\Modules\FishSales\Models\FishSale; use App\Modules\FishSales\Support\FishSales; use App\Modules\FishSales\Support\FishWords; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display;
    $undone = $sale->isUndone(); $standing = $sale->slips->reject(fn ($s) => $s->isUndone()); $open = array_sum($left); $sent = $sale->isArot() && $sale->state === FishSale::SENT; $kg = FishSales::kilos($sale); $costSum = array_sum(array_map(fn ($c) => (int) $c['voucher']->total_paisa, $costs)); $title = __('fish_sales.kinds.'.$sale->kind).': '.FishWords::kg($kg);
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.fish_sales.index') }}" class="btn-link !px-0">← {{ __('fish_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([__('fish_sales.number', ['n' => $sale->number()]), Display::date($sale->done_on), $sale->party?->name, $sale->creator ? __('fish_sales.by_name', ['name' => $sale->creator->name]) : null])) }}</p>
    @if ($undone)<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('fish_sales.undone', ['day' => Display::date($sale->undone_at->setTimezone('Asia/Dhaka')), 'name' => $sale->undoer?->name ?? '', 'reason' => $sale->undo_reason]) }}</p>@endif
    @if ($sale->wait_until)<p class="card mb-4 max-w-3xl text-sm text-red-700">{{ __('fish_sales.waited', ['day' => Display::date($sale->wait_until), 'reason' => $sale->wait_reason]) }}</p>@endif
    @if ($sent && ! $undone)
        <section class="card mb-4 max-w-3xl border-amber-300"><p class="mb-2 text-sm">{{ __($standing->isEmpty() ? 'fish_sales.slip.wait' : 'fish_sales.slip.wait_more', ['kg' => FishWords::kg($open)]) }}</p>
            @if ($maySell)<a href="{{ route('panel.fish_sales.slips.create', $sale) }}" class="btn-primary">{{ __('fish_sales.slip.title') }}</a>@endif</section>
    @endif
    <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('fish_sales.parts.what') }}">
        <ul class="divide-y divide-gray-100">@foreach ($sale->rows as $r)<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">{{ FishWords::fish($r) }}</span><span class="block text-xs text-gray-600">{{ $names[(string) $r->livestock_batch_id] }}</span></span><span class="shrink-0 text-right">{{ FishWords::kg($r->kg) }}@if (($m = FishWords::maund($r->kg)) !== '')<span class="block text-xs text-gray-600">{{ $m }}</span>@endif<span class="block text-xs text-gray-600">{{ FishWords::pieces($r) ?: __('fish_sales.no_pieces') }}</span></span></li>@endforeach</ul>
        @if ($sale->crates || $sale->carried_by)<p class="mt-2 text-gray-700">{{ implode(' · ', array_filter([$sale->crates ? __('fish_sales.n_crates', ['n' => Display::number($sale->crates)]) : null, $sale->carried_by])) }}</p>@endif
        @if ($sale->note)<p class="mt-2 text-gray-700">{{ $sale->note }}</p>@endif
        @if ($sale->isArot() && ! $sent && ! $undone && $open != 0)<p class="mt-2 text-amber-900">{{ __($open > 0 ? 'fish_sales.lost' : 'fish_sales.gained', ['kg' => FishWords::kg(abs($open))]) }}</p>@endif
        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.fish_sales.receipt', $sale) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __($sale->isArot() ? 'fish_sales.receipt.chalan' : 'fish_sales.receipt.title') }}</a>@if ($arot)<a href="{{ route('panel.fish_arots.show', $sale->party_id) }}" class="btn-link">{{ __('fish_sales.arot_account') }}</a>@endif</p>
    </section>

    @foreach ($sale->slips as $slip)
        @php $gone = $slip->isUndone(); @endphp
        @continue($slip->total_paisa === 0)
        <section @class(['card mb-4 max-w-3xl text-sm', 'opacity-70' => $gone]) aria-label="{{ __('fish_sales.slip.name') }}">
            @if ($sale->isArot())<h2 class="font-semibold">{{ __('fish_sales.slip.name') }}{{ $slip->slip_no ? ' '.$slip->slip_no : '' }} · {{ Display::date($slip->sold_on) }}</h2>@endif
            @if ($gone && ! $undone)<p class="text-red-700">{{ __('fish_sales.undone', ['day' => Display::date($slip->undone_at->setTimezone('Asia/Dhaka')), 'name' => $slip->undoer?->name ?? '', 'reason' => $slip->undo_reason]) }}</p>@endif
            <ul class="divide-y divide-gray-100">
                @foreach ($slip->rows->sortBy('row.line_no') as $p)<li class="flex justify-between gap-3 py-2"><span>{{ FishWords::fish($p->row) }} {{ FishWords::kg($p->kg) }}@if (($rate = FishWords::rate($p)) !== '')<span class="block text-xs text-gray-600">{{ $rate }}</span>@endif</span><span>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach
                <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __($sale->kind === FishSale::HOME ? 'fish_sales.worth' : 'fish_sales.sum') }}</span><span @class(['line-through' => $gone])>{{ Money::show($slip->total_paisa) }}</span></li>
                @if ($slip->commission_paisa > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('fish_sales.commission') }}{{ $slip->commission_pct ? ' ('.Display::quantity($slip->commission_pct).'%)' : '' }}</span><span>− {{ Money::show($slip->commission_paisa) }}</span></li>@endif
                @foreach ((array) $slip->kept as $part => $paisa)<li class="flex justify-between gap-3 py-2"><span>{{ __('livestock_books.kept.'.$part) }}</span><span>− {{ Money::show((int) $paisa) }}</span></li>@endforeach
                @if ($sale->kind !== FishSale::HOME)<li class="flex justify-between gap-3 py-2"><span>{{ __('fish_sales.paid') }}</span><span>{{ Money::show($slip->paid_paisa) }}</span></li>
                @if ($slip->duePaisa() > 0)<li class="flex justify-between gap-3 py-2 text-amber-800"><span>{{ __('fish_sales.due') }}</span><span>{{ Money::show($slip->duePaisa()) }}</span></li>@endif @endif
            </ul>
            @if ($slip->kept_note || $slip->note)<p class="mt-2 text-gray-700">{{ implode(' · ', array_filter([$slip->kept_note, $slip->note])) }}</p>@endif
            <p class="mt-2 flex flex-wrap gap-x-4 text-xs">@foreach ($slip->trades as $one)@if ($one->trade->voucher && VoucherAccess::canView($one->trade->voucher->voucher_type))<a href="{{ route('panel.vouchers.show', $one->trade->voucher) }}" class="btn-link !px-0">{{ __('fish_sales.books', ['pond' => $names[(string) $one->livestock_batch_id] ?? '', 'number' => $one->trade->voucher->number]) }}</a>@endif @endforeach
                @if (! $gone && $slip->duePaisa() > 0 && $mayCollect && $sale->party_id)<a href="{{ route('panel.collections.create', ['party' => $sale->party_id]) }}" class="btn-link !px-0">{{ __('fish_sales.collect') }}</a>@endif</p>
            @if ($sale->isArot() && ! $gone && $mayUndo)@include('fish_sales::_undo', ['url' => route('panel.fish_sales.slips.undo', [$sale, $slip]), 'word' => __('fish_sales.slip.undo'), 'help' => __('fish_sales.help.slip_undo'), 'id' => 'slip_'.$loop->index])@endif
        </section>
    @endforeach

    @if ($costs !== [] || $maySell)
        <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('fish_sales.parts.costs') }}"><h2 class="font-semibold">{{ __('fish_sales.parts.costs') }}@if ($costSum > 0): {{ Money::show($costSum) }}@endif</h2>
            @if ($costs !== [])<ul class="divide-y divide-gray-100">@foreach ($costs as $c)<li class="flex justify-between gap-3 py-2"><span>{{ $c['parts'] === null ? $c['voucher']->lines->where('line_kind', 'account')->map(fn ($l) => $l->description.' '.Money::show((int) $l->amount_paisa))->implode(', ') : collect($c['parts'])->map(fn ($paisa, $part) => __('fish_sales.costs.'.$part).' '.Money::show((int) $paisa))->implode(', ') }}<span class="block text-xs text-gray-600">{{ $names[$c['batch_id']] ?? '' }}@if (VoucherAccess::canView('expense')) · <a href="{{ route('panel.vouchers.show', $c['voucher']) }}" class="underline">{{ $c['voucher']->number }}</a>@endif</span></span><span>{{ Money::show((int) $c['voucher']->total_paisa) }}</span></li>@endforeach</ul>@endif
            @if ($maySell)<details class="mt-2" @if ($errors->has('costs*') || $errors->has('cost_day') || $errors->has('cost_account_id')) open @endif><summary class="cursor-pointer font-medium text-emerald-700">+ {{ __('fish_sales.add_cost') }}</summary>
                <form method="POST" action="{{ route('panel.fish_sales.cost', $sale) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                    <p class="help">{{ __('fish_sales.help.costs') }}</p><div class="sm:w-1/2"><x-form.date name="cost_day" :label="__('fish_sales.fields.cost_day')" :value="$today" :max="$today" required /></div>
                    @include('fish_sales::_costs')<button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>@endif
        </section>
    @endif
    @if ($mayUndo)<section class="max-w-3xl">@include('fish_sales::_undo', ['url' => route('panel.fish_sales.undo', $sale), 'word' => __('fish_sales.undo'), 'help' => __('fish_sales.help.undo'), 'id' => 'sale'])</section>@endif
</x-layouts.panel>
