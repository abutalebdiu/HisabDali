{{-- M40.02 On the page of a voucher or an expense: the fill it was made with, or the fills that name it. Needs $voucher. Added by hand (batch 25). --}}
@php $fuelFills = \App\Modules\FuelLogs\Models\FuelFill::query()->withoutGlobalScope('business')->standing()->where('voucher_id', $voucher->getKey())->orderBy('filled_at')->limit(10)->get(); @endphp
@foreach ($fuelFills as $fuelFill)
    @php $fuelWords = __('fuel_logs.of_voucher', ['kind' => __('fuel_logs.kinds.'.$fuelFill->kind), 'qty' => \App\Modules\FuelLogs\Support\FuelSettings::qty($fuelFill->qty, $fuelFill->kind), 'day' => \App\Support\Display::date($fuelFill->filled_on)]); @endphp
    <p class="mb-4 text-sm text-gray-700">@allowed('transport.fleet.fuel.view')<a href="{{ route('panel.fuel_logs.show', $fuelFill) }}" class="btn-link !px-0">{{ $fuelWords }}</a>@else{{ $fuelWords }}@endallowed</p>
@endforeach
