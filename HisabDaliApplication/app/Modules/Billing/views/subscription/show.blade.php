{{--
    M32.10 The owner's trial and fee page (/panel/subscription). Added by
    hand: while the fee system is off, only "the pilot is free"; when on,
    this business's status and dates, the plans with their monthly price
    (with this business's discount), and what "limited" means.
--}}
@php
    use App\Modules\Billing\Models\BusinessSubscription;
    use App\Modules\Billing\Support\FeeSettings;
    use App\Modules\Billing\Support\Subscriptions;
    use App\Support\Display;

    $en = app()->getLocale() === 'en';
    $taka = fn (int $paisa) => Display::money($paisa / 100);
    $tones = ['info' => 'bg-sky-50 text-sky-900', 'warn' => 'bg-amber-50 text-amber-900', 'stop' => 'bg-red-50 text-red-900'];
@endphp

<x-layouts.panel :title="__('billing.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-4">{{ __('billing.title') }}</h1>

    @if (! $enabled)
        <div class="card max-w-2xl">
            <p class="font-medium text-emerald-800">{{ __('billing.pilot') }}</p>
            <p class="mt-2 text-sm text-gray-600">{{ __('billing.pilot_later', ['days' => Display::number((string) $settings['trial_days'])]) }}</p>
        </div>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('billing.status') }}</h2>
                @if (! $row)
                    <p class="mt-2 text-sm text-gray-600">{{ __('billing.no_row') }}</p>
                @else
                    <p class="mt-2">@include('billing::business_subscriptions._status', ['row' => $row])</p>
                    <ul class="mt-3 space-y-1 text-sm text-gray-700">
                        @if ($row->status === BusinessSubscription::TRIAL && $row->trial_ends_on)
                            <li class="text-base font-medium text-gray-900">{{ __('billing.trial_until', ['date' => Display::date($row->trial_ends_on)]) }}</li>
                            <li>{{ __('billing.days_left', ['days' => Display::number((string) Subscriptions::daysLeft($row->trial_ends_on))]) }}</li>
                        @endif
                        @if ($row->grace_ends_on && $row->status === BusinessSubscription::GRACE)
                            <li>{{ __('billing.grace_until', ['date' => Display::date($row->grace_ends_on)]) }}</li>
                        @endif
                        @if ($row->paid_until)
                            <li>{{ __('billing.paid_until', ['date' => Display::date($row->paid_until)]) }}</li>
                        @endif
                        @if ($row->plan)
                            <li>{{ __('billing.plan', ['plan' => FeeSettings::planName($row->plan)]) }}</li>
                        @endif
                    </ul>
                    @if ($notice)
                        <p class="mt-3 rounded-lg px-3 py-2 text-sm {{ $tones[$notice['tone']] ?? $tones['info'] }}">{{ $notice['text'] }}</p>
                    @endif
                @endif
                <p class="mt-3 text-sm text-gray-500">{{ __('billing.pay_later') }}</p>
            </section>

            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('billing.limited_title') }}</h2>
                <p class="mt-2 text-sm text-gray-600">{{ __('billing.limited_text') }}</p>
            </section>
        </div>

        <section class="card mt-4">
            <h2 class="font-semibold text-gray-900">{{ __('billing.plans_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing.plans_help') }}</p>
            <div class="mt-4 grid gap-3 grid-cols-2 lg:grid-cols-4">
                @foreach ($plans as $plan)
                    <div @class(['rounded-lg border p-3', 'border-emerald-600 bg-emerald-50' => $row?->plan === $plan['key'], 'border-gray-200' => $row?->plan !== $plan['key']])>
                        <p class="font-medium text-gray-900">{{ $en ? $plan['name_en'] : $plan['name_bn'] }}</p>
                        <p class="mt-1 text-lg font-bold text-gray-900">
                            {{ $plan['price_paisa'] === 0 ? __('billing.free') : __('billing.per_month', ['price' => $taka($plan['price_paisa'])]) }}
                        </p>
                        @if ($plan['price_paisa'] > 0 && FeeSettings::discountFor($position) > 0)
                            <p class="text-xs text-emerald-800">{{ __('billing.your_price', ['price' => $taka(FeeSettings::priceFor($plan['key'], $position))]) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($settings['multi_discount_enabled'])
                <div class="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">
                    <p class="font-medium text-gray-900">{{ __('billing.discount_title') }}</p>
                    <p>{{ __('billing.discount_text', ['second' => Display::number((string) $settings['second_business_discount']), 'third' => Display::number((string) $settings['third_business_discount'])]) }}</p>
                    <p class="text-gray-500">{{ __('billing.this_position', ['n' => Display::number((string) $position)]) }}</p>
                </div>
            @endif
        </section>
    @endif
</x-layouts.panel>
