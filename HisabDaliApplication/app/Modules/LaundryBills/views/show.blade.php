{{-- M43.05 One bill (/panel/laundry_bills/{id}): lines, money before, with and after it, receipt, taking it back. Needs $bill, $figures, $claims, $block. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $en = app()->getLocale() === 'en'; $paid = $bill->voucher->lines->where('line_kind', 'payment'); $back = $bill->total_paisa - $figures['total'];
    $later = $figures['paid'] - $figures['advance'] - (int) $paid->sum('amount_paisa');
@endphp
<x-layouts.panel :title="Display::digits($bill->number())">
    <p class="mb-2 text-sm"><a href="{{ route('panel.laundry_bills.index', ['day' => $bill->dayString()]) }}" class="btn-link !px-0">← {{ __('laundry_bills.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold tabular-nums sm:text-2xl">{{ Display::digits($bill->number()) }}@unless ($bill->stands()) <span class="rounded-full bg-red-50 px-2 py-0.5 text-sm font-normal text-red-800">{{ __('laundry_bills.reversed') }}</span>@endunless</h1>
            <p class="text-gray-700">{{ $bill->customerLabel() }} · {{ __('laundry_bills.order', ['n' => $bill->order->number()]) }} · {{ Display::date($bill->day) }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.laundry_bills.receipt', $bill) }}" class="btn-secondary">{{ __('laundry_bills.show.receipt') }}</a>
            @if ($figures['due'] > 0)@allowed('service.laundry.bill.create')<a href="{{ route('panel.laundry_bills.create', ['order' => $bill->order_id]) }}" class="btn-primary">{{ __('laundry_bills.form.due_title') }}</a>@endallowed @endif
        </div>
    </div>

    <section class="card mb-4 max-w-3xl">
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($bill->lines as $line)<li class="flex justify-between gap-3 py-1.5"><span>{{ $line->label() }}@if ($line->qty_text) · {{ $line->qtyLabel() }}@endif @if ($line->letoff_paisa > 0)<span class="block text-xs text-gray-600">{{ __('laundry_bills.figures.letoff') }} {{ Money::show($line->letoff_paisa) }}</span>@endif</span><span class="shrink-0 tabular-nums">{{ Money::show($line->net_paisa + $line->vat_paisa) }}</span></li>@endforeach
        </ul>
        <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-gray-200 pt-2 text-sm">
            @if ($bill->discount_paisa > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.discount') }}</dt><dd class="text-right tabular-nums">{{ Money::show($bill->discount_paisa) }}</dd>@endif
            @if ($bill->vat_paisa > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.vat') }}</dt><dd class="text-right tabular-nums">{{ Money::show($bill->vat_paisa) }}</dd>@endif
            <dt class="font-semibold">{{ __('laundry_bills.figures.total') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($bill->total_paisa) }}</dd>
            @if ($back > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.returned') }}</dt><dd class="text-right tabular-nums">{{ Money::show($back) }}</dd>@endif
            @if ($figures['advance'] > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.advance') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['advance']) }}</dd>@endif
            @foreach ($paid as $line)<dt class="text-gray-600">{{ __('laundry_bills.figures.paid', ['account' => $en ? $line->account?->name_en : $line->account?->name_bn]) }}</dt><dd class="text-right tabular-nums">{{ Money::show((int) $line->amount_paisa) }}</dd>@endforeach
            @if ($later > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.later') }}</dt><dd class="text-right tabular-nums">{{ Money::show($later) }}</dd>@endif
            @if ($bill->change_paisa > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.change') }}</dt><dd class="text-right tabular-nums">{{ Money::show($bill->change_paisa) }}</dd>@endif
            @if ($figures['due'] > 0)<dt class="font-medium text-rose-700">{{ __('laundry_bills.figures.due') }}</dt><dd class="text-right font-medium tabular-nums text-rose-700">{{ Money::show($figures['due']) }}</dd>
            @elseif ($bill->stands())<dt class="col-span-2 text-emerald-700">{{ __('laundry_bills.figures.nothing_due') }}</dt>@endif
        </dl>
        <p class="mt-3 text-xs text-gray-600">{{ __('laundry_bills.show.made', ['name' => $bill->creator?->name ?? '-', 'time' => Display::digits($bill->created_at->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>
        <p class="mt-2 flex flex-wrap gap-4 text-sm">
            @if (Route::has('panel.laundry_orders.show'))@allowed('service.laundry.order.view')<a href="{{ route('panel.laundry_orders.show', $bill->order_id) }}" class="underline">{{ __('laundry_bills.show.order') }}</a>@endallowed @endif
            @allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $bill->voucher_id) }}" class="underline">{{ __('laundry_bills.show.sale') }}</a>@endallowed
        </p>
    </section>

    @if ($claims->isNotEmpty())@allowed('service.laundry.claim.view')
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('laundry_bills.show.claims') }}</h2>
            <ul class="mt-1 text-sm">@foreach ($claims as $claim)<li class="py-1"><a href="{{ route('panel.laundry_claims.show', $claim) }}" class="underline">{{ $claim->what() }}</a> · {{ __('laundry_claims.states.'.$claim->state) }}</li>@endforeach</ul></section>
    @endallowed @endif

    @if ($bill->stands() && $block === null && Access::allows('core.sales.sale.reverse'))
        <details class="card max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_bills.show.undo') }}</summary>
            <p class="mt-2 text-sm text-gray-600">{{ __('laundry_bills.show.undo_help') }}</p>
            <form method="POST" action="{{ route('panel.laundry_bills.reverse', $bill) }}" class="mt-3 grid gap-3" novalidate>@csrf
                <x-form.text name="reason" :label="__('laundry_bills.show.undo_reason')" maxlength="250" required />
                <div><button type="submit" class="btn-danger">{{ __('laundry_bills.show.undo') }}</button></div>
            </form>
        </details>
    @elseif (! $bill->stands() && $bill->voucher->reversal_reason)<p class="card max-w-3xl text-sm text-gray-700">{{ __('laundry_bills.show.undo_reason') }}: {{ $bill->voucher->reversal_reason }}</p>@endif
</x-layouts.panel>
