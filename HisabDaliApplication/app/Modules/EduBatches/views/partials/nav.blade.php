{{-- M74.01 The tabs of the batches. $at: batches, today, week or teachers. Added by hand (batch 43). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('coaching_batches.nav.label') }}">
    @foreach (['batches' => 'panel.coaching_batches.index', 'today' => 'panel.coaching_batches.today', 'week' => 'panel.coaching_batches.week', 'teachers' => 'panel.coaching_teachers.index'] as $key => $route)
        <a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('coaching_batches.nav.'.$key) }}</a>
    @endforeach
</nav>
