{{-- M80.08 What cannot be advertised, from the admin's lists, and the steps for the same ad again and again: for the page of the rules. Added by hand (batch 20). --}}
@php
    use App\Modules\Classifieds\Support\AdSettings; use App\Modules\Sellers\Models\ModerationRule; use App\Support\Display;
    $rules = ModerationRule::query()->active()->where('match_type', ModerationRule::WORDS)->orderBy('title_bn')->get();
    $no = $rules->where('action', ModerationRule::BLOCK);
    $look = $rules->where('action', ModerationRule::REVIEW);
    $words = AdSettings::bannedWords();
    $days = collect(['low_hours', 'low_days', 'hide_days', 'ban_days'])->mapWithKeys(fn ($k) => [$k => Display::number((int) AdSettings::get($k))])->all();
@endphp
@if ($no->isNotEmpty() || $words !== [])
    <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="forbidden">
        <h2 class="text-lg font-semibold text-gray-900">{{ __('ad_review.forbidden.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('ad_review.forbidden.intro') }}</p>
        <ul class="mt-3 space-y-2 text-sm text-gray-700">
            @foreach ($no as $rule)<li><span class="font-medium text-gray-900">{{ $rule->label() }}</span>@if ($rule->reason() !== '')<span class="block text-gray-600">{{ $rule->reason() }}</span>@endif</li>@endforeach
        </ul>
        @if ($words !== [])<p class="mt-3 break-words text-sm text-gray-700">{{ __('ad_review.forbidden.words') }} {{ implode(', ', $words) }}</p>@endif
        @if ($look->isNotEmpty())<p class="mt-3 break-words text-sm text-gray-700">{{ __('ad_review.forbidden.check') }} {{ $look->map(fn ($r) => $r->label())->join(', ') }}</p>@endif
    </section>
@endif
<section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
    <h2 class="text-lg font-semibold text-gray-900">{{ __('ad_review.forbidden.ladder') }}</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">
        @foreach (array_keys(__('ad_review.forbidden.ladder_steps')) as $i)<li>{{ __('ad_review.forbidden.ladder_steps.'.$i, $days) }}</li>@endforeach
    </ul>
</section>
