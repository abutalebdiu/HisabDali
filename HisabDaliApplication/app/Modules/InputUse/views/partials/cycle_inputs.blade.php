{{--
    M06.03 Input use: inputs used on a crop cycle (FR-M06.03-17), on the
    summary tab of the cycle (included from crop_cycles::_tab_summary with
    @includeIf). Quantity by item and per decimal of the cycle's area; the
    cost and the cost by heading only with core.ledger.ledger.view.
    Written by hand.
--}}
@php
    use App\Modules\InputUse\Support\InputUses;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;
    use App\Support\Display;
    use App\Support\Access\Access;

    $iuData = InputUses::ready() ? InputUses::forCycle($cycle) : ['items' => [], 'headings' => [], 'total' => 0];
    $iuCost = Access::allows('core.ledger.ledger.view');
    $iuArea = $cycle->area_dec !== null ? Num::parse((string) $cycle->area_dec, Num::QTY) : 0;
    $iuBusiness = \App\Support\Access\CurrentBusiness::get();
@endphp

@if ($iuData['items'] !== [])
    <section class="card mt-4" aria-labelledby="iu-cycle-title">
        <h2 id="iu-cycle-title" class="font-semibold mb-2">{{ __('input_uses.title') }}</h2>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('input_uses.by_item') }}</th>
                        <th class="text-right">{{ __('input_uses.used_total') }}</th>
                        @if ($iuArea > 0)<th class="text-right">{{ __('input_uses.fields.per_area') }}</th>@endif
                        @if ($iuCost)<th class="text-right">{{ __('input_uses.fields.amount') }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($iuData['items'] as $row)
                        @php
                            $qtyMilli = Num::parse($row['qty_base'], Num::QTY);
                            $perArea = $iuArea > 0 ? Num::format(Num::mulDiv($qtyMilli, 1000, $iuArea), 3) : null;
                        @endphp
                        <tr>
                            <td>{{ $row['item']->name }}</td>
                            <td class="text-right">{{ StockQty::text($row['item'], $row['qty_base'], $iuBusiness) }}</td>
                            @if ($iuArea > 0)<td class="text-right">{{ Display::quantity($perArea) }} {{ $row['item']->unitSymbol() }}</td>@endif
                            @if ($iuCost)<td class="text-right">{{ Display::money(Num::taka($row['amount'])) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
                @if ($iuCost)
                    <tfoot>
                        <tr>
                            <th>{{ __('input_uses.fields.total') }}</th>
                            <td></td>
                            @if ($iuArea > 0)<td></td>@endif
                            <th class="text-right">{{ Display::money(Num::taka($iuData['total'])) }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($iuCost && $iuData['headings'] !== [])
            <h3 class="mt-3 text-sm font-medium text-gray-700">{{ __('input_uses.by_heading') }}</h3>
            <dl class="grid grid-cols-[1fr_auto] gap-x-4 text-sm">
                @foreach ($iuData['headings'] as $heading => $amount)
                    <dt>{{ $heading }}</dt>
                    <dd class="text-right">{{ Display::money(Num::taka($amount)) }}</dd>
                @endforeach
            </dl>
        @endif
    </section>
@endif
