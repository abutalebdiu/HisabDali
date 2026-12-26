{{-- M64.02 "Goods for a site": goods, paid now. Works without javascript. Needs $site, $choices, $lines, $accounts, $cash, $left, $today, $formKey, $mayOver. Written by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('site_credits.give.title')">
    <a href="{{ route('panel.site_credits.show', $site->id) }}" class="btn-link !px-0">← {{ $site->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_credits.give.title') }}: {{ $site->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $site->party->name }} · {{ __($left < 0 ? 'site_credits.ahead' : 'site_credits.owed') }}: {{ Money::show(abs($left)) }}@if ($site->limit_paisa !== null) · {{ __('site_credits.limit', ['sum' => Money::show($site->limit_paisa)]) }}@endif</p>
    @if ($choices === [])
        <p class="card max-w-2xl text-gray-600">{{ __('site_credits.give.no_goods') }}</p>
    @else
        <form method="POST" action="{{ route('panel.site_credits.give.store', $site->id) }}" class="max-w-2xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
            @include('site_credits::partials.lines')
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('site_credits.give.fields.done_on')" :value="$today" :max="$today" required />
                <x-form.number name="paid" :label="__('site_credits.give.fields.paid')" :decimals="2" />
                <x-form.select name="payment_account_id" :label="__('site_credits.give.fields.payment_account_id')" :options="$accounts" :value="$cash" />
                <x-form.text name="note" :label="__('site_credits.give.fields.note')" maxlength="300" />
                @if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('site_credits.give.fields.override_reason')" maxlength="200" />@endif
                @if ($errors->has('over') || old('over'))@if ($mayOver)<x-form.text name="over" :label="__('site_credits.give.fields.over')" maxlength="200" />@else<p class="error">{{ $errors->first('over') }}</p>@endif @endif
            </section>
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@allowed('commerce.hardware.delivery.manage')<button type="submit" name="deliver" value="1" class="btn-secondary">{{ __('site_credits.give.deliver') }}</button>@endallowed</div>
        </form>
    @endif
</x-layouts.panel>
