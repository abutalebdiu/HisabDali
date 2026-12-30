{{-- M18.06 One statement against ours (admin). Needs $statement, $sums, $missing, $lines, $show. Added by hand (batch 16). --}}
@php
    use App\Modules\GatewayRecon\Models\GatewayStatementLine; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $d = fn ($at) => $at ? Display::digits($at->format('d-m-Y')) : '—';
@endphp
<x-layouts.admin :title="$statement->gatewayLabel()">
    @include('online_payments::partials.nav', ['active' => 'statements'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $statement->gatewayLabel() }}: {{ $d($statement->from_on) }} – {{ $d($statement->to_on) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $statement->file_name }} · {{ __('gateway_statement.states.'.$statement->state) }}@if ($statement->closer) · {{ $statement->closer->name }}@endif @if ($statement->note) · {{ $statement->note }}@endif</p>
    <dl class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['payments', 'refunds', 'payouts', 'other', 'fee', 'fee_expected', 'problems', 'missing'] as $key)
            @if (isset($sums[$key]))
                <div class="card"><dt class="text-sm text-gray-600">{{ __('gateway_statement.sums.'.$key) }}</dt><dd @class(['text-lg font-semibold', 'text-amber-800' => in_array($key, ['problems', 'missing', 'other'], true) && $sums[$key]['n'] > 0])>{{ Money::signed($sums[$key]['paisa']) }}</dd><dd class="text-xs text-gray-500">{{ __('gateway_statement.count', ['count' => Display::number($sums[$key]['n'])]) }}</dd></div>
            @endif
        @endforeach
    </dl>

    @if ($missing->isNotEmpty())
        <section class="card mb-4 text-sm">
            <h2 class="font-semibold">{{ __('gateway_statement.missing_title') }}</h2>
            <p class="help">{{ __('gateway_statement.missing_help') }}</p>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($missing->take(100) as $row)<li class="flex flex-wrap justify-between gap-2 py-1"><span>{{ __('gateway_statement.kinds.'.$row['kind']) }} <a href="{{ $row['url'] }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $row['number'] }}</a> <span class="font-mono text-gray-500">{{ $row['txn'] }}</span> {{ Display::digits(\Illuminate\Support\Carbon::parse($row['day'])->format('d-m-Y')) }}</span><span>{{ Money::signed($row['paisa']) }}</span></li>@endforeach
            </ul>
        </section>
    @endif
    @if ($statement->left_out)
        <section class="card mb-4 text-sm"><h2 class="font-semibold">{{ __('gateway_statement.left_title', ['count' => Display::number(count($statement->left_out))]) }}</h2>
            <ul class="mt-1 text-gray-600">@foreach (array_slice($statement->left_out, 0, 30) as $row)<li>{{ __('gateway_statement.row', ['row' => Display::number($row['row'])]) }}: {{ $row['text'] }}</li>@endforeach</ul></section>
    @endif

    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        @foreach (['problems', 'all'] as $key)<a href="{{ route('admin.gateway_statements.show', ['statement' => $statement->id, 'show' => $key]) }}" @class(['rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $show === $key, 'bg-white text-gray-700 ring-gray-200' => $show !== $key])>{{ __('gateway_statement.show.'.$key) }}</a>@endforeach
        @allowed('admin.gateway_statement.settle')
        @if ($statement->isOpen())<form method="POST" action="{{ route('admin.gateway_statements.look', $statement->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('gateway_statement.look') }}</button></form>@endif
        @endallowed
    </div>
    @if ($lines->isEmpty())
        <p class="card mb-4 text-emerald-800">{{ __('gateway_statement.all_ok') }}</p>
    @else
        <div class="card mb-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('gateway_statement.columns.date') }}</th><th>{{ __('gateway_statement.columns.txn') }}</th><th class="text-right">{{ __('gateway_statement.theirs') }}</th><th class="text-right">{{ __('gateway_statement.ours') }}</th><th>{{ __('gateway_statement.result') }}</th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php $payment = $line->payment ?? $line->refund?->payment; @endphp
                        <tr>
                            <td class="whitespace-nowrap">{{ $d($line->happened_on) }}</td>
                            <td><span class="font-mono">{{ $line->txn }}</span><span class="block text-xs text-gray-500">{{ $line->details }}</span></td>
                            <td class="whitespace-nowrap text-right">{{ Money::signed($line->amount_paisa) }}</td>
                            <td class="whitespace-nowrap text-right">{{ $line->ours_paisa === null ? '—' : Money::signed($line->ours_paisa) }}</td>
                            <td><span @class(['text-emerald-800' => $line->result === 'ok', 'text-amber-900' => $line->result !== 'ok'])>{{ __('gateway_statement.results.'.$line->result) }}</span>
                                @if ($payment) <a href="{{ route('admin.online_payments.show', $payment->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $payment->number }}</a>@endif
                                @if ($line->payout) <a href="{{ route('admin.seller_payouts.show', $line->payout->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $line->payout->number }}</a>@endif
                                @if ($line->dealPayout?->deal) <a href="{{ route('admin.safe_deals.show', $line->dealPayout->deal->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $line->dealPayout->deal->number }}</a>@endif
                                @if ($line->note)<span class="block text-xs text-gray-600">{{ $line->note }}</span>@endif
                                @if ($line->result !== 'ok' && $statement->isOpen())
                                    @allowed('admin.gateway_statement.settle')
                                    <details><summary class="cursor-pointer text-indigo-700">{{ __('gateway_statement.write_note') }}</summary><form method="POST" action="{{ route('admin.gateway_statements.note', [$statement->id, $line->id]) }}" class="mt-1 w-64 max-w-full space-y-2" novalidate>@csrf<x-form.text name="note" :id="'note_'.$loop->index" :label="__('gateway_statement.fields.note')" :value="$line->note" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
                                    @endallowed
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $lines->links() }}</div>
    @endif
    @allowed('admin.gateway_statement.settle')
    @if ($statement->isOpen())
        <section class="card text-sm">
            <p class="text-gray-600">{{ __('gateway_statement.close_help') }}</p>
            <form method="POST" action="{{ route('admin.gateway_statements.close', $statement->id) }}" class="mt-2 max-w-xl space-y-3" novalidate>@csrf<x-form.textarea name="note" :label="__('gateway_statement.fields.close_note')" maxlength="500" rows="2" /><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('gateway_statement.close') }}</button></form>
            <details class="mt-4"><summary class="cursor-pointer text-red-700">{{ __('gateway_statement.remove') }}</summary><form method="POST" action="{{ route('admin.gateway_statements.destroy', $statement->id) }}" class="mt-2 w-72 max-w-full space-y-2" novalidate>@csrf @method('DELETE')<x-form.text name="note" id="remove_note" :label="__('seller_payout.fields.note')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('gateway_statement.remove') }}</button></form></details>
        </section>
    @endif
    @endallowed
</x-layouts.admin>
