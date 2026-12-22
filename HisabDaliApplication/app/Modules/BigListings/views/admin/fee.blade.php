{{-- M15.14 One listing fee: what the seller sent, approve or reject. Added by hand (batch 17), like commission::payments.show. --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;

    $may = Access::allows('admin.big_listing.collect');
@endphp
<x-layouts.admin :title="$fee->txn_id">
    @include('big_listings::partials.admin_nav', ['active' => 'fees'])
    <a href="{{ route('admin.big_listing_fees.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('big_listings.admin.fees_title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $fee->business?->name }} @include('billing::invoice_payments._status', ['status' => $fee->state])</h1>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <dl class="grid gap-x-4 gap-y-2 grid-cols-[7rem_1fr] text-sm">
                <dt class="text-gray-500">{{ __('big_listings.admin.thing') }}</dt>
                <dd>{{ $fee->big?->listing?->title() }}@allowed('admin.listing.view')<a href="{{ route('admin.listing_review.show', $fee->big->online_listing_id) }}" class="block text-indigo-700 hover:underline">{{ __('big_listings.admin.look') }}</a>@endallowed</dd>
                <dt class="text-gray-500">{{ __('big_listings.admin.fee') }}</dt><dd class="font-semibold">{{ Money::show($fee->fee_paisa) }} <span class="font-normal text-gray-600">({{ __('big_listings.fee.days', ['days' => Display::number($fee->days)]) }})</span></dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.method') }}</dt><dd>{{ $fee->methodLabel() }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.sender_account') }}</dt><dd class="font-mono">{{ $may && $fee->sender_account ? Display::digits((string) $fee->sender_account) : $fee->maskedAccount() }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.fields.txn_id') }}</dt><dd class="font-mono font-medium">{{ $fee->txn_id }}</dd>
                @if ($fee->txn_id_claimed)<dt class="text-gray-500">{{ __('sms_payments.txn_id_claimed') }}</dt><dd class="font-mono text-gray-600">{{ $fee->txn_id_claimed }}</dd>@endif
                <dt class="text-gray-500">{{ __('invoice_payments.fields.paid_on') }}</dt><dd>{{ Display::date($fee->paid_on) }}</dd>
                <dt class="text-gray-500">{{ __('invoice_payments.sent_by') }}</dt><dd>{{ $fee->creator?->name }}<span class="block text-xs text-gray-500">{{ Display::date($fee->created_at) }}</span></dd>
                @unless ($fee->isPending())
                    <dt class="text-gray-500">{{ __('sms_payments.decided') }}</dt>
                    <dd>
                        @if ($fee->received_paisa)<span class="block">{{ __('sms_payments.amount_received') }}: {{ Money::show($fee->received_paisa) }}</span>@endif
                        @if ($fee->note)<span class="block text-gray-700">{{ $fee->note }}</span>@endif
                        <span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $fee->decider?->name, 'date' => Display::date($fee->decided_at)]) }}</span>
                    </dd>
                @endunless
            </dl>
        </section>

        @if ($fee->isPending() && $may)
            <div class="space-y-4 lg:col-span-2">
                <form method="POST" action="{{ route('admin.big_listing_fees.approve', $fee) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.approve_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('big_listings.admin.approve_help') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="amount_received" :label="__('sms_payments.amount_received')" :value="Money::toTaka($fee->fee_paisa)" required :decimals="2" />
                        <x-form.text name="txn_id_corrected" :label="__('sms_payments.txn_id_corrected')" maxlength="30" :help="__('sms_payments.txn_corrected_help')" />
                        <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('sms_payments.approve_button') }}</button>
                </form>

                <form method="POST" action="{{ route('admin.big_listing_fees.reject', $fee) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.reject_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('big_listings.admin.reject_help') }}</p>
                    <x-form.textarea name="reject_reason" :label="__('sms_payments.reject_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('sms_payments.reject_button') }}</button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.admin>
