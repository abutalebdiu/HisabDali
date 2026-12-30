{{--
    M80.07 One ad with everything needed to decide on it (/admin/ads/{ad}): as it will be seen, what the machine found, the price beside
    others, whose it is and what was before, and the buttons. Needs what AdReviewController::show gives. Added by hand (batch 20).
--}}
@php
    use App\Modules\AdReview\Models\AdRejectReason; use App\Modules\AdReview\Support\AdReviews; use App\Modules\Classifieds\Models\Ad; use App\Modules\Classifieds\Support\AdMarket; use App\Support\Display;
    $url = fn ($photo, $size) => route('admin.ads.photo', [$ad, $photo, $size]); $locale = app()->getLocale() === 'en' ? 'en' : 'bn'; $day = fn ($at) => AdReviews::day($at, $locale);
    $running = $sanctions->filter(fn ($s) => $s->isRunning());
@endphp
<x-layouts.admin :title="$ad->number">
    <a href="{{ route('admin.ads.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_review.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold"><span class="font-mono">{{ $ad->number }}</span> @include('classifieds::partials.state')
        @if ($ad->state === Ad::REVIEW)<span class="text-sm font-normal {{ AdReviews::isLate($ad) ? 'text-red-700' : 'text-gray-600' }}">{{ __('ad_review.admin.waits') }}: {{ AdReviews::waited($ad->submitted_at) }}@if (AdReviews::isLate($ad)) · {{ __('ad_review.admin.late') }}@endif</span>
        @elseif ($ad->isLive())<span class="text-sm font-normal text-gray-600">{{ __('ad_review.admin.days_left', ['date' => $day($ad->expires_at)]) }}</span>@endif</h1>
    @if ($reports->isNotEmpty())
        <p class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">@if ($ad->held_at){{ __('ad_review.admin.held') }} @endif{{ __('ad_review.admin.reports', ['count' => Display::number($reports->count())]) }}: {{ $reports->pluck('reason')->unique()->map(fn ($r) => __('ad_review.report.reasons.'.$r))->join(', ') }}.
            @allowed('admin.ad.review')<a href="{{ route('admin.ad_reports.show', $ad->number) }}" class="font-medium underline">{{ __('ad_review.admin.to_reports') }}</a>@endallowed</p>
    @endif
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_review.admin.found') }}</h2>
                <div class="mt-2">@if ((array) $ad->flags === [])<p class="text-gray-600">{{ __('ad_review.admin.found_none') }}</p>@else @include('ad_review::partials.flags', ['flags' => (array) $ad->flags])@endif</div>
                <p class="mt-2 text-gray-700">{{ $range ? __('ad_review.admin.range', ['low' => AdMarket::taka($range['low']), 'high' => AdMarket::taka($range['high']), 'middle' => AdMarket::taka($range['middle']), 'count' => Display::number($range['count'])]) : __('ad_review.admin.range_none') }}</p>
                @include('ad_writer::partials.words', ['for' => 'admin'])
            </section>
            @include('classifieds::partials.ad')
            <section class="card">
                <h2 class="font-semibold">{{ __('classifieds.fields.photos') }}</h2>
                <p class="help">{{ __('classifieds.admin.photo_warning') }}</p>
                <ul class="mt-3 space-y-3">
                    @foreach ($photos as $i => $photo)
                        <li class="flex gap-3 text-sm">
                            <a href="{{ $url($photo, 'big') }}" class="shrink-0"><img src="{{ $url($photo, 'small') }}" alt="{{ __('classifieds.post.photo_n', ['n' => Display::number($i + 1)]) }}" loading="lazy" class="h-20 w-28 rounded border border-gray-200 object-cover"></a>
                            <span class="min-w-0">
                                @foreach ((array) $photo->warnings as $warning)<span class="block text-amber-800">{{ __('classifieds.photo.warnings.'.$warning) }}</span>@endforeach
                                @foreach ($elsewhere->get((string) $photo->getKey(), []) as $there)
                                    <span class="block text-red-700">{{ __('classifieds.admin.'.($there['exact'] ? 'photo_same' : 'photo_like')) }} <a href="{{ route('admin.ads.show', $there['ad']) }}" class="font-mono text-indigo-700 hover:underline">{{ $there['ad']->number }}</a></span>
                                @endforeach
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <div class="min-w-0 space-y-4">
            @if ($own)
                <p class="card text-sm text-amber-900">{{ __('ad_review.admin.own') }}</p>
            @elseif ($ad->state === Ad::REVIEW)
                @allowed('admin.ad.review')
                <form method="POST" action="{{ route('admin.ads.approve', $ad) }}" class="card space-y-2">
                    @csrf
                    <input type="hidden" name="seen" value="{{ AdReviews::version($ad) }}">
                    <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('ad_review.form.approve') }}</button>
                    <p class="help">{{ __('ad_review.form.approve_help') }}</p>
                </form>
                <form method="POST" action="{{ route('admin.ads.send_back', $ad) }}" class="card space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="seen" value="{{ AdReviews::version($ad) }}">
                    <h2 class="font-semibold">{{ __('ad_review.form.fix') }}</h2>
                    <p class="help">{{ __('ad_review.form.fix_help') }}</p>
                    <x-form.select name="fix_reason_key" :label="__('ad_review.form.reason')" :options="AdRejectReason::options(AdRejectReason::FIX)" required />
                    <x-form.textarea name="fix_words" :label="__('ad_review.form.words')" maxlength="400" :help="__('ad_review.form.words_help')" />
                    <button type="submit" class="btn-secondary">{{ __('ad_review.form.fix') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.ads.refuse', $ad) }}" class="card space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="seen" value="{{ AdReviews::version($ad) }}">
                    <h2 class="font-semibold">{{ __('ad_review.form.refuse') }}</h2>
                    <p class="help">{{ __('ad_review.form.refuse_help') }}</p>
                    <x-form.select name="reason_key" :label="__('ad_review.form.reason')" :options="AdRejectReason::options(AdRejectReason::REJECT) + AdRejectReason::options()" required />
                    <x-form.textarea name="words" :label="__('ad_review.form.words')" maxlength="400" />
                    @include('ad_review::partials.ladder')
                    <button type="submit" class="btn-secondary !text-red-700">{{ __('ad_review.form.refuse') }}</button>
                </form>
                @else
                <p class="card text-sm text-gray-600">{{ __('ad_review.admin.view_only') }}</p>
                @endallowed
            @endif
            @if (! $own && $toLook)
                @allowed('admin.ad.review')
                <form method="POST" action="{{ route('admin.ads.looked', $ad) }}" class="card space-y-2 text-sm">
                    @csrf
                    <p>{{ __('ad_review.admin.to_look') }}</p>
                    <button type="submit" class="btn-primary">{{ __('ad_review.admin.looked') }}</button>
                </form>
                @endallowed
            @endif
            <section class="card space-y-1 text-sm">
                <h2 class="font-semibold">{{ __('classifieds.admin.poster') }}</h2>
                <p>@allowed('admin.user.view')<a href="{{ route('admin.users.show', $ad->user_id) }}" class="text-indigo-700 hover:underline">{{ $ad->user?->name }}</a>@else{{ $ad->user?->name }}@endallowed</p>
                <p class="text-gray-600">{{ $ad->business ? __('classifieds.admin.of_business', ['name' => $ad->business->name]) : __('classifieds.admin.person') }}</p>
                <p class="text-gray-600">{{ __('ad_review.admin.since', ['date' => Display::date($ad->user?->created_at?->copy()->timezone('Asia/Dhaka'))]) }} · {{ __('ad_review.admin.'.($ad->user?->mobile_verified_at ? 'proved' : 'not_proved')) }}</p>
                <p class="text-gray-600">{{ __('classifieds.admin.contact') }}: {{ $ad->contact_name }}, {{ __('classifieds.contact.'.$ad->contact_mode) }} {{ $ad->contact_mobile ? $ad->maskedMobile() : '' }}@if ($ad->whatsapp) · {{ __('classifieds.admin.whatsapp') }}@endif</p>
                <p class="text-gray-600">{{ __('ad_categories.options.kind.'.$kind) }} · {{ __('classifieds.mine.sent_on', ['date' => $day($ad->submitted_at)]) }}</p>
                @if ($ad->rules_agreed_at)<p class="text-gray-600">{{ __('classifieds.admin.agreed', ['version' => Display::number($ad->rules_version), 'date' => $day($ad->rules_agreed_at)]) }}</p>@endif
                <p class="text-gray-600">{{ __('ad_review.admin.person_sums', ['count' => Display::number($approved)]) }}</p>
                @foreach ($running as $sanction)<p class="font-medium text-red-700">{{ __('ad_review.admin.running', ['kind' => __('ad_review.kinds.'.$sanction->kind), 'until' => $sanction->until_at ? $day($sanction->until_at) : __('ad_review.no_end')]) }}</p>@endforeach
                @if ($ad->admin_reason)<p class="text-red-700">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
                <p><a href="{{ route('admin.ad_people.show', $ad->user_id) }}" class="text-indigo-700 hover:underline">{{ __('ad_review.admin.person_page') }}</a></p>
            </section>
            @if ($before->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('ad_review.admin.person_before') }}</h2>
                    <ul class="mt-2 space-y-2">@foreach ($before as $decision)<li><a href="{{ route('admin.ads.show', $decision->ad_id) }}" class="font-mono text-indigo-700 hover:underline">{{ $decision->ad?->number }}</a> <span class="text-gray-500">{{ $day($decision->created_at) }}</span><span class="block break-words text-gray-700">{{ __('ad_review.admin.what.'.$decision->what) }}: {{ $decision->why($names) }}</span></li>@endforeach</ul>
                </section>
            @endif
            @if ($others->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('classifieds.admin.others', ['count' => Display::number($others->count())]) }}</h2>
                    <ul class="mt-2 space-y-1">@foreach ($others as $other)<li class="flex flex-wrap items-center gap-2"><a href="{{ route('admin.ads.show', $other) }}" class="font-mono text-indigo-700 hover:underline">{{ $other->number }}</a> <span class="min-w-0 break-words">{{ $other->title }}</span> @include('classifieds::partials.state', ['ad' => $other])</li>@endforeach</ul>
                </section>
            @endif
            @if ($decisions->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('ad_review.admin.history') }}</h2>
                    <ul class="mt-2 space-y-2">@foreach ($decisions as $decision)<li><span class="text-gray-500">{{ $day($decision->created_at) }}</span> {{ $decision->by_machine ? __('ad_review.admin.machine') : ($decision->admin?->name ?? __('ad_review.admin.nobody')) }} {{ __('ad_review.admin.what.'.$decision->what) }}@if ($decision->why($names) !== '')<span class="block break-words text-gray-700">{{ $decision->why($names) }}</span>@endif</li>@endforeach</ul>
                </section>
            @endif
            @if (! $own && ! in_array($ad->state, [Ad::REVIEW, Ad::REJECTED], true))
                @allowed('admin.ad.update')
                @include('ad_review::partials.take_down', ['action' => route('admin.ads.take_down', $ad)])
                @endallowed
            @endif
        </div>
    </div>
</x-layouts.admin>
