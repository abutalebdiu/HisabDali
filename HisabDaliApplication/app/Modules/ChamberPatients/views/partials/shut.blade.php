{{-- M76.01 One calm line why no name is asked while the gate is shut. Added by hand (batch 44). --}}
@php use App\Modules\ChamberPatients\Support\PatientHouses; $house ??= PatientHouses::CHAMBER; @endphp
<p class="max-w-2xl text-sm text-gray-600">{{ PatientHouses::say($house, 'closed') }}</p>
