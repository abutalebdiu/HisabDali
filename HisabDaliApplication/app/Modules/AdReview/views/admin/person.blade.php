{{-- M80.08 One person of the ads: what holds, what was, their ads, and hiding, shutting out or lifting by hand (/admin/ad_people/{user}). Needs what AdPeopleController::show gives. Added by hand (batch 20). --}}
@php
    use App\Modules\AccountSecurity\Support\Mobile; use App\Modules\AdReview\Support\AdReviews; use App\Modules\AdReview\Support\AdSanctions; use App\Support\Display;
    $locale = app()->getLocale() === 'en' ? 'en' : 'bn';
@endphp
<x-layouts.admin :title="$person->name">
    <a href="{{ route('admin.ad_people.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_review.person.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $person->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ Display::digits(Mobile::masked($person->mobile)) }} · {{ __('ad_review.admin.'.($person->mobile_verified_at ? 'proved' : 'not_proved')) }} · {{ __('ad_review.admin.since', ['date' => Display::date($person->created_at?->copy()->timezone('Asia/Dhaka'))]) }}
        @allowed('admin.user.view')· <a href="{{ route('admin.users.show', $person) }}" class="text-indigo-700 hover:underline">{{ __('admin.menu.users') }}</a>@endallowed</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_review.person.sanctions') }}</h2>
                @if ($sanctions->isEmpty())<p class="mt-2 text-gray-600">{{ __('ad_review.person.sanctions_none') }}</p>@endif
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($sanctions as $sanction)
                        <li class="py-3">
                            @include('ad_review::partials.sanction')
                            @if ($sanction->ad && ! $sanction->ad->isDraft())<a href="{{ route('admin.ads.show', $sanction->ad_id) }}" class="font-mono text-indigo-700 hover:underline">{{ $sanction->ad->number }}</a>@endif
                            @if ($sanction->isRunning() && ! $own)
                                @allowed('admin.ad.sanction')
                                <form method="POST" action="{{ route('admin.ad_people.lift', $sanction) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>
                                    @csrf
                                    <label class="min-w-0 flex-1"><span class="label">{{ __('ad_review.person.lift_reason') }}</span><input type="text" name="lift_reason" maxlength="400" class="input" required></label>
                                    <button type="submit" class="btn-secondary">{{ __('ad_review.person.lift') }}</button>
                                </form>
                                @endallowed
                            @endif
                        </li>
                    @endforeach
                </ul>
                @error('lift_reason')<p class="error" role="alert">{{ $message }}</p>@enderror
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_review.person.decisions') }}</h2>
                @if ($decisions->isEmpty())<p class="mt-2 text-gray-600">{{ __('ad_review.person.decisions_none') }}</p>@endif
                <ul class="mt-2 space-y-2">@foreach ($decisions as $decision)<li>@if ($decision->ad && ! $decision->ad->isDraft())<a href="{{ route('admin.ads.show', $decision->ad_id) }}" class="font-mono text-indigo-700 hover:underline">{{ $decision->ad->number }}</a>@else<span class="font-mono">{{ $decision->ad?->number }}</span>@endif <span class="text-gray-500">{{ AdReviews::day($decision->created_at, $locale) }}</span><span class="block break-words text-gray-700">{{ __('ad_review.admin.what.'.$decision->what) }}: {{ $decision->why($names) }}</span></li>@endforeach</ul>
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_review.person.ads') }}</h2>
                @if ($ads->isEmpty())<p class="mt-2 text-gray-600">{{ __('ad_review.person.ads_none') }}</p>@endif
                <ul class="mt-2 space-y-1">@foreach ($ads as $ad)<li class="flex flex-wrap items-center gap-2"><a href="{{ route('admin.ads.show', $ad) }}" class="font-mono text-indigo-700 hover:underline">{{ $ad->number }}</a> <span class="min-w-0 break-words">{{ $ad->title }}</span> @include('classifieds::partials.state')</li>@endforeach</ul>
            </section>
        </div>
        <div class="min-w-0 space-y-4">
            <section class="card space-y-2 text-sm">
                <p>{{ __('ad_review.person.about', ['count' => Display::number($about)]) }}</p>
                <p>{{ $told['told'] > 0 ? __('ad_review.desk.record', ['told' => Display::number($told['told']), 'wrong' => Display::number($told['wrong'])]) : __('ad_review.desk.record_none') }}</p>
                <p>{{ __('ad_review.person.next_step', ['step' => AdSanctions::stepWords($step)]) }}</p>
                @if ($known)<p class="font-medium text-emerald-700">{{ __('ad_review.person.known') }}</p><p class="help">{{ __('ad_review.person.known_help') }}</p>@endif
            </section>
            @if ($own)<p class="card text-sm text-amber-900">{{ __('ad_review.person.own') }}</p>
            @else
                @allowed('admin.ad.sanction')
                @include('ad_review::partials.give', ['action' => route('admin.ad_people.give', $person), 'heading' => __('ad_review.person.give'), 'button' => __('ad_review.person.give')])
                @endallowed
            @endif
        </div>
    </div>
</x-layouts.admin>
