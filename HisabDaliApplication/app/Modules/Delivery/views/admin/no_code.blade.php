{{-- M19.02 Orders finished without the buyer's code (/admin/deliveries_no_code); only to look at. Needs $codes, $top, $with, $without, $days, $search. Added by hand (batch 14). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('delivery.admin.title')">
    <h1 class="text-xl font-semibold">{{ __('delivery.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('delivery.admin.intro', ['days' => Display::number($days), 'with' => Display::number($with), 'without' => Display::number($without)]) }}</p>

    @if ($top->isNotEmpty())
        <section class="card mb-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('delivery.admin.top') }}</h2>
            <ul class="flex flex-wrap gap-2">
                @foreach ($top as $row)<li><a href="{{ route('admin.deliveries_no_code.index', ['q' => $row->name]) }}" class="btn-secondary">{{ $row->name }}: {{ Display::number($row->n) }}</a></li>@endforeach
            </ul>
        </section>
    @endif

    <form method="GET" action="{{ route('admin.deliveries_no_code.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_order.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.deliveries_no_code.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($codes->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('delivery.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>@foreach (__('delivery.admin.columns') as $key => $label)<th @class(['text-right' => $key === 'total'])>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($codes as $code)
                        <tr>
                            <td class="whitespace-nowrap font-mono">{{ $code->order?->number }}</td>
                            <td>{{ $code->shop?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $code->order?->buyer_name }}<span class="block text-xs text-gray-500">{{ Display::digits((string) $code->order?->maskedMobile()) }}</span></td>
                            <td>{{ $code->why ?? __('delivery.admin.no_reason') }}</td>
                            <td>{{ $code->prover?->name ?? '—' }}<span class="block text-xs text-gray-500">{{ Display::digits($code->proved_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span></td>
                            <td class="whitespace-nowrap text-right">{{ Money::show((int) $code->order?->total_paisa) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $codes->links() }}</div>
    @endif
</x-layouts.admin>
