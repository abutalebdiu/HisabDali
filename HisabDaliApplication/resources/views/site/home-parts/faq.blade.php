{{-- Front page of the website: questions the admin wrote (M24.06). Needs $faqs (list of q and a). Added by hand (batch 15). --}}
@if ($faqs !== [])
    <section class="bg-gray-50">
        <div class="mx-auto max-w-3xl px-4 py-16">
            @include('site.partials.section-head', ['title' => __('home_content.faq_title'), 'center' => true])
            <div class="mt-8">@include('site.partials.faq', ['items' => $faqs])</div>
        </div>
    </section>
@endif
