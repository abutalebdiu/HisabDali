{{-- Heading of a website section. @include('site.partials.section-head', ['eyebrow' => ..., 'title' => ..., 'text' => ..., 'center' => true]) --}}
<div @class(['max-w-2xl', 'mx-auto text-center' => $center ?? false])>
    @isset($eyebrow)<p class="text-sm font-semibold text-emerald-700">{{ $eyebrow }}</p>@endisset
    <h2 class="mt-1 text-2xl sm:text-3xl font-bold tracking-tight text-gray-900">{{ $title }}</h2>
    @isset($text)<p class="mt-3 text-gray-600">{{ $text }}</p>@endisset
</div>
