{{-- M78.03 On the page of a visit: vaccines given in it. Needs $visit (VetVisit). Added by hand (batch 45). --}}
@if (\App\Support\Access\Access::allows('health.vet.vaccine.view'))
    @php $vaccines = \App\Modules\VetVaccines\Support\Vaccines::ofVisit($visit); $gives = $visit->state !== 'cancelled' && \App\Support\Access\Access::allows('health.vet.vaccine.record'); @endphp
    @if ($vaccines->isNotEmpty() || $gives)
        <section class="card text-sm"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('vet_vaccines.title') }}</h2>@if ($gives)<a href="{{ route('panel.vet_vaccines.create', ['visit' => $visit->id]) }}" class="btn-secondary !py-1.5">+ {{ __('vet_vaccines.new') }}</a>@endif</div>
            @if ($vaccines->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100">@foreach ($vaccines as $v)<li><a href="{{ route('panel.vet_vaccines.show', $v) }}" class="flex justify-between gap-3 py-2"><span class="underline decoration-gray-300">{{ $v->name }}</span><span class="text-gray-600">{{ $v->animal->label() }}</span></a></li>@endforeach</ul>@endif</section>
    @endif
@endif
