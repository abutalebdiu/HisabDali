{{-- Front page of the shop: questions the admin wrote (M24.06). Added by hand (batch 15). --}}
@if ($content['faqs'] !== [])
    <section class="mt-10">
        <h2 class="mb-4 text-xl font-bold text-gray-900">{{ __('home_content.faq_title') }}</h2>
        @include('site.partials.faq', ['items' => $content['faqs']])
    </section>
@endif
