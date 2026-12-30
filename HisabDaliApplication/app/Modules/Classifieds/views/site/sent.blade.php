{{--
    M80.02, M80.09 One of the poster's own ads that was sent (/account/ads/{ad}):
    where it stands, buttons, "sold", the money in one's own book, figures by day,
    and the ad as buyers read it. Needs $ad, $photos, $sums, $days, $span, $marks,
    $voucher, $books. Added by hand (batch 19, 20).
--}}
@php
    use App\Modules\AdBoosts\Support\AdLife; use App\Modules\Classifieds\Support\AdStats; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $url = fn ($photo, $size) => route('ads.photo', [$photo, $size]); $note = __('classifieds.mine.state_note'); $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')); $left = AdLife::daysLeft($ad);
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
@endphp
<x-layouts.site :title="$ad->shownTitle()">
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        <a href="{{ route('account.ads') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('classifieds.mine.title') }}</a>
        <h1 class="break-words text-xl font-bold text-gray-900">{{ $ad->shownTitle() }}</h1>
        <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600">@include('classifieds::partials.state') <span class="font-mono">{{ $ad->number }}</span> · {{ __('classifieds.mine.sent_on', ['date' => $day($ad->submitted_at)]) }}
            @if ($left !== null) · {{ __('ad_boosts.mine.left', ['days' => Display::number($left), 'date' => $day($ad->expires_at)]) }}
            @elseif ($ad->state === 'expired' && $ad->expires_at) · {{ __('ad_boosts.mine.ended_on', ['date' => $day($ad->expires_at)]) }}
            @elseif ($ad->state === 'sold' && $ad->sold_at) · {{ __('ad_boosts.mine.sold_on', ['date' => $day($ad->sold_at)]) }}@if ($ad->sold_paisa) {{ __('ad_boosts.mine.sold_at', ['amount' => Money::show($ad->sold_paisa)]) }}@endif @endif</p>
        @include('ad_review::partials.mine_person')
        @isset($note[$ad->state])<p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ $note[$ad->state] }}</p>@endisset
        @if ($ad->admin_reason)<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
        @include('ad_review::partials.mine_ad')
        @if ($ad->low_until?->isFuture() && $ad->state === 'live')<p class="text-sm text-amber-800">{{ __('ad_boosts.mine.low', ['date' => $day($ad->low_until)]) }}</p>@endif
        @foreach ($marks as $feature => $date)<p class="text-sm font-medium text-emerald-700">{{ __('ad_boosts.runs_until', ['what' => __('ad_prices.options.feature.'.$feature), 'date' => $date]) }}</p>@endforeach

        <div>@include('classifieds::partials.mine_buttons')
            @if ($ad->isShown())<p class="mt-2 text-sm"><a href="{{ route('ads.show', $ad->slug) }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_boosts.mine.public') }}</a> <span class="text-xs text-gray-500">· {{ __('ad_boosts.mine.renew_help') }}</span></p>@endif</div>

        @if ($ad->state === 'sold' && ($voucher || $books !== []))
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ __('ad_boosts.income.title') }}</h2>
                @if ($voucher)
                    <p class="mt-1 text-sm text-gray-700">{{ __('ad_boosts.income.written') }} <a href="{{ route('panel.incomes.show', ['voucher' => $voucher, 'business' => $voucher->business_id]) }}" class="font-medium text-emerald-700 hover:underline">{{ $voucher->number }}</a></p>
                @else
                    <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.income.help', ['amount' => Money::show($ad->sold_paisa)]) }}</p>
                    <form method="POST" action="{{ route('account.ads.income', $ad) }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <div class="min-w-0 flex-1">
                            <label for="income" class="label">{{ __('ad_boosts.income.account') }}</label>
                            <select id="income" name="income" class="input" required>
                                @foreach ($books as $book => $accounts)<optgroup label="{{ $book }}">@foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</optgroup>@endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn-primary h-11">{{ __('ad_boosts.income.button') }}</button>
                    </form>
                @endif
                @error('income')<p class="error mt-2" role="alert">{{ $message }}</p>@enderror
            </section>
        @endif

        @include('ad_writer::partials.words', ['for' => 'own'])
        @include('ad_writer::partials.auto')
        @include('ad_ratings::partials.sold_ask')
        @if (in_array($ad->state, AdLife::SELLABLE, true))
            <section class="{{ $box }}" id="sold">
                <h2 class="font-semibold text-gray-900">{{ __('ad_boosts.mine.sold_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.mine.sold_help') }}</p>
                <form method="POST" action="{{ route('account.ads.sold', $ad) }}" class="mt-3 space-y-3" novalidate>
                    @csrf
                    <x-form.number name="sold_for" :label="__('ad_boosts.mine.sold_for')" :decimals="2" :help="__('ad_boosts.mine.sold_for_help')" />
                    @include('ad_ratings::partials.sold_buyer')
                    <button type="submit" class="btn-primary h-11">{{ __('ad_boosts.mine.sold_button') }}</button>
                </form>
            </section>
        @endif

        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ __('ad_boosts.mine.figures') }}</h2>
            <dl class="mt-3 grid grid-cols-3 gap-3 text-center sm:grid-cols-6">
                @foreach (AdStats::WHAT as $what)<div class="rounded-xl bg-gray-50 p-2"><dt class="text-xs text-gray-500">{{ __('ad_boosts.mine.what.'.$what) }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number($sums[$what]) }}</dd></div>@endforeach
            </dl>
            <h3 class="mt-4 text-sm font-medium text-gray-700">{{ __('ad_boosts.mine.by_day', ['days' => Display::number($span)]) }}</h3>
            @if ($days === [])
                <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.mine.no_days') }}</p>
            @else
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-gray-500"><th class="py-1 pr-3">{{ __('ad_boosts.mine.day') }}</th>@foreach (AdStats::WHAT as $what)<th class="px-2 py-1 text-right">{{ __('ad_boosts.mine.what.'.$what) }}</th>@endforeach</tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($days as $row)<tr><td class="whitespace-nowrap py-1 pr-3">{{ Display::date(Carbon::parse($row['day'])) }}</td>@foreach (AdStats::WHAT as $what)<td class="px-2 py-1 text-right">{{ Display::number($row[$what]) }}</td>@endforeach</tr>@endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="mt-3 text-xs text-gray-500">{{ __('ad_boosts.mine.figures_note') }}</p>
        </section>

        @include('classifieds::partials.ad')
    </section>
</x-layouts.site>
