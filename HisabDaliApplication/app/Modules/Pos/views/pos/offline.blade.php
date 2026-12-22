{{--
    M14.06 Bills made without internet: when they were made, when they
    reached the books, and what is marked on them (stock short, price or
    total differs, over the credit limit …). Written by hand (batch 10).
    Needs: $bills, $outlets, $outletId, $flag.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Pos\Support\PosOfflineBill;
    use App\Support\Display;
    use Carbon\Carbon;
    $time = fn ($at) => $at ? Display::digits(Carbon::parse($at)->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.panel :title="__('pos.offline.list_title')">
    <a href="{{ route('panel.pos.index') }}" class="btn-link !px-0 text-sm">← {{ __('pos.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('pos.offline.list_title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('pos.offline.list_intro') }}</p>

    <form method="GET" action="{{ route('panel.pos.offline') }}" class="flex flex-wrap gap-2 mb-4">
        @if (count($outlets) > 1)
            <select name="outlet" class="input !w-auto" aria-label="{{ __('pos.outlet') }}">
                <option value="">{{ __('pos_shifts.all_outlets') }}</option>
                @foreach ($outlets as $id => $name)
                    <option value="{{ $id }}" @selected($outletId === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        @endif
        <select name="flag" class="input !w-auto" aria-label="{{ __('pos.offline.mark') }}">
            <option value="">{{ __('pos.offline.all_marks') }}</option>
            @foreach (PosOfflineBill::FLAGS as $key)
                <option value="{{ $key }}" @selected($flag === $key)>{{ __('pos.offline.flags.'.$key) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($bills->isEmpty())
        <p class="card text-gray-600">{{ $flag === '' && $outletId === '' ? __('pos.offline.list_empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($bills as $bill)
                @php $pos = (array) data_get($bill->meta, 'pos', []); @endphp
                <li class="card !p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <a href="{{ route('panel.pos.receipt', $bill) }}" class="font-medium font-mono text-emerald-700 hover:underline">{{ $bill->number }}</a>
                            <span class="text-sm text-gray-600">· {{ $pos['slip_no'] ?? '—' }} · {{ $bill->party?->name ?? __('pos.receipt.walk_in') }}</span>
                        </div>
                        <span class="font-semibold">{{ Money::show($bill->total_paisa) }}</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $pos['outlet_name'] ?? '' }} · {{ __('pos.offline.made', ['time' => $time($pos['device_time'] ?? null)]) }} · {{ __('pos.offline.arrived', ['time' => $time($bill->created_at)]) }} · {{ $bill->creator?->name }}</p>
                    @if (($marks = PosOfflineBill::flagsOf($bill)) !== [])
                        <div class="flex flex-wrap gap-1 mt-2">
                            @foreach ($marks as $mark)
                                <span class="rounded-full bg-amber-100 text-amber-900 px-2 text-xs">{{ __('pos.offline.flags.'.$mark) }}</span>
                            @endforeach
                        </div>
                    @endif
                    @foreach ((array) ($pos['price_differs'] ?? []) as $row)
                        <p class="text-xs text-gray-600 mt-1">{{ __('pos.offline.price_line', ['item' => $row['name'], 'sold' => Money::show(Money::toPaisa($row['sold'])), 'now' => Money::show(Money::toPaisa($row['now']))]) }}</p>
                    @endforeach
                    @if (isset($pos['device_total_paisa']) && (int) $pos['device_total_paisa'] !== (int) $bill->total_paisa)
                        <p class="text-xs text-gray-600 mt-1">{{ __('pos.offline.total_line', ['device' => Money::show((int) $pos['device_total_paisa'])]) }}</p>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
