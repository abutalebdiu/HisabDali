{{--
    M32.10 The owner's trial and fee page (/panel/subscription). Added by
    hand: while the fee system is off, only "the pilot is free"; when on,
    this business's status and dates, the plans with their monthly price
    (with this business's discount), and what "limited" means.
    Batch 10 (M32.01 to M32.03): the unpaid invoice first, the next bill, the
    plan chooser with what each plan opens and includes, and add-ons in use.
--}}
@php
    use App\Modules\Billing\Models\BillingPlan;
    use App\Modules\Billing\Models\BusinessSubscription;
    use App\Modules\Billing\Support\Entitlements;
    use App\Modules\Billing\Support\FeeSettings;
    use App\Modules\Billing\Support\Subscriptions;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $tones = ['info' => 'bg-sky-50 text-sky-900', 'warn' => 'bg-amber-50 text-amber-900', 'stop' => 'bg-red-50 text-red-900'];
    $modules = Entitlements::moduleOptions();
    $discount = FeeSettings::discountFor($position);
    $nextTotal = array_sum(array_column($next, 'amount_paisa'));
    $day = fn (string $d) => Display::date(new \DateTimeImmutable($d));
@endphp

<x-layouts.panel :title="__('billing.title')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('billing.title') }}</h1>
        @if ($enabled)
            <a href="{{ route('panel.subscription.invoices.index') }}" class="btn-secondary">{{ __('billing.invoices') }}</a>
        @endif
    </div>

    @if (! $enabled)
        <div class="card max-w-2xl">
            <p class="font-medium text-emerald-800">{{ __('billing.pilot') }}</p>
            <p class="mt-2 text-sm text-gray-600">{{ __('billing.pilot_later', ['days' => Display::number((string) $settings['trial_days'])]) }}</p>
        </div>
    @else
        @if ($open)
            <a href="{{ route('panel.subscription.invoices.show', $open) }}" @class(['mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl p-4', 'bg-red-50 text-red-900' => $open->isOverdue(), 'bg-amber-50 text-amber-900' => ! $open->isOverdue()])>
                <span><span class="block font-semibold">{{ $open->pendingPayment() ? __('billing.open_checking') : __('billing.open_invoice', ['total' => $open->totalText()]) }}</span><span class="text-sm">{{ $open->number }} · {{ __('platform_invoices.fields.due_on') }} {{ Display::date($open->due_on) }}</span></span>
                <span class="btn-primary">{{ $open->pendingPayment() ? __('ui.view') : __('billing.pay_now') }}</span>
            </a>
        @endif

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
                        @if ($row->next_plan && $row->next_plan !== $row->plan)
                            <li>{{ __('billing.next_plan', ['plan' => FeeSettings::planName($row->next_plan)]) }}</li>
                        @endif
                    </ul>
                    @if ($notice)
                        <p class="mt-3 rounded-lg px-3 py-2 text-sm {{ $tones[$notice['tone']] ?? $tones['info'] }}">{{ $notice['text'] }}</p>
                    @endif
                @endif
            </section>

            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('billing.next_bill') }}</h2>
                @if ($open)
                    <p class="mt-2 text-sm text-gray-600">{{ __('billing.next_after_open') }}</p>
                @elseif ($next !== [])
                    <p class="mt-2 text-lg font-bold">{{ Money::show($nextTotal) }}</p>
                    <p class="text-sm text-gray-600">{{ __('billing.next_period', ['from' => $day($next[0]['period_start']), 'to' => $day($next[0]['period_end'])]) }}</p>
                    @if (count($next) > 1)
                        <ul class="mt-2 text-sm text-gray-600">
                            @foreach ($next as $line)
                                <li class="flex justify-between gap-3"><span>{{ app()->getLocale() === 'en' ? $line['name_en'] : $line['name_bn'] }}</span><span>{{ Money::show($line['amount_paisa']) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ((float) $settings['vat_percent'] > 0)<p class="text-xs text-gray-500">{{ __('billing.plus_vat', ['percent' => Display::quantity($settings['vat_percent'])]) }}</p>@endif
                    @allowed('core.billing.subscription.update')
                    <form method="POST" action="{{ route('panel.subscription.invoice') }}" class="mt-3">
                        @csrf
                        @if ($terms !== [])
                            <fieldset class="mb-3 space-y-1.5 text-sm">
                                <legend class="mb-1 font-medium text-gray-900">{{ __('billing.how_long') }}</legend>
                                <label class="flex items-center gap-2"><input type="radio" name="months" value="1" checked class="h-4 w-4 border-gray-300 text-emerald-700"> {{ __('billing.one_month', ['total' => Money::show($nextTotal)]) }}</label>
                                @foreach ($terms as $term)
                                    <label class="flex items-start gap-2"><input type="radio" name="months" value="{{ $term['months'] }}" class="mt-0.5 h-4 w-4 border-gray-300 text-emerald-700">
                                        <span>{{ __('billing.term', ['months' => Display::number((string) $term['months']), 'total' => Money::show($term['amount_paisa'])]) }}
                                            <span class="block text-xs text-gray-500">{{ __('billing.term_until', ['date' => $day($term['until'])]) }}@if ($term['saved_paisa'] > 0). {{ $term['free_months'] > 0 ? __('billing.term_free', ['months' => Display::number((string) $term['free_months']), 'saved' => Money::show($term['saved_paisa'])]) : __('billing.term_percent', ['percent' => Display::quantity($term['percent']), 'saved' => Money::show($term['saved_paisa'])]) }}@endif</span></span></label>
                                @endforeach
                                @error('months')<p class="error">{{ $message }}</p>@enderror
                            </fieldset>
                        @endif
                        <button type="submit" class="btn-secondary">{{ __('billing.pay_early') }}</button>
                    </form>
                    @endallowed
                @else
                    <p class="mt-2 text-sm text-gray-600">{{ __('billing.nothing_due') }}</p>
                @endif

                @if ($meters !== [])
                    <h3 class="mt-4 text-sm font-semibold">{{ __('billing.addons') }}</h3>
                    <ul class="mt-1 divide-y divide-gray-100 text-sm">
                        @foreach ($meters as $m)
                            <li class="flex justify-between gap-3 py-1.5">
                                <span>{{ $m['meter']->label() }}<span class="block text-xs text-gray-500">{{ __('billing.addon_line', ['now' => Display::number((string) $m['now']), 'free' => Display::number((string) $m['free'])]) }}</span></span>
                                <span class="whitespace-nowrap">{{ $m['extra'] > 0 ? __('billing.addon_extra', ['extra' => Display::number((string) $m['extra']), 'price' => $m['meter']->priceText()]) : __('billing.free') }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-1 text-xs text-gray-500">{{ __('billing.addon_help') }}</p>
                @endif
            </section>
        </div>

        <section class="card mt-4">
            <h2 class="font-semibold text-gray-900">{{ __('billing.plans_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing.plans_help') }}</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($plans as $option)
                    @php
                        $chosen = $plan?->key === $option->key;
                        $fee = (int) ($prices[$option->key]['fee'] ?? 0);
                    @endphp
                    <div @class(['flex flex-col rounded-lg border p-4', 'border-emerald-600 bg-emerald-50' => $chosen, 'border-gray-200' => ! $chosen])>
                        <p class="font-medium text-gray-900">{{ $option->label() }}</p>
                        <p class="mt-1 text-lg font-bold text-gray-900">{{ $fee === 0 ? __('billing.free') : __('billing.per_month', ['price' => Money::show($fee)]) }}</p>
                        @if ($fee > 0 && $discount > 0)
                            <p class="text-xs text-emerald-800">{{ __('billing.your_price', ['price' => Money::show($fee - \App\Modules\Billing\Support\InvoiceMath::discount($fee, (float) $discount))]) }}</p>
                        @endif
                        @foreach ($prices[$option->key]['modules'] ?? [] as $module)
                            <p class="text-xs text-gray-700">+ {{ app()->getLocale() === 'en' ? $module['name_en'] : $module['name_bn'] }}: {{ __('billing.per_month', ['price' => Money::show($module['price_paisa'])]) }}</p>
                        @endforeach
                        @if ($option->note() !== '')<p class="mt-1 text-xs text-gray-500">{{ $option->note() }}</p>@endif
                        <ul class="mt-2 mb-3 space-y-0.5 text-xs text-gray-600">
                            <li>{{ $option->module_mode === BillingPlan::ALL_MODULES ? __('billing.all_modules') : __('billing.some_modules', ['modules' => collect($option->module_keys)->map(fn ($k) => $modules[$k] ?? $k)->implode(', ')]) }}</li>
                            @foreach ($meters as $m)
                                <li>{{ $m['meter']->label() }}: {{ __('billing.included', ['count' => Display::number((string) \App\Modules\Billing\Support\Meters::free($m['meter'], $option))]) }}</li>
                            @endforeach
                        </ul>
                        <div class="mt-auto">
                            @if ($chosen)
                                <p class="text-sm font-medium text-emerald-800">✓ {{ __('billing.chosen') }}</p>
                            @elseif ($row)
                                @allowed('core.billing.subscription.update')
                                <form method="POST" action="{{ route('panel.subscription.plan') }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="plan" value="{{ $option->key }}">
                                    <button type="submit" class="btn-secondary w-full">{{ __('billing.choose') }}</button>
                                </form>
                                @endallowed
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @error('plan')<p class="error">{{ $message }}</p>@enderror

            {{-- Batch 11 (M32.13): what each own business gets. --}}
            @if ($settings['multi_discount_enabled'] && $mine !== [])
                <div class="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">
                    <p class="font-medium text-gray-900">{{ __('billing.discount_title') }}</p>
                    <ul class="mt-1">
                        @foreach ($mine as $own)
                            <li @class(['font-medium' => $own['open']])>{{ $own['name'] }}: {{ $own['free'] ? __('billing.free') : ($own['percent'] > 0 ? __('billing.discount_line', ['percent' => Display::number((string) $own['percent'])]) : __('billing.discount_none')) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        <section class="card mt-4">
            <h2 class="font-semibold text-gray-900">{{ __('billing.limited_title') }}</h2>
            <p class="mt-2 text-sm text-gray-600">{{ __('billing.limited_text') }}</p>
        </section>
    @endif
</x-layouts.panel>
