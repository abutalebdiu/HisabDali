{{--
    M81.13 The things on a list of goods. Needs $list (lines), $photo (name of the route of a picture), $number; $remove (name of the route that
    takes one off) or null. Added by hand (batch 24).
--}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ol class="mt-3 divide-y divide-gray-100 text-sm">
    @foreach ($list->lines as $line)
        <li class="flex flex-wrap items-start gap-3 py-2">
            <span class="w-6 shrink-0 text-right text-gray-500">{{ Display::number($loop->iteration) }}.</span>
            @if ($line->photo_path)<a href="{{ route($photo, [$number, $line->getKey()]) }}" class="shrink-0"><img src="{{ route($photo, [$number, $line->getKey()]) }}" alt="{{ $line->name }}" loading="lazy" class="h-16 w-16 rounded-lg object-cover"></a>@endif
            <span class="min-w-0 flex-1 break-words">
                <span class="font-medium text-gray-900">{{ $line->name }}</span> <span class="whitespace-nowrap">× {{ __('service_warranty.goods.count', ['n' => Display::number($line->quantity)]) }}</span>
                <span class="block text-gray-600">{{ __('service_warranty.goods.states.'.$line->state) }}@if ($line->note) · {{ $line->note }}@endif @if ($line->value_paisa) · {{ __('service_warranty.goods.worth', ['amount' => Money::show($line->value_paisa)]) }}@endif</span>
                <span class="block text-xs text-gray-500">{{ __('service_warranty.goods.by.'.$line->side) }}</span>
                @if ($line->result)<span @class(['mt-1 inline-block rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $line->result === 'arrived', 'bg-rose-100 text-rose-800' => $line->result !== 'arrived'])>{{ __('service_warranty.goods.results.'.$line->result) }}</span>@if ($line->result_note) <span class="text-gray-700">{{ $line->result_note }}</span>@endif @endif
            </span>
            @if ($remove)
                <form method="POST" action="{{ route($remove, [$number, $line->getKey()]) }}">@csrf<button type="submit" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-3 text-sm text-gray-700 hover:bg-gray-50" aria-label="{{ __('service_warranty.goods.remove') }}: {{ $line->name }}">{{ __('service_warranty.goods.remove') }}</button></form>
            @endif
        </li>
    @endforeach
</ol>
