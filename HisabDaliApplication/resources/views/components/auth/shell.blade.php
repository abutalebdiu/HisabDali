{{--
    Frame for log in, sign up and forgot password, inside the website layout
    (same top menu and footer as the home page). Large screen: a green panel on
    the left with a few points, the form on the right. Phone: the form only.

    <x-auth.shell side="login" :title="..." :intro="..."> form </x-auth.shell>
--}}
@props(['side' => 'login', 'title', 'intro' => null])

@php
    if ($side === 'register') {
        $sideTitle = __('site.home.steps_title');
        $points = array_map(fn ($s) => $s['title'].': '.$s['text'], __('site.home.steps'));
    } else {
        $sideTitle = __('site.auth.side_'.$side.'_title');
        $points = __('site.auth.side_'.$side.'_points');
    }
@endphp

<section class="bg-gradient-to-b from-emerald-50 to-white">
    <div class="mx-auto max-w-5xl px-3 py-6 sm:px-4 sm:py-12">
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-lg lg:flex">
            <aside class="hidden lg:flex lg:w-5/12 flex-col justify-between gap-10 bg-gradient-to-br from-emerald-600 to-teal-700 p-10 text-white">
                <div>
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-white/15"><x-brand.mark class="h-10 w-10" plain /></span>
                    <h2 class="mt-6 text-2xl font-bold">{{ $sideTitle }}</h2>
                    <ul class="mt-6 space-y-4">
                        @foreach ($points as $point)
                            <li class="flex gap-3 text-sm text-emerald-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white/15">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>
                                <span class="min-w-0 flex-1 pt-0.5">{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <p class="rounded-xl bg-white/10 px-4 py-3 text-sm text-emerald-50">{{ __('site.home.trial_note') }}</p>
            </aside>

            <div class="flex-1 px-5 py-7 sm:p-10">
                <div class="mx-auto max-w-md">
                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">{{ $title }}</h1>
                    @if ($intro)
                        <p class="mt-2 text-sm text-gray-600">{{ $intro }}</p>
                    @endif
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
</section>
