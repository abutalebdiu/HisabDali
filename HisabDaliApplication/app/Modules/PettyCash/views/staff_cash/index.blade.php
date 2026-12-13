{{--
    M13.17 Staff cash: who holds how much on 1130 স্টাফের হাতে অগ্রিম, largest first,
    each with MSG-M13.17-02 and the open advances (settle button per advance). Added
    by hand. One card per person on phones, a table of open advances on wider screens.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    $hasVoucherPage = \Illuminate\Support\Facades\Route::has('panel.vouchers.show');
@endphp
<x-layouts.panel :title="__('petty_cash.staff.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('petty_cash.staff.title') }}</h1>
        @allowed('core.ledger.staff.advance')
        <a href="{{ route('panel.staff_cash.advance') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('petty_cash.staff.give_advance') }}</a>
        @endallowed
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('petty_cash.staff.intro') }}</p>

    <div class="card !p-4 mb-4 max-w-sm">
        <p class="text-xs text-gray-500">{{ __('petty_cash.staff.total') }}</p>
        <p class="text-lg font-semibold mt-0.5">{{ Money::show($total) }}</p>
    </div>

    @if ($holdings === [])
        <p class="card text-gray-600">{{ __('petty_cash.staff.none') }}</p>
    @else
        <ul class="space-y-3 mb-6">
            @foreach ($holdings as $row)
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-semibold">{{ $row['party']->name }}</span>
                        <span @class(['text-lg font-semibold', 'text-red-700' => $row['balance'] < 0])>{{ Money::show($row['balance']) }}</span>
                    </div>
                    @if ($row['balance'] > 0)
                        <p class="text-sm text-amber-700 mt-1">{{ __('petty_cash.msg.open_advance', ['name' => $row['party']->name, 'amount' => Money::show($row['balance'])]) }}</p>
                    @endif
                    @if ($row['oldest'])
                        <p class="text-xs text-gray-500 mt-1">{{ __('petty_cash.staff.since', ['date' => Display::date(\Carbon\CarbonImmutable::parse($row['oldest']))]) }}</p>
                    @endif
                    @if ($row['advances']->isNotEmpty())
                        <ul class="mt-2 divide-y divide-gray-100">
                            @foreach ($row['advances'] as $advance)
                                <li class="py-2 flex flex-wrap items-center gap-2">
                                    <span class="min-w-0 flex-1 text-sm">
                                        @if ($hasVoucherPage)<a href="{{ route('panel.vouchers.show', $advance) }}" class="font-medium hover:underline">{{ $advance->number }}</a>@else<span class="font-medium">{{ $advance->number }}</span>@endif
                                        · {{ Display::date($advance->voucher_date) }} · {{ $advance->notes }}
                                        <span class="block text-xs text-gray-500">{{ __('petty_cash.staff.open_of', ['open' => Money::show($advance->open_paisa), 'amount' => Money::show((int) $advance->total_paisa)]) }}</span>
                                    </span>
                                    @allowed('core.ledger.staff.settle')
                                    <a href="{{ route('panel.staff_cash.settle', $advance) }}" class="btn-secondary !py-1.5 text-sm">{{ __('petty_cash.staff.settle_btn') }}</a>
                                    @endallowed
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($advances->isNotEmpty())
        <section class="hidden sm:block card !p-0 overflow-x-auto" aria-labelledby="open-advances">
            <h2 id="open-advances" class="font-semibold px-4 pt-4 pb-2">{{ __('petty_cash.staff.open_advances') }}</h2>
            <table class="table w-full">
                <thead>
                    <tr>
                        <th>{{ __('petty_cash.staff.number') }}</th>
                        <th>{{ __('petty_cash.advance.given_on') }}</th>
                        <th>{{ __('petty_cash.advance.party_id') }}</th>
                        <th>{{ __('petty_cash.advance.purpose') }}</th>
                        <th class="text-right">{{ __('petty_cash.advance.amount') }}</th>
                        <th class="text-right">{{ __('petty_cash.staff.open') }}</th>
                        <th><span class="sr-only">{{ __('ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($advances as $advance)
                        <tr>
                            <td>@if ($hasVoucherPage)<a href="{{ route('panel.vouchers.show', $advance) }}" class="hover:underline">{{ $advance->number }}</a>@else{{ $advance->number }}@endif</td>
                            <td>{{ Display::date($advance->voucher_date) }}</td>
                            <td>{{ $advance->party?->name }}</td>
                            <td>{{ $advance->notes }}</td>
                            <td class="text-right">{{ Money::show((int) $advance->total_paisa) }}</td>
                            <td class="text-right font-semibold">{{ Money::show($advance->open_paisa) }}</td>
                            <td class="text-right">
                                @allowed('core.ledger.staff.settle')
                                <a href="{{ route('panel.staff_cash.settle', $advance) }}" class="btn-link">{{ __('petty_cash.staff.settle_btn') }}</a>
                                @endallowed
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.panel>
