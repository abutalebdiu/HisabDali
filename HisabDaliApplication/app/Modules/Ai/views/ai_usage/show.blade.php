{{--
    M36.07 The business's AI usage this month (/panel/ai/usage). Added by
    hand: when AI is off for the business (or paused for everyone) only a
    note; otherwise used / limit with a bar, "এই মাসে বাকি {n}টি" (amber at
    10% or less, red at 0 with MSG-M36.07-03), the reset date, the user's
    own count today against the daily limit, and — with
    ai.assistant.usage.view_members — drafts per member (counts only; the
    texts are never shown here). Failed requests are not counted. Batch 11
    (M32.07): the bought AI credit, used after the free drafts, and the way
    to buy more.
--}}
@php
    use App\Support\Display;
    use Carbon\CarbonImmutable;

    $t = $totals;
    $resets = CarbonImmutable::parse($t['resets_on']);
    $tone = $t['remaining'] === 0 ? ($credits > 0 ? 'amber' : 'red') : ($t['low'] ? 'amber' : 'emerald');
@endphp

<x-layouts.panel :title="__('ai_usage.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-4">{{ __('ai_usage.title') }}</h1>

    @if (! $moduleOn)
        <div class="card max-w-2xl">
            <p class="text-gray-700">{{ __('ai_usage.module_off') }}</p>
        </div>
    @else
        @unless ($enabled)
            <p class="mb-4 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('ai_gateway.errors.paused') }}</p>
        @endunless

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('ai_usage.this_month') }}</h2>
                <p class="mt-2 text-2xl font-bold text-gray-900">{{ __('ai_usage.used_of', ['used' => Display::number((string) $t['used']), 'limit' => Display::number((string) $t['limit'])]) }}</p>
                <div class="mt-3 h-3 w-full overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $t['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                    <div @class(['h-3 rounded-full', 'bg-emerald-600' => $tone === 'emerald', 'bg-amber-500' => $tone === 'amber', 'bg-red-600' => $tone === 'red']) style="width: {{ $t['percent'] }}%"></div>
                </div>
                <p @class(['mt-3 font-medium', 'text-emerald-800' => $tone === 'emerald', 'text-amber-800' => $tone === 'amber', 'text-red-800' => $tone === 'red'])>
                    @if ($t['remaining'] === 0 && $credits > 0)
                        {{ __('ai_usage.on_credit') }}
                    @elseif ($t['remaining'] === 0)
                        {{ __('ai_gateway.errors.business_limit', ['limit' => Display::number((string) $t['limit']), 'date' => Display::date($resets)]) }}
                    @else
                        {{ __('ai_usage.remaining', ['n' => Display::number((string) $t['remaining'])]) }}
                    @endif
                </p>
                <p class="mt-1 text-sm text-gray-600">{{ __('ai_usage.resets_on', ['date' => Display::date($resets)]) }}</p>
                <p class="mt-3 text-xs text-gray-500">{{ __('ai_usage.what_counts') }}</p>
            </section>

            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('ai_usage.my_today') }}</h2>
                <p class="mt-2 text-2xl font-bold text-gray-900">{{ __('ai_usage.used_of', ['used' => Display::number((string) $myToday), 'limit' => Display::number((string) $dailyLimit)]) }}</p>
                <p class="mt-1 text-sm text-gray-600">{{ __('ai_usage.my_today_help') }}</p>
            </section>

            <section class="card lg:col-span-2 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-gray-900">{{ __('ai_usage.credit_title') }}</h2>
                    <p class="mt-1 text-2xl font-bold text-gray-900">{{ __('ai_usage.credit_left', ['n' => Display::quantity($credits)]) }}</p>
                    <p class="mt-1 text-sm text-gray-600">{{ $t['credit_drafts'] > 0 ? __('ai_usage.credit_drafts', ['n' => Display::number((string) $t['credit_drafts'])]) : __('ai_usage.credit_help') }}</p>
                </div>
                @if (\App\Support\Access\Access::allows('core.billing.ai_credit.view'))
                    <a href="{{ route('panel.ai_credits.index') }}" @class(['btn-primary' => $t['remaining'] === 0, 'btn-secondary' => $t['remaining'] > 0])>{{ __('ai_usage.credit_buy') }}</a>
                @else
                    <p class="text-sm text-gray-600">{{ __('ai_usage.credit_ask_owner') }}</p>
                @endif
            </section>
        </div>

        @if ($members !== null)
            <section class="card mt-4">
                <h2 class="font-semibold text-gray-900">{{ __('ai_usage.members_title') }}</h2>
                @if ($members === [])
                    <p class="mt-2 text-sm text-gray-600">{{ __('ai_usage.members_empty') }}</p>
                @else
                    <ul class="mt-3 divide-y divide-gray-100 sm:hidden">
                        @foreach ($members as $m)
                            <li class="flex justify-between py-2 text-sm"><span>{{ $m['name'] }}</span><span class="font-medium">{{ Display::number((string) $m['calls']) }}</span></li>
                        @endforeach
                    </ul>
                    <div class="hidden sm:block overflow-x-auto">
                        <table class="table mt-3">
                            <thead><tr><th>{{ __('ai_usage.member') }}</th><th class="text-right">{{ __('ai_usage.drafts') }}</th></tr></thead>
                            <tbody>
                                @foreach ($members as $m)
                                    <tr><td>{{ $m['name'] }}</td><td class="text-right">{{ Display::number((string) $m['calls']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    @endif
</x-layouts.panel>
