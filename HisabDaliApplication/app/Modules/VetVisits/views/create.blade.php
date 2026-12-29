{{-- M78.02 A new visit (?q= to find the owner or animal, a page load; then ?owner=…&animal=…). Needs what VetVisitController::create gives. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('vet_visits.new')">
    <a href="{{ route('panel.vet_visits.index') }}" class="btn-link !px-0">← {{ __('vet_visits.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('vet_visits.new') }}</h1>
    @if ($owner === null || $animals->isEmpty())
        <section class="card max-w-3xl">
            <form method="GET" action="{{ route('panel.vet_visits.create') }}" class="flex items-end gap-2" role="search">@if (request()->query('day'))<input type="hidden" name="day" value="{{ $visit->day->toDateString() }}">@endif<div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('vet_visits.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found !== null && $found->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ __('vet_visits.form.found_none') }}</p>
            @elseif ($found)<ul class="mt-3 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $party => $rows)@foreach ($rows as $animal)<li><a href="{{ route('panel.vet_visits.create', ['owner' => $party, 'animal' => $animal->getKey()] + (request()->query('day') ? ['day' => $visit->day->toDateString()] : [])) }}" class="block px-3 py-3 hover:bg-gray-50"><span class="font-medium">{{ $animal->label() }}</span> <span class="text-sm text-gray-600">{{ $animal->party?->name }}@if ($animal->party?->village), {{ $animal->party->village }}@endif</span></a></li>@endforeach @endforeach</ul>@endif
            @allowed('health.vet.animal.manage')<p class="mt-4"><a href="{{ route('panel.vet_animals.create', ['then' => 'visit'] + ($owner ? ['party' => $owner->getKey()] : ($words !== '' ? ['q' => $words] : []))) }}" class="btn-primary">+ {{ __('vet_visits.form.new_animal') }}</a></p>@endallowed
        </section>
    @else
        <p class="mb-3">{{ __('vet_visits.form.owner') }}: <span class="font-medium">{{ $owner->name }}</span> <a href="{{ route('panel.vet_visits.create') }}" class="ml-2 text-sm underline">{{ __('vet_visits.form.other') }}</a>@allowed('health.vet.animal.manage') <a href="{{ route('panel.vet_animals.create', ['then' => 'visit', 'party' => $owner->getKey()]) }}" class="ml-2 text-sm underline">{{ __('vet_visits.form.one_more') }}</a>@endallowed</p>
        <form method="POST" action="{{ route('panel.vet_visits.store') }}" class="max-w-3xl" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $key }}">
            @include('vet_visits::partials.form')
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3">{{ __('vet_visits.form.save_here') }}</button><button type="submit" name="then" value="book" class="btn-secondary">{{ __('vet_visits.form.save_book') }}</button>@allowed('core.sales.sale.create')<button type="submit" name="then" value="bill" class="btn-secondary">{{ __('vet_visits.form.save_bill') }}</button>@endallowed</div>
        </form>
    @endif
</x-layouts.panel>
