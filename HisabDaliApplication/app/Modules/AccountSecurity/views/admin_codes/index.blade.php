{{-- M01.01 /admin/code_sms: can the server send codes, how many went, the limits, the last rows (never a code, only the last four digits of a number). Added by hand (batch 19). --}}
@php
    use App\Support\Display;
    $sum = fn (string $kind, string $state, string $what) => (int) ($month->first(fn ($r) => $r->kind === $kind && $r->state === $state)->{$what} ?? 0);
@endphp

<x-layouts.admin :title="__('code_sms.title')">
    @include('sms_packs::sms_packs._nav', ['active' => 'codes'])
    <h1 class="text-xl font-bold text-gray-900">{{ __('code_sms.title') }}</h1>
    <p class="help">{{ __('code_sms.intro') }}</p>

    <p @class(['mt-4 rounded-xl border px-4 py-3 text-sm', 'border-emerald-200 bg-emerald-50 text-emerald-900' => $mode === 'sms', 'border-red-200 bg-red-50 text-red-900' => $mode === 'off', 'border-sky-200 bg-sky-50 text-sky-900' => ! in_array($mode, ['sms', 'off'], true)]) role="status">{{ __('code_sms.mode.'.$mode) }}</p>

    <dl class="mt-4 grid gap-3 sm:grid-cols-4">
        @foreach ([
            [__('code_sms.today'), Display::number($today).' / '.Display::number($limits['daily_cap'])],
            [__('code_sms.month_sent'), Display::number($sum('code', 'sent', 'n')).' ('.__('code_sms.parts', ['n' => Display::number($sum('code', 'sent', 'parts'))]).')'],
            [__('code_sms.month_failed'), Display::number($sum('code', 'failed', 'n') + $sum('notice', 'failed', 'n'))],
            [__('code_sms.month_notices'), Display::number($sum('notice', 'sent', 'n')).' ('.__('code_sms.parts', ['n' => Display::number($sum('notice', 'sent', 'parts'))]).')'],
        ] as [$label, $value])
            <div class="card"><dt class="text-sm text-gray-600">{{ $label }}</dt><dd class="mt-1 text-lg font-semibold text-gray-900">{{ $value }}</dd></div>
        @endforeach
    </dl>

    @allowed('admin.code_sms.update')
    <form method="POST" action="{{ route('admin.code_sms.update') }}" class="card mt-6">
        @csrf
        @method('PUT')
        <h2 class="font-semibold text-gray-900">{{ __('code_sms.limits') }}</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($limits as $key => $value)
                <x-form.number :name="$key" :label="__('code_sms.fields.'.$key)" :value="$value" :decimals="0" required :help="__('code_sms.help.'.$key)" />
            @endforeach
            <x-form.textarea name="change_reason" :label="__('code_sms.fields.change_reason')" maxlength="200" rows="2" required />
        </div>
        <button type="submit" class="btn-primary mt-4 h-11 px-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('code_sms.save') }}</button>
    </form>
    @endallowed

    <section class="card mt-6">
        <h2 class="font-semibold text-gray-900">{{ __('code_sms.last') }}</h2>
        @if ($rows->isEmpty())
            <p class="help mt-2">{{ __('code_sms.none') }}</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('code_sms.when') }}</th><th>{{ __('code_sms.what') }}</th><th>{{ __('code_sms.number') }}</th><th>{{ __('code_sms.state') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="whitespace-nowrap">{{ Display::date($row->created_at->timezone('Asia/Dhaka')) }}, {{ Display::digits($row->created_at->timezone('Asia/Dhaka')->format('H:i')) }}</td>
                                <td>{{ __('code_sms.purposes.'.$row->purpose) }}</td>
                                <td>•••• {{ Display::digits((string) $row->mobile_last4) }}</td>
                                <td>{{ __('code_sms.states.'.$row->state) }}@if ($row->reason) <span class="block text-xs text-gray-500">{{ \App\Modules\Sms\Support\SmsGateways::why($row->reason) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
