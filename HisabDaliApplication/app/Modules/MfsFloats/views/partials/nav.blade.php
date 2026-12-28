{{-- M65 The tabs of an agent and the calm line that nothing is sent from here. $at: entries, recharges, floats, days, commissions. Added by hand (batch 39). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'entries' => ['panel.mfs_entries.index', 'commerce.mfs_agent.entry.create'], 'recharges' => ['panel.mfs_recharges.index', 'commerce.mfs_agent.entry.create'], 'floats' => ['panel.mfs_floats.index', 'commerce.mfs_agent.float.view'],
        'days' => ['panel.mfs_days.index', 'commerce.mfs_agent.day.close'], 'commissions' => ['panel.mfs_commissions.index', 'commerce.mfs_agent.commission.view'],
    ];
@endphp
<nav class="mb-2 flex gap-2 overflow-x-auto pb-1 text-sm print:hidden" aria-label="{{ __('mfs_floats.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['shrink-0 rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('mfs_floats.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
<p class="mb-4 text-xs text-gray-500">{{ __('mfs_floats.only_books') }}</p>
