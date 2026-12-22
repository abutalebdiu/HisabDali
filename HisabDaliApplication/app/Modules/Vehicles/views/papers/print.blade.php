{{-- M37.04 Papers of all vehicles on paper (A4, lying). Needs $business, $vehicles, $states, $state. Added by hand (batch 21). --}}
@php use App\Models\Document; use App\Modules\Vehicles\Support\VehicleSettings; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('vehicles.papers.title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.vehicle_papers.index', array_filter(['state' => $state])) }}" class="btn-link !px-0">← {{ __('vehicles.papers.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('vehicles.papers.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm">{{ __('vehicles.papers.title') }}@if ($state): {{ __('vehicles.papers.states.'.$state) }}@endif · {{ __('vehicles.papers.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @if ($vehicles->isEmpty())
            <p>{{ $state ? __('vehicles.papers.none_state') : __('vehicles.papers.none') }}</p>
        @else
            <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-400"><th class="py-1 pr-2">{{ __('vehicles.papers.vehicle') }}</th>@foreach (VehicleSettings::PAPERS as $type)<th class="py-1 pr-2">{{ Document::kindLabel($type) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        <tr class="border-b border-gray-200 align-top"><td class="py-1 pr-2 font-medium">{{ Vehicles::label($vehicle) }}</td>
                            @foreach ($states[(string) $vehicle->getKey()] as $paper)<td class="py-1 pr-2">{{ __('vehicles.papers.states.'.$paper['state']) }}@if ($paper['document']?->expires_on)<br>{{ Display::date($paper['document']->expires_on) }}@endif</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </main>
</body>
</html>
