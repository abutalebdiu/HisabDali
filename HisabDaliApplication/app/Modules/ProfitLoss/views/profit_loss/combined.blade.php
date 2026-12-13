{{--
    M13.06 "সব ব্যবসা মিলিয়ে" (PG-A14, FR-M13.06-13, -14). Added by hand.
    One row per business where the person is an active member: figures where
    they own it or may see profit there, "—" elsewhere; the total adds only
    their own businesses; the inter-business check (3040, pair by pair).
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
@endphp
<x-layouts.panel :title="__('profit_loss.combined.title')">
    <a href="{{ route('panel.profit_loss.index') }}" class="btn-link !px-0">← {{ __('profit_loss.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('profit_loss.combined.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('profit_loss.combined.intro') }}</p>

    @include('profit_loss::profit_loss.partials.period', ['action' => route('panel.profit_loss.combined'), 'keep' => []])

    @unless ($period['error'])
        <ul class="grid gap-3 sm:grid-cols-2 mb-4">
            @foreach ($rows as $row)
                <li @class(['card !p-4', 'border-emerald-300' => $row['business']->getKey() === $currentId])>
                    <div class="flex justify-between gap-2">
                        <span class="font-medium truncate">{{ $row['business']->name }}</span>
                        <span class="text-xs rounded-full bg-gray-100 text-gray-700 px-2 py-0.5 shrink-0">{{ $row['owner'] ? __('profit_loss.combined.owner') : ($row['role']?->name ?? '') }}</span>
                    </div>
                    @if ($row['figures'])
                        <p class="mt-1 text-sm">{{ __('profit_loss.cards.income') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['figures']['income'])) }} · {{ __('profit_loss.cards.expense') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['figures']['expense'])) }}</p>
                        <p @class(['text-lg font-semibold', 'text-emerald-700' => $row['figures']['profit'] >= 0, 'text-red-700' => $row['figures']['profit'] < 0])>{{ $row['figures']['profit'] < 0 ? __('profit_loss.cards.loss') : __('profit_loss.cards.profit') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) (abs($row['figures']['profit']))) }}</p>
                        @unless ($row['owner'])
                            <p class="text-xs text-gray-500 mt-1">{{ __('profit_loss.msg.not_owner') }}</p>
                        @endunless
                    @else
                        <p class="mt-1 text-sm text-gray-500">—</p>
                    @endif
                </li>
            @endforeach
        </ul>

        <section class="card">
            <h2 class="font-semibold">{{ __('profit_loss.combined.own_total') }}</h2>
            <p class="text-sm mt-1">{{ __('profit_loss.msg.own_total', ['count' => Display::number($ownedCount), 'amount' => \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($total['profit']))]) }}</p>
            <p class="text-xs text-gray-500">{{ __('profit_loss.cards.income') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($total['income'])) }} · {{ __('profit_loss.cards.expense') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($total['expense'])) }}</p>
            @if ($ownedCount > 1)
                <p @class(['mt-2 text-sm', 'text-emerald-700' => $inter['difference'] === 0 && $inter['pairs'] === [], 'text-amber-800' => $inter['pairs'] !== []])>
                    {{ $inter['pairs'] === [] ? __('profit_loss.combined.inter_ok') : __('profit_loss.msg.inter_business_mismatch', ['amount' => \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) (abs($inter['difference'])))]) }}
                </p>
            @endif
        </section>
    @endunless
</x-layouts.panel>
