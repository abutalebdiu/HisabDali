{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Display; @endphp
    <section class="mx-auto max-w-6xl px-4 py-16">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_steps'), 'title' => __('site.home.steps_title'), 'center' => true])
        <ol class="mt-10 grid gap-5 sm:grid-cols-3">
            @foreach (__('site.home.steps') as $i => $step)
                <li class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-emerald-600 text-lg font-bold text-white">{{ Display::number($i + 1) }}</span>
                    <h3 class="mt-4 font-semibold text-gray-900">{{ $step['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </section>
