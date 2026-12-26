{{-- M63.03 A ticket made by mistake is called off. Needs $ticket, $money, $accounts, $cash. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('repairs.cancel.title')">
    <a href="{{ route('panel.repairs.show', $ticket) }}" class="btn-link !px-0">← {{ __('repairs.one', ['n' => $ticket->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('repairs.cancel.title') }}: {{ $ticket->number() }} · {{ $ticket->name() }}</h1>
    <form method="POST" action="{{ route('panel.repairs.cancel.save', $ticket) }}" class="card max-w-2xl space-y-3" novalidate>@csrf
        <p class="text-sm">{{ __('repairs.cancel.help') }}</p>
        <x-form.text name="reason" :label="__('repairs.fields.reason')" maxlength="200" required />
        @if ($money['paid'] > 0)<p>{{ __('repairs.cancel.paid', ['sum' => Money::show($money['paid'])]) }}</p>
            <fieldset><legend class="label">{{ __('repairs.fields.rest') }}</legend>@foreach (['back', 'later', 'keep'] as $one)<label class="flex items-center gap-2 py-1"><input type="radio" name="rest" value="{{ $one }}" @checked(old('rest', 'back') === $one)> {{ __('repairs.give.rests.'.$one) }}</label>@endforeach</fieldset>
            <x-form.select name="account_id" :label="__('repairs.fields.account_id')" :options="$accounts" :value="$cash" />@endif
        <button type="submit" class="btn-danger">{{ __('repairs.cancel.save') }}</button>
    </form>
</x-layouts.panel>
