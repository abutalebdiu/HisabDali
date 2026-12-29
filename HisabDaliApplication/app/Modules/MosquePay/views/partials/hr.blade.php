{{-- M48.03 While M79 is on: pay is kept there, how to go on, nothing twice. Needs $hr (address or null), $lastMonth ("2026-11" or null). Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\MosquePay\Support\MosquePay; @endphp
<section class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
    <h2 class="font-semibold">{{ PayHouses::say('hr.title') }}</h2>
    <p class="mt-1">{{ PayHouses::say('hr.text') }}</p>
    <ol class="mt-2 list-decimal space-y-1 pl-5">
        <li>{{ PayHouses::say('hr.step_people') }}</li>
        <li>{{ $lastMonth ? PayHouses::say('hr.step_month', ['month' => MosquePay::month($lastMonth)]) : PayHouses::say('hr.step_none') }}</li>
        <li>{{ PayHouses::say('hr.step_owed') }}</li>
    </ol>
    @if ($hr)<p class="mt-3"><a href="{{ $hr }}" class="btn-primary">{{ PayHouses::say('hr.button') }}</a></p>@endif
</section>
