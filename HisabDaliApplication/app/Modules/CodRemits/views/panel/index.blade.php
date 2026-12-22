{{-- M18.07 Who still has the money of online orders, what was handed over, and the differences (/panel/cod_remits). Needs $tab, $holders, $remits, $short, $drafts. Added by hand (batch 16). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use App\Modules\CodRemits\Controllers\CodRemitController;
    $day = fn ($at) => Display::digits($at->timezone('Asia/Dhaka')->format('d-m-Y'));
@endphp
<x-layouts.panel :title="__('cod_remit.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('cod_remit.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('cod_remit.intro') }}</p>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach (CodRemitController::TABS as $key)
            <a href="{{ route('panel.cod_remits.index', ['tab' => $key]) }}" @class(['rounded-full px-3 py-1.5', 'bg-emerald-600 text-white' => $tab === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>{{ __('cod_remit.tabs.'.$key) }}@if ($key === 'remits' && $drafts > 0) ({{ __('cod_remit.drafts', ['count' => Display::number($drafts)]) }})@endif</a>
        @endforeach
    </nav>

    @if ($tab === 'who')
        @if ($holders->isEmpty())
            <p class="card text-gray-600">{{ __('cod_remit.nobody') }}</p>
        @else
            <dl class="mb-4 grid max-w-xl gap-3 sm:grid-cols-2">
                <div class="card"><dt class="text-sm text-gray-600">{{ __('cod_remit.all_out') }}</dt><dd class="text-xl font-semibold">{{ Money::show((int) $holders->sum('paisa')) }}</dd></div>
                <div class="card"><dt class="text-sm text-gray-600">{{ __('cod_remit.late_out') }}</dt><dd @class(['text-xl font-semibold', 'text-rose-700' => $holders->sum('late_paisa') > 0])>{{ Money::show((int) $holders->sum('late_paisa')) }}</dd></div>
            </dl>
            <ul class="space-y-3">
                @foreach ($holders as $holder)
                    <li class="card flex flex-wrap items-center gap-3 text-sm">
                        <span class="min-w-0 flex-1"><span class="font-medium">{{ $holder->name ?: __('cod_remit.kinds.'.$holder->kind) }}</span>@if ($holder->name) <span class="text-gray-500">({{ __('cod_remit.kinds.'.$holder->kind) }})</span>@endif
                            <span class="block text-gray-600">{{ __('cod_remit.orders', ['count' => Display::number($holder->n)]) }} · {{ __('cod_remit.oldest', ['day' => $day($holder->since), 'days' => Display::number($holder->days)]) }}</span>
                            @if ($holder->late_n > 0)<span class="block text-rose-700">{{ __('cod_remit.late_line', ['count' => Display::number($holder->late_n), 'amount' => Money::show($holder->late_paisa)]) }}</span>@endif</span>
                        <span class="text-base font-semibold">{{ Money::show($holder->paisa) }}</span>
                        @if ($holder->mobile)<a href="tel:{{ $holder->mobile }}" class="btn-link">{{ __('seller_order.call') }}</a>@endif
                        @allowed('commerce.seller.remit.create')
                        <a href="{{ route('panel.cod_remits.create', array_filter(['kind' => $holder->kind, 'name' => $holder->name])) }}" class="btn-primary">{{ __('cod_remit.new') }}</a>
                        @endallowed
                    </li>
                @endforeach
            </ul>
            <p class="mt-4"><a href="{{ route('panel.cod_remits.who_csv') }}" class="btn-secondary">CSV</a></p>
        @endif
    @elseif ($tab === 'remits')
        @if ($remits->isEmpty())
            <p class="card text-gray-600">{{ __('cod_remit.none') }}</p>
        @else
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('cod_remit.number') }}</th><th>{{ __('cod_remit.who') }}</th><th>{{ __('cod_remit.fields.remitted_on') }}</th><th class="text-right">{{ __('cod_remit.sums.handed') }}</th><th class="text-right">{{ __('cod_remit.sums.charge') }}</th><th class="text-right">{{ __('cod_remit.sums.short') }}</th><th>{{ __('cod_remit.state') }}</th></tr></thead>
                    <tbody>
                        @foreach ($remits as $remit)
                            @php $sums = $remit->sums(); @endphp
                            <tr>
                                <td class="whitespace-nowrap font-mono"><a href="{{ route('panel.cod_remits.show', $remit) }}" class="btn-link !px-0">{{ $remit->number }}</a></td>
                                <td>{{ $remit->holderText() }}<span class="block text-xs text-gray-500">{{ __('cod_remit.orders', ['count' => Display::number($remit->lines->count())]) }}</span></td>
                                <td class="whitespace-nowrap">{{ Display::date($remit->remitted_on) }}</td>
                                <td class="whitespace-nowrap text-right">{{ Money::show($sums['handed']) }}</td>
                                <td class="whitespace-nowrap text-right">{{ Money::show($sums['charge']) }}</td>
                                <td @class(['whitespace-nowrap text-right', 'text-rose-700' => $sums['short'] > 0])>{{ Money::show($sums['short']) }}</td>
                                <td>@include('cod_remits::panel._state')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $remits->links() }}</div>
        @endif
    @elseif ($short->isEmpty())
        <p class="card text-gray-600">{{ __('cod_remit.no_short') }}</p>
    @else
        <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('cod_remit.short_help') }}</p>
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('cod_remit.order') }}</th><th>{{ __('cod_remit.who') }}</th><th class="text-right">{{ __('cod_remit.sums.expected') }}</th><th class="text-right">{{ __('cod_remit.sums.handed') }}</th><th class="text-right">{{ __('cod_remit.sums.short') }}</th><th>{{ __('cod_remit.fields.reason') }}</th><th>{{ __('cod_remit.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($short as $line)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('panel.seller_orders.show', $line->seller_order_id) }}" class="btn-link !px-0">{{ $line->order?->number }}</a></td>
                            <td>{{ $line->remit->holderText() }}<a href="{{ route('panel.cod_remits.show', $line->remit) }}" class="block font-mono text-xs underline">{{ $line->remit->number }}</a></td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($line->expected_paisa) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($line->handed_paisa) }}</td>
                            <td class="whitespace-nowrap text-right font-medium">{{ Money::show($line->shortPaisa()) }}</td>
                            <td>{{ __('cod_remit.reasons.'.$line->reason) }}@if ($line->note)<span class="block text-xs text-gray-500">{{ $line->note }}</span>@endif</td>
                            <td>{{ __('cod_remit.'.($line->order?->isPaid() ? 'came_since' : 'still_out')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $short->links() }}</div>
    @endif
</x-layouts.panel>
