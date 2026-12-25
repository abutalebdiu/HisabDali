{{-- M55.03 What a tenant owes or paid ahead, the last bills and the buttons, for the page of the tenant. Needs only $tenancy; shows nothing without the key. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\MessMoney\Support\Months; use App\Modules\Properties\Support\RentSettings; use App\Modules\RentBills\Support\RentBills; use App\Support\Access\Access; @endphp
@if (Access::allows('home.rent.bill.view'))
    @php
        $laid = RentBills::account($tenancy); $lastBills = RentBills::of($tenancy, 3); $noBill = RentBills::missing($tenancy, RentSettings::today()); $record = Access::allows('home.rent.bill.record');
        $openOf = collect($laid['open'])->mapWithKeys(fn ($o) => [(string) $o['bill']->getKey() => $o['left']]);
    @endphp
    <section class="card space-y-3" aria-label="{{ __('rent_bills.partial.title') }}">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('rent_bills.partial.title') }}</h2>
            <p @class(['font-semibold tabular-nums', 'text-amber-800' => $laid['due'] > 0, 'text-emerald-800' => $laid['due'] <= 0])>{{ $laid['due'] === 0 ? __('rent_bills.partial.clear') : __('rent_bills.partial.'.($laid['due'] > 0 ? 'owes' : 'ahead'), ['sum' => SheetList::sum(abs($laid['due']))]) }}</p></div>
        @if ($lastBills->isEmpty())<p class="text-sm text-gray-600">{{ __('rent_bills.partial.none') }}</p>@else
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($lastBills as $b)@php $rest = (int) ($openOf[(string) $b->getKey()] ?? 0); @endphp
                <li><a href="{{ route('panel.rent_bills.show', $b) }}" class="flex items-center justify-between gap-3 py-2"><span class="underline">{{ Months::label($b->month) }}@if ($b->kind !== 'month'), {{ __('rent_bills.options.kind.'.$b->kind) }}@endif</span><span class="text-right tabular-nums">{{ SheetList::sum($b->paisa()) }} @include('rent_bills::partials.state', ['state' => $rest === 0 ? 'paid' : ($rest < $b->paisa() ? 'part' : 'open')])</span></a></li>
            @endforeach</ul>@endif
        @if ($record)<p class="flex flex-wrap gap-2"><a href="{{ route('panel.rent_bills.take', ['tenancy' => $tenancy->getKey()]) }}" class="btn-primary">{{ __('rent_bills.partial.take') }}</a>@foreach (array_slice($noBill, 0, 2) as $m)<a href="{{ route('panel.rent_bills.create', ['tenancy' => $tenancy->getKey(), 'month' => $m]) }}" class="btn-secondary">{{ __('rent_bills.partial.make', ['month' => Months::label($m)]) }}</a>@endforeach<a href="{{ route('panel.rent_bills.create', ['tenancy' => $tenancy->getKey(), 'kind' => $tenancy->isNow() ? 'extra' : 'last']) }}" class="btn-secondary">{{ __($tenancy->isNow() ? 'rent_bills.partial.extra' : 'rent_bills.options.kind.last') }}</a></p>
        @elseif ($noBill !== [])<p class="text-sm text-gray-600">{{ __('rent_bills.partial.missing', ['months' => collect($noBill)->map(Months::label(...))->implode(', ')]) }}</p>@endif
        <p class="text-sm"><a href="{{ route('panel.rent_dues.show', $tenancy) }}" class="underline">{{ __('rent_bills.partial.all') }}</a></p>
    </section>
@endif
