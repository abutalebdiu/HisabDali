{{-- M80.18 Between the pages of safe deals. Needs $here. Added by hand (batch 48). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('safe_deals_admin.title') }}">
    @foreach (['index', 'gate', 'settings'] as $page)<a href="{{ route('admin.safe_deals.'.$page) }}" @if ($here === $page) aria-current="page" @endif @class(['rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $here === $page, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $here !== $page])>{{ __('safe_deals_admin.nav.'.$page) }}</a>@endforeach
</nav>
