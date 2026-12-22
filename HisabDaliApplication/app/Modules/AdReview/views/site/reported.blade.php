{{-- M80.08 A report was sent (/ads/{slug}/reported). Added by hand (batch 20). --}}
<x-layouts.market :title="__('ad_review.report.done_title')" active="ads" :sample="false">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('ad_review.report.done_title') }}</h1>
        <p class="mt-3 text-gray-700" role="status">{{ __('ad_review.report.done_text', ['hours' => \App\Support\Display::number((int) \App\Modules\Classifieds\Support\AdSettings::get('report_hours'))]) }}</p>
        <p class="mt-3 text-sm text-gray-600">{{ __('ad_review.report.money_lost') }}</p>
        <a href="{{ route('ads.index') }}" class="btn-primary mt-5 h-11 px-6">{{ __('ad_review.report.done_more') }}</a>
    </div>
</x-layouts.market>
