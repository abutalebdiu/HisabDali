{{-- M18.04 Money for the sellers (admin): what may go now, what waits, what went. Needs $holds, $due, $tab, $search. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Support\Holds; use App\Support\Display;
    $day = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y')) : '—';
@endphp
<x-layouts.admin :title="__('online_payment.nav.holds')">
    @include('online_payments::partials.nav', ['active' => 'holds'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('online_payment.nav.holds') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_payment.holds_intro') }}</p>
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @foreach (['due', 'held', 'released'] as $key)
            <a href="{{ route('admin.online_payments.holds', array_filter(['show' => $key, 'q' => $search])) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ __('online_payment.hold_tabs.'.$key) }}@if ($key === 'due') · {{ Money::show($due) }}@endif</a>
        @endforeach
        <form method="GET" action="{{ route('admin.online_payments.holds') }}" class="flex w-full gap-2 sm:ml-auto sm:w-auto" role="search">
            <input type="hidden" name="show" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('online_payment.search_holds') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>
    @if ($holds->isEmpty())
        <p class="card text-gray-600">{{ __('online_payment.empty_holds') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('online_payment.fields.order') }}</th><th>{{ __('online_payment.fields.seller') }}</th><th class="text-right">{{ __('online_payment.fields.left') }}</th><th class="text-right">{{ __('online_payment.fields.kept') }}</th><th class="text-right">{{ __('online_payment.fields.net') }}</th><th>{{ __('online_payment.fields.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($holds as $hold)
                        @php
                            $done = $hold->state === PaymentHold::RELEASED;
                            $f = $done ? ['left' => $hold->left(), 'withheld' => $hold->withheld_paisa, 'fee' => $hold->fee_paisa + $hold->offset_paisa, 'net' => $hold->released_paisa] : Holds::figures($hold);
                            $why = $done ? null : Holds::whyNot($hold);
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap">@if ($url = $hold->adminUrl())<a href="{{ $url }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $hold->number() }}</a>@else<span class="font-mono">{{ $hold->number() }}</span>@endif<span class="block font-mono text-xs text-gray-500">{{ $hold->payment->number }}</span></td>
                            <td>{{ $hold->business?->name }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($f['left']) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($f['withheld'] + $f['fee']) }}</td>
                            <td class="whitespace-nowrap text-right font-semibold">{{ Money::show($f['net']) }}</td>
                            <td>
                                @if ($hold->payout)<a href="{{ route('admin.seller_payouts.show', $hold->payout->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $hold->payout->number }}</a> @endif
                                @if ($done){{ $day($hold->sent_on) }} · <span class="font-mono">{{ $hold->reference }}</span>
                                @elseif ($why !== null){{ __('online_payment.not_yet.'.$why) }}@if ($why === 'days') ({{ $day($hold->release_from) }})@endif
                                @else
                                    {{ __('online_payment.since', ['day' => $day($hold->release_from)]) }}
                                    @if ($single && $hold->payout_id === null)
                                    @allowed('admin.online_payment.settle')
                                    @include('online_payments::partials.sent', ['action' => route('admin.online_payments.release', $hold->id), 'button' => __('online_payment.release'), 'id' => $hold->id, 'confirm' => __('online_payment.release_help', ['net' => Money::show($f['net'])])])
                                    @endallowed
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $holds->links() }}</div>
    @endif
</x-layouts.admin>
