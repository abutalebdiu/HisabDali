{{-- M78.03 On the page of an animal: its vaccines and next days. Needs $animal (VetAnimal). Added by hand (batch 45). --}}
@php use App\Support\Display; @endphp
@if (\App\Support\Access\Access::allows('health.vet.vaccine.view'))
    @php $vaccines = \App\Modules\VetVaccines\Support\Vaccines::ofAnimal($animal); @endphp
    <section class="card mb-4 max-w-3xl text-sm"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('vet_vaccines.title') }}</h2>
        <span class="flex flex-wrap gap-2">@if ($animal->isHere() && \App\Support\Access\Access::allows('health.vet.vaccine.record'))<a href="{{ route('panel.vet_vaccines.create', ['animal' => $animal->id]) }}" class="btn-secondary !py-1.5">+ {{ __('vet_vaccines.new') }}</a>@endif @if ($vaccines->isNotEmpty())<a href="{{ route('panel.vet_vaccines.card', $animal) }}" class="btn-link" target="_blank" rel="noopener">{{ __('vet_vaccines.card.button') }}</a>@endif</span></div>
        @if ($vaccines->isEmpty())<p class="mt-2 text-gray-600">{{ __('vet_vaccines.card.none') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($vaccines->take(20) as $v)<li><a href="{{ route('panel.vet_vaccines.show', $v) }}" class="flex justify-between gap-3 py-2"><span class="underline decoration-gray-300">{{ $v->name }}</span><span @class(['shrink-0', 'font-medium text-emerald-800' => ! $v->isGiven()])>{{ $v->isGiven() ? Display::date($v->given_on) : __('vet_vaccines.show.planned', ['day' => Display::date($v->due_on)]) }}</span></a></li>@endforeach</ul>@endif
    </section>
@endif
