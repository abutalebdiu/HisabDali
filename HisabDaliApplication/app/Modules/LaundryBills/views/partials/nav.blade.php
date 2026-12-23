{{-- M43.05 The four pages of the money of a laundry. Needs $at (bills, waiting, dues, advances). Added by hand (batch 27). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('laundry_bills.title') }}">
    @foreach (['bills' => 'index', 'waiting' => 'waiting', 'dues' => 'dues', 'advances' => 'advances'] as $key => $route)
        @continue($key === 'dues' && ! \App\Support\Access\Access::allows('core.ledger.dues.view'))
        <a href="{{ route('panel.laundry_bills.'.$route) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $at === $key, 'border-gray-300 bg-white text-gray-800' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('laundry_bills.nav.'.$key) }}</a>
    @endforeach
</nav>
