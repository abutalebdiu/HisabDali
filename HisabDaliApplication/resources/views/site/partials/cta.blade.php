{{-- Green band near the end of a page: start free, or ask us. Optional 'title' and 'text'. --}}
<section class="mx-auto max-w-6xl px-4 py-14">
    <div class="rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 px-6 py-10 text-white sm:px-12 lg:flex lg:items-center lg:justify-between lg:gap-10">
        <div class="max-w-2xl">
            <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">{{ $title ?? __('site.common.cta_title') }}</h2>
            <p class="mt-2 text-emerald-50">{{ $text ?? __('site.home.trial_note') }}</p>
        </div>
        <div class="mt-6 grid gap-3 sm:flex lg:mt-0 lg:shrink-0">
            <a href="{{ route('register') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap gap-2 rounded-lg bg-white px-6 font-semibold text-emerald-800 shadow-sm hover:bg-emerald-50">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            <a href="{{ route('site.contact') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap rounded-lg border border-white/60 px-6 font-medium text-white hover:bg-white/10">{{ __('site.nav.contact') }}</a>
        </div>
    </div>
</section>
