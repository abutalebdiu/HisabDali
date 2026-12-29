{{-- M78.03 Whose vaccine: find the animal first. Needs $q, $animals. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('vet_vaccines.new')">
    <a href="{{ route('panel.vet_vaccines.index') }}" class="btn-link !px-0">← {{ __('vet_vaccines.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vet_vaccines.choose.title') }}</h1>
    <form method="GET" action="{{ route('panel.vet_vaccines.create') }}" class="mb-4 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $q }}" class="input" placeholder="{{ __('vet_vaccines.choose.help') }}" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($animals->isEmpty())<p class="card max-w-xl text-gray-600">{{ $q === '' ? __('vet_vaccines.choose.none') : __('ui.no_match') }}</p>
    @else<ul class="card max-w-xl divide-y divide-gray-100 !py-1">@foreach ($animals as $animal)<li><a href="{{ route('panel.vet_vaccines.create', ['animal' => $animal->id]) }}" class="block py-3"><span class="font-medium">{{ $animal->label() }}</span><span class="block text-sm text-gray-600">{{ $animal->party->name }}@if ($animal->party->village) · {{ $animal->party->village }}@endif</span></a></li>@endforeach</ul>
        <div class="mt-3 max-w-xl">{{ $animals->links() }}</div>@endif
    @allowed('health.vet.animal.manage')<p class="mt-3 text-sm"><a href="{{ route('panel.vet_animals.create') }}" class="btn-link !px-0">+ {{ __('vet_vaccines.choose.new') }}</a></p>@endallowed
</x-layouts.panel>
