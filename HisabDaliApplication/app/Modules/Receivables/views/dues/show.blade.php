{{--
    M13.04 One party's open items (FR-M13.04-07): per group the items still
    open as of the date, with date, document, original amount, amount
    still open and age; a link to the party page (M10.02); "তাগাদা পাঠান"
    builds MSG-M13.04-08 in the browser and hands it to the share sheet or
    copies it (FR-M13.04-08: nothing is sent by the server and no number is
    filled in).

    Expects $party, $rows, $asOf, $locked, $reminder.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $voucherLink = function (array $item) {
        $routes = ['expense' => 'panel.expenses.show', 'income' => 'panel.incomes.show'];
        $name = $routes[$item['voucher_type']] ?? 'panel.vouchers.show';

        return $item['voucher_id'] && Route::has($name) ? route($name, $item['voucher_id']) : null;
    };
@endphp

<x-layouts.panel :title="__('dues.title').': '.$party->name">
    <a href="{{ route('panel.dues.index', ['as_of' => $asOf]) }}" class="btn-link !px-0 text-sm">← {{ __('dues.title') }}</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ $party->name }}</h1>
            <p class="text-sm text-gray-600">{{ __('dues.as_of') }} {{ Display::date(\Illuminate\Support\Carbon::parse($asOf)) }}</p>
        </div>
        @if (Route::has('panel.parties.show'))
            @allowed('core.party.party.view')
            <a href="{{ route('panel.parties.show', $party) }}" class="btn-secondary">{{ __('dues.party_page') }}</a>
            @endallowed
        @endif
    </div>

    @if ($locked)
        <p class="card !p-3 mb-4 text-sm bg-gray-50">{{ __('dues.locked_date') }}</p>
    @endif

    @if ($rows === [])
        <p class="card text-center py-10 text-gray-600">{{ __('dues.party_clear') }}</p>
    @endif

    @foreach ($rows as $row)
        <section class="card mb-4" aria-labelledby="g-{{ $loop->index }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                <h2 id="g-{{ $loop->index }}" class="font-semibold">{{ __('dues.groups.'.$row['group']) }}@if ($row['account_label']) · {{ $row['account_label'] }}@endif</h2>
                <span>{{ __('dues.sides.'.$row['side']) }} @include('receivables::dues._amount')</span>
            </div>
            @if ($row['hidden'])<p class="text-sm text-gray-600">{{ __('ledger.ticket_hidden.dues') }}</p>@endif
            <ul class="divide-y divide-gray-100">
                @foreach ($row['items'] as $item)
                    @php $url = $voucherLink($item); @endphp
                    <li class="py-2 flex justify-between gap-3 text-sm">
                        <span>
                            {{ Display::date($item['date'] ? \Illuminate\Support\Carbon::parse($item['date']) : null) }}
                            @if ($item['number'])
                                · @if ($url)<a href="{{ $url }}" class="font-mono text-emerald-700 hover:underline">{{ $item['number'] }}</a>@else<span class="font-mono">{{ $item['number'] }}</span>@endif
                            @elseif ($item['description'])
                                · {{ $item['description'] }}
                            @endif
                            <span class="block text-xs text-gray-500">
                                {{ __('dues.age_days', ['days' => Display::digits((string) $item['age'])]) }} · {{ __('dues.buckets.'.$item['bucket']) }}
                                @if ($item['amount'] !== $item['original']) · {{ __('dues.of_original', ['amount' => Money::show($item['original'])]) }}@endif
                                @if ($item['opening']) · {{ __('dues.opening_age') }}@endif
                            </span>
                        </span>
                        <span @class(['whitespace-nowrap', 'text-gray-500' => ($item['signed'] > 0) !== ($row['net'] > 0)])>{{ Money::show($item['amount']) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-2">@include('receivables::dues._actions')</div>
        </section>
    @endforeach

    @if ($reminder)
        <section class="card" aria-labelledby="reminder-title">
            <h2 id="reminder-title" class="font-semibold mb-1">{{ __('dues.reminder') }}</h2>
            <p class="text-sm text-gray-600 mb-2">{{ __('dues.reminder_help') }}</p>
            <textarea id="reminder-text" class="input" rows="3" readonly>{{ $reminder }}</textarea>
            <div class="flex gap-2 mt-2">
                <button type="button" class="btn-primary" id="reminder-share">{{ __('dues.reminder_share') }}</button>
                <span id="reminder-done" class="text-sm text-emerald-700 self-center" aria-live="polite"></span>
            </div>
            <script>
                (function () {
                    const text = document.getElementById('reminder-text').value;
                    const done = document.getElementById('reminder-done');
                    document.getElementById('reminder-share').addEventListener('click', async () => {
                        try {
                            if (navigator.share) { await navigator.share({ text }); return; }
                            await navigator.clipboard.writeText(text);
                            done.textContent = @js(__('dues.copied'));
                        } catch (e) {
                            document.getElementById('reminder-text').select();
                        }
                    });
                })();
            </script>
        </section>
    @endif
</x-layouts.panel>
