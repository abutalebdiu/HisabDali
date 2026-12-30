{{--
    M06.03 Input use: the section "মজুদ থেকে যা দিলেন" on the activity page
    (included from operations::activities.show with @includeIf). Shows the
    items of the activity's posted IU voucher, the cost only with
    core.ledger.ledger.view (FR-M06.03-16), and the link to add or change
    them (MSG-M06.03-11 as the hint). Written by hand.
--}}
@php
    use App\Modules\InputUse\Support\InputUses;
    use App\Modules\Stock\Support\StockQty;
    use App\Support\Display;
    use App\Support\Access\Access;

    $iuReady = InputUses::ready() && InputUses::offered($activity);
    $iuVoucher = $iuReady ? InputUses::current($activity) : null;
    $iuLines = $iuVoucher ? $iuVoucher->lines()->with(['item.baseUnit', 'item.packUnit', 'store'])->orderBy('line_no')->get() : collect();
    $iuBusiness = \App\Support\Access\CurrentBusiness::get();
    $iuCost = Access::allows('core.ledger.ledger.view');
    $iuCanChange = ! $activity->isCancelled()
        && Access::allows('agri.crop_cycle.activity.create')
        && ($iuVoucher === null || Access::allows('agri.crop_cycle.activity.update'));
@endphp

@if ($iuReady && ($iuVoucher || ! $activity->isCancelled()))
    <section class="card mt-4" aria-labelledby="iu-title">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h2 id="iu-title" class="font-semibold">{{ __('input_uses.section_title') }}</h2>
            @if ($iuCanChange)
                <a href="{{ route('panel.input_uses.edit', $activity) }}" class="btn-secondary">{{ $iuVoucher ? __('input_uses.edit') : __('input_uses.add') }}</a>
            @endif
        </div>

        @if ($iuLines->isEmpty())
            <p class="text-sm text-gray-600">{{ $iuCanChange ? __('input_uses.msg.hint') : __('input_uses.empty') }}</p>
        @else
            <ul class="divide-y text-sm">
                @foreach ($iuLines as $line)
                    <li class="py-2 flex flex-wrap justify-between gap-2">
                        <span>
                            <span class="font-medium">{{ $line->item?->name }}</span>
                            — {{ $line->item ? StockQty::text($line->item, $line->qty_base, $iuBusiness) : Display::quantity($line->qty) }}
                            @if ($line->store)<span class="text-gray-600"> · {{ $line->store->name }}</span>@endif
                        </span>
                        @if ($iuCost)
                            <span>{{ Display::money(\App\Modules\Stock\Support\Num::taka((int) $line->amount_paisa)) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-gray-500">
                {{ $iuVoucher->number }}
                @if ($iuCost) · {{ __('input_uses.fields.total') }} {{ Display::money(\App\Modules\Stock\Support\Num::taka($iuVoucher->total_paisa)) }}@endif
                @if (Route::has('panel.vouchers.show'))
                    <x-book-link :voucher="$iuVoucher" hide before="· " class="btn-link">{{ __('input_uses.view_voucher') }}</x-book-link>
                @endif
            </p>
        @endif
    </section>
@endif
