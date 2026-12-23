{{-- M47.03 Money is taken out of a wallet (/panel/free_wallets/{wallet}/withdraw). Needs what FreeWithdrawalController::create() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; $first = ! session()->hasOldInput(); @endphp
<x-layouts.panel :title="__('free_money.withdraw.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_wallets.show', $wallet) }}" class="btn-link !px-0">← {{ $wallet->label() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_money.withdraw.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $wallet->label() }} · {{ __('free_money.withdraw.free', ['amount' => Fx::show($free, $wallet->currency)]) }}@if ($foreign && $balance['minor'] > 0) · {{ __('free_money.show.average') }}: {{ Fx::showRate(Fx::rate($balance['paisa'], $balance['minor']), $wallet->currency) }}@endif</p>
    <form method="POST" action="{{ route('panel.free_wallets.withdraw.store', $wallet) }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.number name="amount" :label="__('free_money.withdraw.amount').' ('.$wallet->currency.')'" class="text-lg" required />
            <x-form.number name="fee" :label="__('free_money.fields.fee').' ('.$wallet->currency.')'" :help="__('free_money.withdraw.fee_help')" />
            <x-form.select name="to" :label="__('free_money.fields.to')" :options="$to" :value="$chosen ? 'account:'.$chosen : null" required />
            <x-form.date name="left_on" :label="__('free_money.fields.left_on')" :value="$today" :max="$today" required />
        </section>
        <section class="card"><label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="arrived" value="1" class="size-5" @checked($first || old('arrived'))>{{ __('free_money.withdraw.arrived') }}</label><p class="help mb-3">{{ __('free_money.withdraw.arrived_help') }} {{ __('free_money.withdraw.only_account') }}</p>
            @include('free_money::partials.arrival', ['money' => true])</section>
        <section class="card grid gap-3 sm:grid-cols-2"><x-form.text name="reference" :label="__('free_money.fields.reference')" maxlength="80" /><x-form.text name="note" :label="__('free_money.fields.note')" maxlength="150" /></section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_money.withdraw.save') }}</button>
    </form>
</x-layouts.panel>
