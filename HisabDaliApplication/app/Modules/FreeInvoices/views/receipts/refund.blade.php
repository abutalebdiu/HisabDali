{{-- M47.02 An advance goes back to the client (/panel/free_invoices/refund?client=…). Needs what FreeReceiptController::refundForm() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; $id = (string) $client->getKey(); $v = ['currency' => $currency]; @endphp
<x-layouts.panel :title="__('free_receipts.refund.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.receipts.index') }}" class="btn-link !px-0">← {{ __('free_receipts.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_receipts.refund.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $client->name }}</p>
    @if (count($left) > 1)<nav class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ($left as $code => $minor)<a href="{{ route('panel.free_invoices.refund', ['client' => $id, 'currency' => $code]) }}" @if ($code === $currency) aria-current="true" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $code === $currency, 'border-gray-200 bg-white text-gray-700' => $code !== $currency])>{{ $code }}</a>@endforeach</nav>@endif
    <form method="POST" action="{{ route('panel.free_invoices.refund.store') }}" class="card max-w-2xl space-y-3" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="party_id" value="{{ $id }}"><input type="hidden" name="currency" value="{{ $currency }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <p class="text-sm font-medium">{{ __('free_receipts.refund.left', ['amount' => Fx::showFull($left[$currency], $currency)]) }}</p><p class="help">{{ __('free_receipts.refund.help') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.number name="minor" :label="__('free_receipts.fields.refund_minor', $v)" required />
            @include('free_invoices::receipts.to', ['label' => __('free_receipts.fields.from')])
            @if ($currency !== Fx::TAKA)<x-form.number name="paid" :label="__('free_receipts.fields.paid')" :help="$wallets === [] ? null : __('free_receipts.refund.wallet_help')" />@endif
            <x-form.date name="day" :label="__('free_receipts.fields.day')" :value="$today" :max="$today" required />
            <x-form.text name="note" :label="__('free_receipts.fields.note')" maxlength="150" />
        </div>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_receipts.refund.save') }}</button>
    </form>
</x-layouts.panel>
