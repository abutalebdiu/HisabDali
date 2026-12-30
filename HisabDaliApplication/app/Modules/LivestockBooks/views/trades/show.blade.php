{{-- M30.02 One purchase, sale, home use or gift. Needs $trade, $of (unit, batch or null), $ofKey, $heads, $mayUndo, $mayTrade, $seesProfit. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\LivestockBooks\Models\LivestockTrade; use App\Modules\LivestockBooks\Support\TradeWords; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Display;
    $voucher = $trade->voucher; $who = $trade->batch ? $trade->batch->unit->asset->name.': '.$trade->batch->operation->title : ($trade->unitRow?->label() ?? __('livestock_books.together'));
    $money = $voucher !== null && in_array($trade->kind, [LivestockTrade::BUY, LivestockTrade::SALE], true); $side = $trade->kind; $title = __('livestock_books.trades.'.$trade->kind).': '.$who;
    $shares = $trade->livestock_unit_id === null && $voucher !== null ? $voucher->lines->where('line_kind', 'account')->whereNotNull('asset_id') : collect();
    $counted = $trade->kind === LivestockTrade::BUY && $trade->batch && $trade->lines->every(fn ($l) => $l->livestock_record_id === null);
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.livestock_books.trades.index') }}" class="btn-link !px-0">← {{ __('livestock_books.trades_title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($trade->done_on), $trade->party?->name, $trade->creator ? __('livestock_books.trade.by', ['name' => $trade->creator->name]) : null])) }}</p>
    @if ($trade->isUndone())<p class="card mb-4 max-w-2xl text-sm text-red-700" role="status">{{ __('livestock_books.trade.undone', ['day' => Display::date($trade->undone_at->setTimezone('Asia/Dhaka')), 'name' => $trade->undoer?->name ?? '', 'reason' => $trade->undo_reason]) }}</p>@endif
    @if ($trade->wait_until)<p class="card mb-4 max-w-2xl text-sm text-red-700">{{ __('livestock_books.trade.waited', ['day' => Display::date($trade->wait_until), 'reason' => $trade->wait_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl text-sm" aria-label="{{ __('livestock_books.parts.what') }}">
        <ul class="divide-y divide-gray-100">
            @foreach ($trade->lines as $line)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ TradeWords::line($line) ?: $who }}</span><span class="shrink-0">{{ $line->amount_paisa > 0 ? Money::show($line->amount_paisa) : __('livestock_books.trade.no_money') }}</span></li>@endforeach
            @if ($trade->total_paisa > 0)<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('livestock_books.trade.total') }}</span><span @class(['line-through' => $trade->isUndone()])>{{ Money::show($trade->total_paisa) }}</span></li>@endif
            @if ($money && ! $trade->isUndone())
                @if ($trade->commission_paisa > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('livestock_books.trade.kept') }}</span><span>{{ Money::show($trade->commission_paisa) }}</span></li>@endif
                @if ($trade->kept_paisa > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('livestock_books.kept_more') }}</span><span>{{ Money::show($trade->kept_paisa) }}</span></li>@endif
                <li class="flex justify-between gap-3 py-2"><span>{{ $voucher->lines->contains(fn ($l) => (bool) data_get($l->meta, 'before')) ? __('livestock_books.fields.before') : __('livestock_books.trade.paid_'.$side) }}</span><span>{{ Money::show((int) $voucher->paid_paisa - $trade->commission_paisa - $trade->kept_paisa) }}</span></li>
                @if ($voucher->duePaisa() > 0)<li class="flex justify-between gap-3 py-2 text-amber-800"><span>{{ __('livestock_books.trade.due_'.$side) }}</span><span>{{ Money::show($voucher->duePaisa()) }}</span></li>@endif
                @if ($trade->transport_paisa > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('livestock_books.trade.transport') }}</span><span>{{ Money::show($trade->transport_paisa) }}</span></li>@endif
                @foreach (['toll', 'broker'] as $cost)@if ($trade->{$cost.'_paisa'} > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('livestock_books.fields.'.$cost) }}</span><span>{{ Money::show($trade->{$cost.'_paisa'}) }}</span></li>@endif @endforeach
            @endif
        </ul>
        @if ($voucher && $trade->kind === LivestockTrade::HOME)<p class="mt-2 text-gray-600">{{ __('livestock_books.trade.home') }}</p>@endif
        @if ($shares->isNotEmpty())<p class="mt-2 text-gray-600">{{ __('livestock_books.trade.shared') }}: {{ $shares->map(fn ($l) => $l->description.' '.Money::show((int) $l->amount_paisa))->implode(', ') }}</p>@endif
        @if ($counted)<p class="mt-2 text-gray-600">{{ __('livestock_books.trade.counted') }}</p>@endif
        @if ($trade->note)<p class="mt-2 text-gray-700">{{ $trade->note }}</p>@endif
        @if ($heads)<p class="mt-2">{{ __('livestock_books.trade.left') }}: {{ __($heads->estimated ? 'livestock_books.about' : 'livestock_books.alive', ['n' => Display::number($heads->alive)]) }}</p>@endif
        <p class="mt-2 flex flex-wrap gap-x-4">
            @if ($voucher && VoucherAccess::canView($voucher->voucher_type))<a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link !px-0">{{ __('livestock_books.trade.voucher', ['number' => $voucher->number]) }}</a>@endif
            @if ($of && $seesProfit)<a href="{{ route('panel.livestock_books.one', $ofKey) }}" class="btn-link !px-0">{{ __('livestock_books.title') }}</a>@endif
        </p>
    </section>
    @if ($mayTrade)<p class="mb-4"><a href="{{ route('panel.livestock_books.trades.create', array_filter(['kind' => $trade->kind, 'of' => $heads && $heads->alive < 1 ? null : $ofKey, 'what' => $trade->lines->first()->what, 'party' => $trade->party_id])) }}" class="btn-secondary">{{ __('livestock_books.trade.again') }}</a></p>@endif
    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('livestock_books.trade.undo') }}</summary>
            <form method="POST" action="{{ route('panel.livestock_books.trades.undo', $trade) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('livestock_books.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('livestock_books.help.undo')" />
                <button type="submit" class="btn-danger">{{ __('livestock_books.trade.undo') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
