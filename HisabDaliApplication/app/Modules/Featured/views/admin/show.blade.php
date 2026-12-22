{{-- M21.03 One product in front for the admin: the payment to check, stopping, its figures. Added by hand (batch 18). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.featured.decide');
@endphp
<x-layouts.admin :title="__('featured.admin.title')">
    @include('featured::admin.nav', ['active' => 'list'])
    <a href="{{ route('admin.featured.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('featured.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $row->listing?->title() }} @include('featured::partials.stage', ['row' => $row])</h1>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror
    @if ($why !== null)<p class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ __('featured.errors.'.$why) }} {{ __('featured.admin.refuse_hint') }}</p>@endif
    @if ($row->hold_reason && $row->stage() === 'running')<p class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ __('featured.held') }}: {{ __('featured.errors.'.$row->hold_reason) }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500">{{ __('featured.admin.seller') }}</dt><dd>{{ $row->business?->name }}</dd>
                <dt class="text-gray-500">{{ __('featured.fields.listing') }}</dt><dd>{{ $row->listing?->title() }}@allowed('admin.listing.view')<a href="{{ route('admin.listing_review.show', $row->online_listing_id) }}" class="block text-indigo-700 hover:underline">{{ __('featured.admin.look') }}</a>@endallowed</dd>
                <dt class="text-gray-500">{{ __('featured.fields.place') }}</dt><dd>{{ $row->placeLabel() }}</dd>
                <dt class="text-gray-500">{{ __('featured.admin.when') }}</dt><dd>{{ Display::date($row->from_on) }} – {{ Display::date($row->to_on) }} ({{ __('featured.days', ['days' => Display::number($row->days)]) }})</dd>
                <dt class="text-gray-500">{{ __('featured.fee') }}</dt><dd class="font-semibold">{{ $row->is_free ? __('featured.free') : Money::show($row->fee_paisa) }}</dd>
                @unless ($row->is_free)
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.method') }}</dt><dd>{{ $row->methodLabel() }}</dd>
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.sender_account') }}</dt><dd class="font-mono">{{ $may && $row->sender_account ? Display::digits((string) $row->sender_account) : $row->maskedAccount() }}</dd>
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.txn_id') }}</dt><dd class="font-mono font-medium">{{ $row->txn_id }}</dd>
                    @if ($row->txn_id_claimed)<dt class="text-gray-500">{{ __('sms_payments.txn_id_claimed') }}</dt><dd class="font-mono text-gray-600">{{ $row->txn_id_claimed }}</dd>@endif
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.paid_on') }}</dt><dd>{{ Display::date($row->paid_on) }}</dd>
                @endunless
                <dt class="text-gray-500">{{ __('invoice_payments.sent_by') }}</dt><dd>{{ $row->creator?->name }}<span class="block text-xs text-gray-500">{{ Display::date($row->created_at) }}</span></dd>
                @if ($row->decided_at)
                    <dt class="text-gray-500">{{ __('sms_payments.decided') }}</dt>
                    <dd>@if ($row->received_paisa)<span class="block">{{ __('sms_payments.amount_received') }}: {{ Money::show($row->received_paisa) }}</span>@endif
                        @if ($row->note)<span class="block text-gray-700">{{ $row->note }}</span>@endif
                        <span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $row->decider?->name, 'date' => Display::date($row->decided_at)]) }}</span></dd>
                @endif
                @if ($row->stopped_at)
                    <dt class="text-gray-500">{{ __('featured.stages.stopped') }}</dt>
                    <dd>{{ $row->stop_reason }}<span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $row->stopper?->name, 'date' => Display::date($row->stopped_at)]) }}</span></dd>
                @endif
                <dt class="text-gray-500">{{ __('featured.figures.title') }}</dt><dd>{{ __('featured.panel.counted', ['views' => Display::number($sums['views']), 'presses' => Display::number($sums['presses'])]) }}</dd>
            </dl>
        </section>

        <div class="space-y-4 lg:col-span-2">
            @if ($row->isWaiting() && $may)
                <form method="POST" action="{{ route('admin.featured.approve', $row) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.approve_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('featured.admin.approve_help') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="amount_received" :label="__('sms_payments.amount_received')" :value="Money::toTaka($row->fee_paisa)" required :decimals="2" />
                        <x-form.text name="txn_id_corrected" :label="__('sms_payments.txn_id_corrected')" maxlength="30" :help="__('sms_payments.txn_corrected_help')" />
                        <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('sms_payments.approve_button') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.featured.reject', $row) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.reject_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('featured.admin.reject_help') }}</p>
                    <x-form.textarea name="reject_reason" :label="__('sms_payments.reject_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('sms_payments.reject_button') }}</button>
                </form>
            @endif
            @if ($row->canStop() && Access::allows('admin.featured.update'))
                <form method="POST" action="{{ route('admin.featured.stop', $row) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('featured.admin.stop_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('featured.admin.stop_help') }}</p>
                    <x-form.textarea name="stop_reason" :label="__('featured.admin.stop_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('featured.admin.stop_button') }}</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.admin>
