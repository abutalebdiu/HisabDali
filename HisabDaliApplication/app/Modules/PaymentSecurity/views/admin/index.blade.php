{{-- M26.09 The security test before real money (admin). Needs $gateways, $run, $runs, $points, $settings. Added by hand (batch 16). --}}
@php
    use App\Modules\PaymentSecurity\Support\PaymentSecurity; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $who = fn ($r) => $r->source === 'command' ? __('payment_security.by_command') : ($r->runner?->name ?? '—');
    $options = collect($points)->mapWithKeys(fn ($p) => [$p['point'].($p['gateway'] ? ':'.$p['gateway'] : '') => PaymentSecurity::pointLabel($p['point'], $p['gateway'])])->all();
@endphp
<x-layouts.admin :title="__('payment_security.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('payment_security.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('payment_security.intro') }}</p>
    @error('point')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <h2 class="font-semibold">{{ __('payment_security.gateways') }}</h2>
            @forelse ($gateways as $g)
                <div class="mt-3 text-sm">
                    <p class="font-medium">{{ $g['gateway']->label() }}</p>
                    @if ($g['allowed'])
                        <p class="text-emerald-800">{{ __('payment_security.allowed', ['time' => $time($g['until'])]) }}</p>
                    @else
                        <p class="text-red-800">{{ __('payment_security.why.'.$g['why']) }}</p>
                    @endif
                </div>
            @empty
                <p class="mt-2 text-sm text-gray-600">{{ __('payment_security.checks.set_up.bad') }}</p>
            @endforelse
            @unless (app()->isProduction())<p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ __('payment_security.not_live') }}</p>@endunless
            @allowed('admin.payment_security.update')
            <form method="POST" action="{{ route('admin.payment_security.run') }}" class="mt-4">
                @csrf
                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('payment_security.run') }}</button>
                <p class="help mt-2">{{ __('payment_security.run_help') }}</p>
            </form>
            @endallowed
        </section>

        <section class="card lg:col-span-2">
            <h2 class="font-semibold">{{ __('payment_security.last') }}</h2>
            @if ($run === null)
                <p class="mt-2 text-sm text-gray-600">{{ __('payment_security.never') }}</p>
            @else
                <p class="mt-1 text-sm text-gray-600">{{ $time($run->created_at) }} · {{ $who($run) }} · <b @class(['text-emerald-800' => $run->passed, 'text-red-800' => ! $run->passed])>{{ __('payment_security.result.'.($run->passed ? 'passed' : 'failed'), ['count' => Display::number($run->failed), 'all' => Display::number($run->musts)]) }}</b></p>
                @include('payment_security::admin._findings', ['run' => $run])
            @endif
        </section>
    </div>

    <section class="card mt-4 overflow-x-auto p-0">
        <div class="px-5 pt-5"><h2 class="font-semibold">{{ __('payment_security.signs') }}</h2><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('payment_security.signs_help', ['days' => Display::number($settings['sign_days'])]) }}</p></div>
        <table class="table mt-3">
            <thead><tr><th>{{ __('payment_security.fields.point') }}</th><th>{{ __('payment_security.fields.done_on') }}</th><th>{{ __('payment_security.fields.note') }}</th><th>{{ __('payment_security.fields.signed_by') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($points as $p)
                    <tr>
                        <td class="min-w-56"><span class="font-medium">{{ PaymentSecurity::pointLabel($p['point'], $p['gateway']) }}</span><span class="block text-xs text-gray-500">{{ __('payment_security.checks.sign_'.$p['point'].'.what') }}</span></td>
                        <td class="whitespace-nowrap">@if ($p['sign']){{ Display::date($p['sign']->done_on) }}@if (! $p['fresh'])<span class="block text-xs text-red-800">{{ __('payment_security.too_old') }}</span>@endif @else<span class="text-xs text-gray-500">{{ __($p['must'] ? 'payment_security.unsigned' : 'payment_security.unsigned_should') }}</span>@endif</td>
                        <td class="min-w-48 break-words">{{ $p['sign']?->note }}</td>
                        <td class="whitespace-nowrap">@if ($p['sign']){{ $p['sign']->signer?->name ?? '—' }}<span class="block text-xs text-gray-500">{{ $time($p['sign']->created_at) }}</span>@endif</td>
                        <td>
                            @if ($p['sign'])
                                @allowed('admin.payment_security.update')
                                <details><summary class="cursor-pointer text-xs text-indigo-700">{{ __('payment_security.withdraw') }}</summary>
                                    <form method="POST" action="{{ route('admin.payment_security.withdraw', $p['sign']->id) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <x-form.text name="withdraw_note" :id="'withdraw_'.$p['sign']->id" :label="__('payment_security.fields.withdraw_note')" maxlength="300" required />
                                        <button type="submit" class="btn-secondary">{{ __('payment_security.withdraw') }}</button>
                                    </form>
                                </details>
                                @endallowed
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @allowed('admin.payment_security.update')
        <form method="POST" action="{{ route('admin.payment_security.sign') }}" class="card h-fit space-y-4" novalidate>
            @csrf
            <h2 class="font-semibold">{{ __('payment_security.sign_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('payment_security.sign_help') }}</p>
            <x-form.select name="what" :label="__('payment_security.fields.point')" :options="$options" required />
            <x-form.date name="done_on" :label="__('payment_security.fields.done_on')" :value="now('Asia/Dhaka')->toDateString()" required />
            <x-form.textarea name="note" :label="__('payment_security.fields.note')" :help="__('payment_security.note_help')" maxlength="500" rows="3" required />
            <x-form.text name="code" id="sign_code" :label="__('system_health.restore.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required />
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('payment_security.sign') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.payment_security.settings') }}" class="card h-fit space-y-4" novalidate>
            @csrf
            @method('PUT')
            <h2 class="font-semibold">{{ __('payment_security.settings') }}</h2>
            <x-form.number name="valid_days" :label="__('payment_security.fields.valid_days')" :value="$settings['valid_days']" :decimals="0" required />
            <x-form.number name="sign_days" :label="__('payment_security.fields.sign_days')" :value="$settings['sign_days']" :decimals="0" required />
            <x-form.text name="change_reason" :label="__('payment_security.fields.change_reason')" maxlength="200" required />
            <x-form.text name="code" id="settings_code" :label="__('system_health.restore.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required />
            <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
        </form>
        @endallowed
        <section class="card h-fit">
            <h2 class="mb-2 font-semibold">{{ __('payment_security.runs') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($runs as $r)
                    <li class="flex flex-wrap justify-between gap-2 py-2"><a href="{{ route('admin.payment_security.show', $r->id) }}" class="btn-link !px-0 !text-indigo-700">{{ $time($r->created_at) }}</a><span>{{ $who($r) }}</span><span>{{ __('payment_security.result.'.($r->passed ? 'passed' : 'failed'), ['count' => Display::number($r->failed), 'all' => Display::number($r->musts)]) }}</span></li>
                @empty
                    <li class="py-2 text-gray-600">{{ __('payment_security.never') }}</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $runs->links() }}</div>
            <p class="mt-3 text-xs text-gray-500">{{ __('payment_security.command_help') }} <code class="font-mono">php artisan hisab:payment-check</code></p>
        </section>
    </div>
</x-layouts.admin>
