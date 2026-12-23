{{-- M42.04 A staff member's own commission (/panel/my_commission). Needs $staff, $month, $closed, $sum, $lines, $changes, $open. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('salon_commission.mine.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_commission.mine.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $staff->name }} · {{ __('salon_commission.mine.intro') }}</p>
    @if ($open > 0)<p class="card mb-3 text-sm font-medium">{{ __('salon_commission.mine.open', ['sum' => Money::show($open)]) }}</p>@endif
    @include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.my_commission.index', ['month' => $m])])
    <p class="mb-3 text-sm text-gray-600">{{ __($closed ? 'salon_commission.month.closed' : 'salon_commission.month.open') }}@if (($sum['by'] ?? null) === 'salary') · {{ __('salon_commission.mine.by_salary') }}@endif</p>
    @if ($sum === null)<p class="card text-gray-600">{{ __('salon_commission.mine.none') }}</p>
    @else @include('salon_commission::partials.lines', ['mayRemove' => false, 'links' => false]) @endif
</x-layouts.panel>
