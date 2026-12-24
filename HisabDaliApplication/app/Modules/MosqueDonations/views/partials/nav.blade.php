{{-- M48.02 The pages of donations. Needs $at (index, subscriptions, things, reports, donors). Added by hand (batch 30). --}}
@php $links = ['index' => 'index', 'subscriptions' => 'subscriptions.index', 'things' => 'things.index', 'reports' => 'reports', 'donors' => 'reports.donors']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mosque_donations.nav.label') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route('panel.mosque_donations.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('mosque_donations.nav.'.$key) }}</a>
    @endforeach
</nav>
