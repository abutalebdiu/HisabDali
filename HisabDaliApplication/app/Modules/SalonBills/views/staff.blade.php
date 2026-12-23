{{-- M42.03 Services nobody's name is on: sold at the plain counter, or left open on a bill. Needs $sales, $services (item id => service id), $staff, $lines. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_bills.staff_page.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_bills.index') }}" class="btn-link !px-0">← {{ __('salon_bills.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_bills.staff_page.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_bills.staff_page.intro') }}</p>
    @if ($sales->isEmpty() && $lines->isEmpty())<p class="card text-gray-600">{{ __('salon_bills.staff_page.none') }}</p>@endif

    @if ($sales->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ __('salon_bills.staff_page.sales') }}</h2>
        @foreach ($sales as $sale)
            <form method="POST" action="{{ route('panel.salon_bills.staff.adopt', $sale) }}" class="card mb-3 max-w-3xl">@csrf
                <p class="mb-2 text-sm text-gray-600">{{ Display::digits($sale->number) }} · {{ Display::date($sale->voucher_date) }} · {{ $sale->party?->name ?? __('salon_bills.walk_in') }} · {{ Money::show((int) $sale->total_paisa) }}</p>
                @foreach ($sale->lines as $line)
                    @if (isset($services[$line->item_id]))
                        <div class="mb-2 flex flex-wrap items-center gap-2"><label for="staff_{{ $line->id }}" class="min-w-0 basis-full text-sm sm:flex-1 sm:basis-auto">{{ $line->description }}</label>
                            <select id="staff_{{ $line->id }}" name="staff[{{ $line->id }}]" class="input max-w-[14rem] flex-1"><option value="">{{ __('salon_bills.staff_none') }}</option>@foreach ($staff as $id => $one)<option value="{{ $id }}">{{ $one }}</option>@endforeach</select></div>
                    @endif
                @endforeach
                <button type="submit" class="btn-primary">{{ __('salon_bills.staff_page.save') }}</button>
            </form>
        @endforeach
        <div class="mb-4">{{ $sales->links() }}</div>
    @endif

    @if ($lines->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ __('salon_bills.staff_page.lines') }}</h2>
        <ul class="card max-w-3xl divide-y divide-gray-100 !py-1">
            @foreach ($lines as $line)
                <li class="py-2"><form method="POST" action="{{ route('panel.salon_bills.staff.line', $line) }}" class="flex flex-wrap items-center gap-2">@csrf
                    <span class="min-w-0 basis-full text-sm sm:flex-1 sm:basis-auto">{{ $line->name }} <a href="{{ route('panel.salon_bills.show', $line->salon_bill_id) }}" class="text-xs text-emerald-800 underline">{{ Display::digits($line->bill->number()) }}</a> <span class="text-xs text-gray-600">{{ Display::date($line->bill->day) }}</span></span>
                    <select name="staff_id" class="input max-w-[14rem] flex-1" aria-label="{{ __('salon_bills.staff') }}"><option value="">{{ __('salon_bills.staff_none') }}</option>@foreach ($staff as $id => $one)<option value="{{ $id }}">{{ $one }}</option>@endforeach</select>
                    <button type="submit" class="btn-secondary">{{ __('salon_bills.staff_page.save') }}</button></form></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
