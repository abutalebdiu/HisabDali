{{-- M18.06 Statements of the payment companies (admin). Needs $statements, $gateways. Added by hand (batch 16). --}}
@php use App\Modules\GatewayRecon\Support\StatementColumns; use App\Support\Display; $d = fn ($at) => Display::digits($at->format('d-m-Y')); @endphp
<x-layouts.admin :title="__('gateway_statement.title')">
    @include('online_payments::partials.nav', ['active' => 'statements'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('gateway_statement.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('gateway_statement.intro') }}</p>
    @allowed('admin.gateway_statement.settle')
    <form method="POST" action="{{ route('admin.gateway_statements.store') }}" enctype="multipart/form-data" class="card mb-4" novalidate>
        @csrf
        <h2 class="mb-3 font-semibold">{{ __('gateway_statement.new') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-form.select name="gateway" :label="__('gateway_statement.fields.gateway')" :options="$gateways" required />
            <x-form.date name="from_on" :label="__('gateway_statement.fields.from_on')" required />
            <x-form.date name="to_on" :label="__('gateway_statement.fields.to_on')" required />
            <div><label for="file" class="label">{{ __('gateway_statement.fields.file') }}</label><input id="file" type="file" name="file" accept=".csv,.txt,.xlsx" class="input" required>@error('file')<p class="error">{{ $message }}</p>@enderror</div>
        </div>
        <details class="mt-3 text-sm" @if (old('columns')) open @endif><summary class="cursor-pointer text-indigo-700">{{ __('gateway_statement.columns_title') }}</summary>
            <p class="help mt-1">{{ __('gateway_statement.columns_help') }}</p>
            <div class="mt-2 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach (StatementColumns::ALL as $column)<x-form.number :name="'columns['.$column.']'" :label="__('gateway_statement.columns.'.$column)" :decimals="0" />@endforeach
            </div>
        </details>
        <button type="submit" class="btn-primary mt-4 !bg-indigo-600 hover:!bg-indigo-700">{{ __('gateway_statement.compare') }}</button>
    </form>
    @endallowed
    @if ($statements->isEmpty())
        <p class="card text-gray-600">{{ __('gateway_statement.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('gateway_statement.fields.gateway') }}</th><th>{{ __('gateway_statement.days') }}</th><th class="text-right">{{ __('gateway_statement.lines') }}</th><th>{{ __('online_payment.fields.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($statements as $row)
                        <tr>
                            <td><a href="{{ route('admin.gateway_statements.show', $row->id) }}" class="btn-link !px-0 !text-indigo-700">{{ $row->gatewayLabel() }}</a><span class="block text-xs text-gray-500">{{ $row->file_name }}</span></td>
                            <td class="whitespace-nowrap">{{ $d($row->from_on) }} – {{ $d($row->to_on) }}</td>
                            <td class="text-right">{{ Display::number($row->lines_count) }}</td>
                            <td>{{ __('gateway_statement.states.'.$row->state) }}@if ($row->isOpen() && $row->problems_count) <span class="text-amber-800">({{ __('gateway_statement.to_look', ['count' => Display::number($row->problems_count)]) }})</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $statements->links() }}</div>
    @endif
</x-layouts.admin>
