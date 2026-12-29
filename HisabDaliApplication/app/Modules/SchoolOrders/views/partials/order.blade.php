{{-- M66.03 One order in a list. Needs $order, $of; $withSchool. Added by hand (batch 39). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<a href="{{ route('panel.school_orders.show', $order->id) }}" class="flex items-start justify-between gap-3">
    <span class="min-w-0"><span class="font-semibold underline decoration-gray-300">{{ ($withSchool ?? true) ? $order->school->label() : $order->number() }}</span>
        <span class="block text-sm text-gray-600">{{ ($withSchool ?? true) ? $order->number().' · ' : '' }}{{ $order->needed_by ? __('school_orders.index.needed', ['day' => Display::date($order->needed_by)]) : __('school_orders.index.no_day') }}</span>
        <span class="mt-1 block space-x-1">@include('school_orders::partials.state')</span></span>
    <span class="shrink-0 text-right"><span class="block font-semibold">{{ Money::show($of['ordered']) }}</span><span class="block text-xs text-gray-600">{{ __('school_orders.index.out', ['out' => Fmt::qty($of['out']), 'all' => Fmt::qty($of['pieces'])]) }}</span>@if ($of['owed'] > 0)<span class="block text-xs text-amber-700">{{ __('school_orders.school.owes') }} {{ Money::show($of['owed']) }}</span>@endif @if ($of['free'] > 0)<span class="block text-xs text-emerald-800">{{ __('school_orders.free.short', ['sum' => Money::show($of['free'])]) }}</span>@endif</span>
</a>
