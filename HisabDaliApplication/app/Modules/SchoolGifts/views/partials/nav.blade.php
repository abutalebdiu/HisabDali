{{-- M73.05 The pages of what is given to a school or madrasa. Needs $at (index, things, reports, donors). Added by hand (batch 43). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('school_gifts.title') }}">
    @foreach (['index' => 'index', 'things' => 'things.index', 'reports' => 'reports', 'donors' => 'reports.donors'] as $key => $to)
        <a href="{{ route('panel.school_gifts.'.$to) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('school_gifts.nav.'.$key) }}</a>
    @endforeach
</nav>
