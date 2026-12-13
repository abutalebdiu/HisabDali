{{--
    M08.05 Other use of crop on the crop cycle (PG-A22 summary tab, included
    from crop_cycles::_tab_summary with @includeIf): the landlord share card
    of a borga cycle (MSG-M08.05-09, FR-M08.05-07) with "মালিকের ভাগ দিন",
    and the other uses of the cycle's crop by kind (FR-M08.05-15).
    Written by hand.
--}}
@php
    use App\Modules\CropUses\Support\CropUses;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;
    use App\Support\Display;
    use App\Support\Access\Access;

    $cuShare = CropUses::share($cycle);
    $cuUses = Access::allows('agri.harvest.other_use.view') ? CropUses::forCycle($cycle) : [];
    $cuKinds = (array) __('crop_uses.kinds');
    $cuBusiness = \App\Support\Access\CurrentBusiness::get();
    $cuItem = $cuShare['item'] ?? null;
    $cuText = fn (?int $q) => $q === null ? '—' : ($cuItem ? StockQty::text($cuItem, Num::format($q, 3), $cuBusiness) : Display::quantity(Num::format($q, 3)));
@endphp

@if ($cuShare || $cuUses !== [])
    <section class="card mt-4" aria-labelledby="cu-title">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h2 id="cu-title" class="font-semibold">{{ __('crop_uses.title') }}</h2>
            <div class="flex flex-wrap gap-2">
                @allowed('agri.harvest.other_use.create')
                    @if ($cuShare)
                        <a href="{{ route('panel.crop_uses.create', ['use_kind' => 'landlord_share', 'operation_id' => $cycle->id]) }}" class="btn-primary">{{ __('crop_uses.give_share') }}</a>
                    @endif
                    <a href="{{ route('panel.crop_uses.create', ['operation_id' => $cycle->id]) }}" class="btn-secondary">{{ __('crop_uses.add') }}</a>
                @endallowed
            </div>
        </div>

        @if ($cuShare)
            <p class="text-sm">{{ __('crop_uses.msg.share_status', ['party' => $cuShare['party'], 'due' => $cuText($cuShare['due']), 'given' => $cuText($cuShare['given']), 'remaining' => $cuText($cuShare['still'])]) }}</p>
            @if ($cuShare['due'] !== null && $cuShare['given'] > $cuShare['due'])
                <p class="text-sm font-medium text-amber-800">{{ __('crop_uses.over_given') }}</p>
            @endif
        @endif

        @if ($cuUses !== [])
            <dl class="mt-2 grid grid-cols-[1fr_auto_auto] gap-x-4 gap-y-1 text-sm">
                @foreach ($cuUses as $kind => $row)
                    <dt>
                        @allowed('agri.harvest.other_use.view')
                            <a href="{{ route('panel.crop_uses.index', ['use_kind' => $kind, 'operation_id' => $cycle->id]) }}" class="btn-link">{{ $cuKinds[$kind] ?? $kind }}</a>
                        @endallowed
                    </dt>
                    <dd class="text-right">{{ $cuItem ? StockQty::text($cuItem, $row['qty'], $cuBusiness) : Display::quantity($row['qty']) }}</dd>
                    <dd class="text-right">{{ Display::money(Num::taka($row['amount'])) }}</dd>
                @endforeach
            </dl>
        @endif
    </section>
@endif
