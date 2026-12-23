{{-- M43.05 On the page of an order (laundry_orders): its bill, or making it, an advance, what is due; and what was left of a cancelled one. Needs $order, $money (Bills::figures). Added by hand (batch 27). --}}
@allowed('service.laundry.bill.view')
    @php
        use App\Modules\LaundryOrders\Models\LaundryOrder; use App\Support\Access\Access;
        $takes = Access::allows('service.laundry.bill.create'); $off = $order->state === LaundryOrder::CANCELLED; $open = ! $off && $money['bill_id'] === null && $money['total'] > 0;
    @endphp
    @if ($money['bill_id'] !== null || ($takes && $open) || ($off && $money['advance'] > 0))
        <section class="card flex flex-wrap items-center gap-2" aria-label="{{ __('laundry_bills.title') }}">
            @if ($money['bill_id'] !== null)<a href="{{ route('panel.laundry_bills.show', $money['bill_id']) }}" class="btn-secondary">{{ __('laundry_bills.show.open') }}</a>
                @if ($takes && $money['due'] > 0)<a href="{{ route('panel.laundry_bills.create', ['order' => $order]) }}" class="btn-primary">{{ __('laundry_bills.form.due_title') }}</a>@endif
            @elseif ($takes && $open)<a href="{{ route('panel.laundry_bills.create', ['order' => $order]) }}" class="btn-secondary">{{ __('laundry_bills.waiting.make') }}</a>
                @if ($money['due'] > 0)<a href="{{ route('panel.laundry_bills.create', ['order' => $order, 'advance' => 1]) }}" class="btn-link">{{ __('laundry_bills.form.save_advance') }}</a>@endif
            @else<p class="text-sm text-amber-900">{{ __('laundry_bills.advances.left', ['sum' => \App\Modules\Ledger\Support\Money::show($money['advance'])]) }} <a href="{{ route('panel.laundry_bills.advances') }}" class="underline">{{ __('laundry_bills.nav.advances') }}</a></p>@endif
        </section>
    @endif
@endallowed
