{{-- M80.08 What was reported about one ad, and the decision (/admin/ad_reports/{number}). Needs what AdReportDeskController::show gives. Added by hand (batch 20). --}}
@php use App\Modules\AdReview\Support\AdReviews; use App\Support\Display; $locale = app()->getLocale() === 'en' ? 'en' : 'bn'; @endphp
<x-layouts.admin :title="__('ad_review.desk.title').' '.$number">
    <a href="{{ route('admin.ad_reports.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_review.desk.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold"><span class="font-mono">{{ $number }}</span> @if ($ad)@include('classifieds::partials.state')@endif</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card text-sm">
                @if ($ad)
                    <div class="flex gap-3">
                        @if ($photo = $ad->photos->first())<img src="{{ route('admin.ads.photo', [$ad, $photo, 'small']) }}" alt="" loading="lazy" class="h-20 w-28 shrink-0 rounded object-cover">@endif
                        <div class="min-w-0">
                            <p class="break-words font-medium">{{ $ad->title }}</p>
                            <p class="text-gray-600">{{ $ad->category?->path() }} · {{ $ad->priceLabel() }}</p>
                            @if ($ad->held_at)<p class="font-medium text-red-700">{{ __('ad_review.desk.hidden') }}</p>@endif
                            <p class="mt-1"><a href="{{ route('admin.ads.show', $ad) }}" class="text-indigo-700 hover:underline">{{ __('ad_review.desk.open_ad') }}</a></p>
                        </div>
                    </div>
                @else
                    <p class="text-gray-700">{{ __('ad_review.desk.'.($draft ? 'draft' : 'gone')) }}</p>
                @endif
                @if ($poster)<p class="mt-2 text-gray-600">{{ __('classifieds.admin.poster') }}: <a href="{{ route('admin.ad_people.show', $poster) }}" class="text-indigo-700 hover:underline">{{ $poster->name }}</a></p>@endif
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_review.desk.who') }} ({{ Display::number($reports->count()) }})</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($reports as $report)
                        @php $record = $records[(string) $report->user_id] ?? null; @endphp
                        <li class="py-2">
                            <p><span class="font-medium">{{ __('ad_review.report.reasons.'.$report->reason) }}</span> <span class="text-gray-500">{{ AdReviews::day($report->created_at, $locale) }}</span></p>
                            @if ($report->note)<p class="whitespace-pre-line break-words text-gray-800">{{ $report->note }}</p>@endif
                            <p class="text-gray-600">{{ $report->user?->name ?? __('ad_review.admin.nobody') }}. {{ $record ? __('ad_review.desk.record', ['told' => Display::number($record['told']), 'wrong' => Display::number($record['wrong'])]) : __('ad_review.desk.record_none') }}</p>
                            @if ($report->result)<p class="text-gray-600">{{ __('ad_review.report.results.'.$report->result) }}, {{ $report->closer?->name ?? __('ad_review.admin.nobody') }}, {{ AdReviews::day($report->closed_at, $locale) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <div class="min-w-0 space-y-4">
            @if (! $open)<p class="card text-sm text-gray-600">{{ __('ad_review.desk.closed') }}</p>
            @elseif ($own)<p class="card text-sm text-amber-900">{{ __('ad_review.admin.own') }}</p>
            @else
                <form method="POST" action="{{ route('admin.ad_reports.fine', $number) }}" class="card space-y-2">
                    @csrf
                    <button type="submit" class="btn-primary">{{ __('ad_review.desk.fine') }}</button>
                    <p class="help">{{ __('ad_review.desk.fine_help') }}</p>
                </form>
                @if ($ad && $ad->state !== 'rejected')
                    @allowed('admin.ad.update')
                    @include('ad_review::partials.take_down', ['action' => route('admin.ad_reports.down', $number)])
                    @endallowed
                @endif
                @if ($poster)
                    @allowed('admin.ad.sanction')
                    @include('ad_review::partials.give', ['action' => route('admin.ad_reports.person', $number), 'heading' => __('ad_review.desk.person'), 'help' => __('ad_review.desk.person_help'), 'button' => __('ad_review.desk.decide')])
                    @endallowed
                @endif
            @endif
        </div>
    </div>
</x-layouts.admin>
