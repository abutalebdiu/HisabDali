{{--
    M33.02 Income, expense and profit of one asset (plot, machine or store).
    Added by hand. A plot shows one row per crop cycle and the row "জমির নিজের
    আয়-খরচ" (FR-M33.02-03), profit per শতাংশ (FR-M33.02-04) and the stock held
    from its cycles; every asset shows its figures by account. Purchase cost
    and own-use hire are not included (MSG-M33.02-04); depreciation that was
    posted (M33.05, batch 25) stands on lines of its own under the sum before it.
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
@endphp
<x-layouts.panel :title="__('profit_loss.asset.title', ['name' => $asset->name])">
    @if ($backUrl)
        <a href="{{ $backUrl }}" class="btn-link !px-0">← {{ $asset->label() }}</a>
    @endif
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('profit_loss.asset.title', ['name' => $asset->name]) }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('profit_loss.asset.intro_'.($group ?? 'other')) }}</p>

    @include('profit_loss::profit_loss.partials.period', ['action' => route('panel.profit_loss.asset', $asset), 'keep' => []])

    @if ($totals)
        @include('profit_loss::profit_loss.partials.cards', ['totals' => $totals])
        @include('profit_loss::profit_loss.partials.wear', ['totals' => $totals, 'wear' => $wear])

        @if ($perDec !== null)
            <p class="text-sm text-gray-700 mb-3">{{ __('profit_loss.asset.per_dec', ['amount' => \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($perDec))]) }}</p>
        @endif

        @if ($group === 'plot' && $rows !== [])
            <ul class="card !p-0 divide-y divide-gray-100 mb-4">
                @foreach ($rows as $row)
                    @php $l = $row['key'] ? ($labels[$row['key']] ?? null) : null; @endphp
                    <li class="px-4 py-3 text-sm">
                        <div class="flex justify-between gap-2">
                            <span class="font-medium min-w-0 truncate">
                                @if ($row['key'] === null){{ __('profit_loss.asset.own_row') }}
                                @else<a href="{{ route('panel.profit_loss.index', ['operation_id' => $row['key']]) }}" class="hover:underline">{{ $l['code'] ?? '' }} {{ $l['label'] ?? '' }}</a>@endif
                            </span>
                            <span @class(['shrink-0 font-semibold', 'text-red-700' => $row['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['profit'])) }}</span>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('profit_loss.cards.income') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['income'])) }} · {{ __('profit_loss.cards.expense') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['expense'])) }}</p>
                        @if ($row['key'])
                            @include('profit_loss::profit_loss.partials.stock', ['items' => $stock[$row['key']] ?? []])
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <h2 class="font-semibold mb-2">{{ __('profit_loss.by_account') }}</h2>
        @include('profit_loss::profit_loss.partials.sections', ['sections' => $sections, 'period' => $period])

        <p class="text-xs text-gray-500">{{ __($wear['depreciation'] === 0 && $wear['sale'] === 0 ? 'profit_loss.asset.not_included' : 'profit_loss.asset.not_included_worn') }}</p>
    @endif
</x-layouts.panel>
