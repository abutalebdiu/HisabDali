{{-- M81.11 The month by service. Needs $services (ServiceMoney::byService). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($services as $row)
        <li class="flex items-baseline justify-between gap-3 py-2">
            <span class="min-w-0"><span class="block font-medium break-words">{{ $row->name[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? $row->name['bn'] ?? '' }}</span><span class="text-gray-600">{{ __('service_books.money.bills', ['count' => Display::number($row->jobs)]) }}@if ($row->share > 0) · {{ __('service_books.money.share', ['amount' => Money::show($row->share)]) }}@endif</span></span>
            <span class="whitespace-nowrap font-medium">{{ Money::show($row->own) }}</span>
        </li>
    @endforeach
</ul>
