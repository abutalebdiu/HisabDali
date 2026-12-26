{{-- M58.03 On the page of a cow: how she stands and the way to her page of breeding. Needs $cow. Added by hand (batch 35). --}}
@php use App\Modules\DairyBreeding\Support\Breeding; @endphp
@if (Breeding::fits($cow) && \App\Support\Access\Access::allows('agri.livestock.unit.view'))
    <section class="card mb-4" aria-label="{{ __('dairy_breeding.title') }}">
        <h2 class="mb-1 text-sm text-gray-600">{{ __('dairy_breeding.title') }}</h2>
        @include('dairy_breeding::partials.state', ['state' => Breeding::state($cow)])
        <a href="{{ route('panel.dairy_breeding.show', $cow) }}" class="btn-link !px-0">{{ __('dairy_breeding.open_page') }}</a>
    </section>
@endif
