{{-- M27.03 "Still not sure? Ask an expert" (M27.04), only when that page is there and may be used. Needs $entry or null, $crop or null. Added by hand (batch 25). --}}
@php use App\Support\Access\Access; use Illuminate\Support\Facades\Route; @endphp
@if (Route::has('panel.farm_cases.create') && Access::allows('agri.advice.case.create'))
    <section class="card mt-4 !p-4">
        <h2 class="font-semibold">{{ __('farm_knowledge.panel.ask_title') }}</h2>
        <a href="{{ route('panel.farm_cases.create', array_filter(['crop' => $crop?->getKey()])) }}" class="btn-secondary mt-2">{{ __('farm_knowledge.panel.ask') }}</a>
    </section>
@endif
