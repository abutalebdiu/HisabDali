{{-- Title band at the top of an inner website page: where you are, the title and a short line. Optional 'parent' => [label, url] adds a middle crumb. --}}
<section class="border-b border-gray-100 bg-gradient-to-b from-emerald-50 to-white">
    <div class="mx-auto max-w-6xl px-4 py-10 sm:py-14">
        <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex items-center gap-2 text-sm text-gray-500">
            <a class="hover:text-emerald-700" href="{{ route('home') }}">{{ __('site.nav.home') }}</a>
            <span aria-hidden="true">/</span>
            @isset($parent)<a class="hover:text-emerald-700" href="{{ $parent[1] }}">{{ $parent[0] }}</a><span aria-hidden="true">/</span>@endisset
            <span class="text-gray-700" aria-current="page">{{ $heading }}</span>
        </nav>
        <h1 class="mt-3 text-3xl sm:text-4xl font-bold tracking-tight text-gray-900">{{ $heading }}</h1>
        @isset($intro)<p class="mt-3 max-w-3xl text-base sm:text-lg text-gray-600">{{ $intro }}</p>@endisset
    </div>
</section>
