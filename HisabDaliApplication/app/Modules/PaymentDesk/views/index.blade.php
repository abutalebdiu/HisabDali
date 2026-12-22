{{-- M24.08 Money of payments at a glance (admin). Needs $from, $to, $sandbox, $todo, $compared, $flow, $now, $days. Added by hand (batch 16). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $way = fn (string $key) => __('site.checkout.payments.'.$key.'.title');
    $d = fn (string $day) => Display::digits(Carbon::parse($day)->format('d-m-Y'));
    $query = ['from' => $from, 'to' => $to] + ($sandbox ? ['money' => 'test'] : []);
@endphp
<x-layouts.admin :title="__('payment_desk.title')">
    @include('online_payments::partials.nav', ['active' => 'desk'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('payment_desk.title') }}</h1>

    <section class="card mb-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('payment_desk.todo_title') }}</h2>
        @forelse ($todo as $row)
            <a href="{{ $row['url'] }}" class="flex flex-wrap justify-between gap-2 border-t border-gray-100 py-2 first:border-0 hover:bg-gray-50"><span @class(['font-medium text-red-700' => $row['late']])>{{ __('payment_desk.todo.'.$row['key'], ['count' => Display::number($row['n'])]) }}</span>@if ($row['paisa'] !== null)<span>{{ Money::show($row['paisa']) }}</span>@endif</a>
        @empty
            <p class="text-emerald-800">{{ __('payment_desk.nothing') }}</p>
        @endforelse
        @foreach ($compared as $key => $row)
            @if ($row['days'] > 1)<p class="border-t border-gray-100 py-2 text-amber-900">{{ $row['to'] === null ? __('payment_desk.never_compared', ['way' => $way($key)]) : __('payment_desk.compared', ['way' => $way($key), 'day' => Display::digits($row['to']->format('d-m-Y'))]) }} <a href="{{ route('admin.gateway_statements.index') }}" class="underline">{{ __('online_payment.nav.statements') }}</a></p>@endif
        @endforeach
    </section>

    <section class="mb-4">
        <h2 class="mb-1 font-semibold">{{ __('payment_desk.now_title') }}</h2>
        <p class="mb-2 text-sm text-gray-600">{{ __('payment_desk.now_help') }}</p>
        @if ($now->isEmpty())<p class="card text-sm text-gray-600">{{ __('payment_desk.no_money') }}</p>
        @else
            <div class="card overflow-x-auto p-0"><table class="table">
                <thead><tr><th>{{ __('gateway_statement.fields.gateway') }}</th>@foreach (['held', 'due', 'back', 'total'] as $key)<th class="text-right">{{ __('payment_desk.columns.now_'.$key) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($now as $row)<tr><td>{{ $way($row->gateway) }}</td>@foreach (['held', 'due', 'back', 'total'] as $key)<td @class(['whitespace-nowrap text-right', 'font-semibold' => $key === 'total'])>{{ Money::show($row->{$key}) }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
        @endif
    </section>

    <form method="GET" action="{{ route('admin.payment_desk.index') }}" class="mb-3 flex flex-wrap items-end gap-3 text-sm">
        <x-form.date name="from" :label="__('gateway_statement.fields.from_on')" :value="$from" />
        <x-form.date name="to" :label="__('gateway_statement.fields.to_on')" :value="$to" />
        <x-form.select name="money" :label="__('payment_desk.money')" :value="$sandbox ? 'test' : 'real'" :options="__('payment_desk.moneys')" />
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        <a href="{{ route('admin.payment_desk.csv', $query) }}" class="btn-secondary">CSV</a>
    </form>
    @if ($flow->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('payment_desk.no_flow') }}</p>
    @else
        <div class="card mb-4 overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('gateway_statement.fields.gateway') }}</th>@foreach (['n', 'orders', 'own', 'back', 'sent', 'kept'] as $key)<th class="text-right">{{ __('payment_desk.columns.'.$key) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($flow as $row)<tr><td>{{ $way($row->gateway) }}</td><td class="text-right">{{ Display::number($row->n) }}</td>@foreach (['orders', 'own', 'back', 'sent', 'kept'] as $key)<td class="whitespace-nowrap text-right">{{ Money::show($row->{$key}) }}</td>@endforeach</tr>@endforeach
                @if ($flow->count() > 1)<tr class="font-semibold"><td>{{ __('payment_desk.sum') }}</td><td class="text-right">{{ Display::number($flow->sum('n')) }}</td>@foreach (['orders', 'own', 'back', 'sent', 'kept'] as $key)<td class="whitespace-nowrap text-right">{{ Money::show((int) $flow->sum($key)) }}</td>@endforeach</tr>@endif
            </tbody>
        </table></div>
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr>@foreach (['day', 'n', 'paid', 'back', 'sent', 'kept'] as $key)<th @class(['text-right' => $key !== 'day'])>{{ __('payment_desk.columns.'.$key) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($days as $row)<tr><td class="whitespace-nowrap">{{ $d($row->day) }}</td><td class="text-right">{{ Display::number($row->n) }}</td>@foreach (['paid', 'back', 'sent', 'kept'] as $key)<td class="whitespace-nowrap text-right">{{ Money::show($row->{$key}) }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
    @endif
</x-layouts.admin>
