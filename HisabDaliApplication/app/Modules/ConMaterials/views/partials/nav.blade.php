{{-- M45.04 The pages of materials. Needs $at (sites, items, papers). Added by hand (batch 28). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('con_materials.title') }}">
    @foreach (['sites' => 'index', 'items' => 'items', 'papers' => 'papers.index'] as $key => $route)
        <a href="{{ route('panel.con_materials.'.$route) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $at === $key, 'border-gray-300 bg-white text-gray-800' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('con_materials.nav.'.$key) }}</a>
    @endforeach
</nav>
