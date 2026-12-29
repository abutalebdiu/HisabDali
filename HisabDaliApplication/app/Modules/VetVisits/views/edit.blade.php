{{-- M78.02 A visit is changed: what was found, the treatment, the advice; its day, place and animals only while there is no bill. Needs what VetVisitController::edit gives. Added by hand (batch 45). --}}
<x-layouts.panel :title="$visit->label()">
    <a href="{{ route('panel.vet_visits.show', $visit) }}" class="btn-link !px-0">← {{ $visit->label() }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('vet_visits.form.treatment') }}: {{ $visit->animalNames() }}</h1>
    <p class="mb-4 text-gray-700">{{ $visit->party?->name }}</p>
    <form method="POST" action="{{ route('panel.vet_visits.update', $visit) }}" class="max-w-3xl" novalidate>@csrf @method('PUT')
        @include('vet_visits::partials.form')
        <div class="flex flex-wrap gap-2">
            @if (! $billed && ! $visit->free && $visit->state !== 'booked')@allowed('core.sales.sale.create')<button type="submit" name="then" value="bill" class="btn-primary !py-3">{{ __('vet_visits.form.save_bill') }}</button>@endallowed @endif
            <button type="submit" class="btn-secondary !py-3">{{ __('vet_visits.form.save') }}</button>
            @if ($visit->state === 'here')<button type="submit" name="then" value="done" class="btn-secondary !py-3">{{ __('vet_visits.form.save_done') }}</button>@endif
        </div>
    </form>
</x-layouts.panel>
