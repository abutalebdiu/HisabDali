{{--
    M22.07 SMS balance (SRS R1 Part 7 §7.8). Written by hand: the segments
    left, the alert when low or used up (BR-M22.07-02, -03; the in-app
    stand-in until the inbox M22.02), the owner's low-balance limit
    (businesses.settings sms.low_balance_alert, 0 to 100,000) and every
    change of the balance with what was left after it.
--}}
@php
    use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '';
@endphp

<x-layouts.panel :title="__('sms.balance.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('sms.balance.title') }}</h1>
        @allowed('core.notification.sms.view')
        <a href="{{ route('panel.sms.index') }}" class="btn-secondary">{{ __('sms.balance.see_log') }}</a>
        @endallowed
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('sms.balance.intro') }}</p>

    @if ($balance === 0)
        <div class="alert-error mb-4" role="alert">{{ __('sms.balance.stopped') }} {{ __('sms.balance.buy_hint') }}</div>
    @elseif ($low)
        <div class="rounded-lg bg-amber-50 text-amber-900 ring-1 ring-amber-200 px-4 py-3 mb-4" role="status">{{ __('sms.alert.low', ['count' => Display::quantity($balance)]) }}. {{ __('sms.balance.buy_hint') }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
        <div class="card">
            <p class="text-sm text-gray-500">{{ __('sms.balance.left') }}</p>
            <p @class(['text-3xl font-semibold', 'text-rose-700' => $balance === 0, 'text-amber-700' => $balance > 0 && $low, 'text-emerald-700' => ! $low])>{{ __('sms.balance.count', ['count' => Display::quantity($balance)]) }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $limit > 0 ? __('sms.balance.limit_now', ['count' => Display::quantity($limit)]) : __('sms.balance.limit_off') }}</p>
        </div>

        @allowed('core.business.settings.update')
        <form method="POST" action="{{ route('panel.sms.alert_update') }}" class="card grid gap-3 content-start">
            @csrf
            @method('PUT')
            <x-form.number name="low_balance_alert" :label="__('sms.balance.low_limit')" :value="$limit" :decimals="0" :help="__('sms.balance.low_limit_help')" required />
            <div><button type="submit" class="btn-primary">{{ __('sms.balance.save') }}</button></div>
        </form>
        @endallowed
    </div>

    <h2 class="font-semibold mb-2">{{ __('sms.balance.entries') }}</h2>

    @if ($entries->isEmpty())
        <p class="card text-center py-8 text-gray-600">{{ __('sms.balance.no_entries') }}</p>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:hidden">
            @foreach ($entries as $entry)
                <li class="card !p-4">
                    <span class="flex items-start justify-between gap-2">
                        <span class="font-medium">{{ __('sms.reasons.'.$entry->reason) }}</span>
                        <span @class(['shrink-0 font-semibold', 'text-rose-700' => $entry->change < 0, 'text-emerald-700' => $entry->change > 0])>{{ $entry->change > 0 ? '+' : '−' }}{{ Display::quantity(abs($entry->change)) }}</span>
                    </span>
                    <span class="block text-xs text-gray-500 mt-0.5">{{ $time($entry->created_at) }} · {{ __('sms.balance.after') }} {{ Display::quantity($entry->balance_after) }}</span>
                    @if ($entry->note)
                        <span class="block text-xs text-gray-600 mt-0.5">{{ $entry->note }}</span>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('sms.when') }}</th>
                        <th>{{ __('sms.balance.reason') }}</th>
                        <th class="text-right">{{ __('sms.balance.change') }}</th>
                        <th class="text-right">{{ __('sms.balance.after') }}</th>
                        <th>{{ __('sms.balance.note') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="whitespace-nowrap">
                                @if ($entry->ref_type === (new \App\Modules\Sms\Models\SmsMessage)->getMorphClass() && $entry->ref_id)
                                    <a href="{{ route('panel.sms.show', $entry->ref_id) }}" class="text-emerald-700 hover:underline">{{ $time($entry->created_at) }}</a>
                                @else
                                    {{ $time($entry->created_at) }}
                                @endif
                            </td>
                            <td>{{ __('sms.reasons.'.$entry->reason) }}</td>
                            <td @class(['text-right whitespace-nowrap', 'text-rose-700' => $entry->change < 0, 'text-emerald-700' => $entry->change > 0])>{{ $entry->change > 0 ? '+' : '−' }}{{ Display::quantity(abs($entry->change)) }}</td>
                            <td class="text-right">{{ Display::quantity($entry->balance_after) }}</td>
                            <td class="text-sm text-gray-600">{{ $entry->note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</x-layouts.panel>
