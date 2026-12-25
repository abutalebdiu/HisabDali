{{-- M55.03 The words of an SMS and what it takes, before it goes. Needs what TakeController::look gives. Added by hand (batch 34). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rent_bills.sms.title.'.$kind)">
    <p class="mb-2 text-sm"><a href="{{ $back }}" class="btn-link !px-0">← {{ $tenancy->unit->fullLabel() }}, {{ $tenancy->party?->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_bills.sms.title.'.$kind) }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <section class="card max-w-2xl space-y-3 text-sm">
        @if ($block !== null)<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('rent_bills.errors.sms_'.$block, $block === 'hours' ? $hours : []) }} @if ($block === 'off' && $may['bill_manage'])<a href="{{ route('panel.rent_bills.settings') }}" class="underline">{{ __('rent_bills.nav.settings') }}</a>@elseif ($block === 'not_agreed')<a href="{{ route('panel.rent_dues.show', $tenancy) }}" class="underline">{{ __('rent_bills.show.account') }}</a>@endif</p>@endif
        @if ($body !== null)
            <p class="text-gray-600">{{ __('rent_bills.sms.look') }}:</p><p class="rounded-lg bg-gray-50 px-3 py-2">{{ $body }}</p>
            <p class="font-medium">{{ __('rent_bills.sms.cost', ['segments' => Display::number($cost['segments']), 'balance' => Display::number($cost['balance'])]) }}</p>
            @if (! $cost['enough'])<p class="text-amber-800">{{ __('rent_bills.sms.not_enough') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('rent_bills.sms.buy') }}</a>@endif</p>
            @elseif ($block === null)<form method="POST" action="{{ $send }}">@csrf<button type="submit" class="btn-primary">{{ __('rent_bills.sms.send') }}</button></form>@endif
        @endif
    </section>
</x-layouts.panel>
