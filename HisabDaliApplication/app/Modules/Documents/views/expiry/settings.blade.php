{{--
    M34.02 The owner's expiry reminder choices: on or off, how many days
    before, e-mail and SMS. SMS is off until the owner ticks it and is taken
    from the SMS the business bought. Added by hand (batch 11).
--}}
@php use App\Support\Display; @endphp

<x-layouts.panel :title="__('documents.expiry.settings.title')">
    <a href="{{ route('panel.documents.expiry') }}" class="btn-link !px-0">← {{ __('documents.expiry.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('documents.expiry.settings.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('documents.expiry.settings.intro') }}</p>

    <form method="POST" action="{{ route('panel.documents.expiry_settings_update') }}" class="space-y-4 max-w-2xl">
        @csrf @method('PUT')
        <section class="card space-y-3">
            <x-form.checkbox name="enabled" :label="__('documents.expiry.settings.fields.enabled')" :checked="$choices['enabled']" :help="__('documents.expiry.settings.help.enabled')" />
            <x-form.checkbox name="ended" :label="__('documents.expiry.settings.fields.ended')" :checked="$choices['ended']" />
            <x-form.text name="days" :label="__('documents.expiry.settings.fields.days')" :value="$choices['days'] ? Display::digits(implode(', ', $choices['days'])) : ''" maxlength="60" inputmode="text"
                :help="__('documents.expiry.settings.help.days', ['general' => Display::digits($general)])" />
        </section>

        <section class="card space-y-3">
            <x-form.checkbox name="email" :label="__('documents.expiry.settings.fields.email')" :checked="$choices['email']" :help="__('documents.expiry.settings.help.email')" />
            <x-form.checkbox name="sms" :label="__('documents.expiry.settings.fields.sms')" :checked="$choices['sms']" :help="__('documents.expiry.settings.help.sms', ['balance' => Display::number((string) $smsBalance)])" />
        </section>

        <div class="flex gap-2">
            <button class="btn-primary">{{ __('documents.save') }}</button>
            <a href="{{ route('panel.documents.expiry') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @if ($types->isNotEmpty() && ! $choices['days'])
        <section class="card max-w-2xl mt-4 text-sm">
            <h2 class="font-semibold mb-2">{{ __('documents.expiry.settings.type_days') }}</h2>
            <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5">
                @foreach ($types as $type)
                    <dt class="text-gray-600">{{ $type->label() }}</dt>
                    <dd>{{ Display::digits((string) $type->remind_days) }}</dd>
                @endforeach
            </dl>
        </section>
    @endif
</x-layouts.panel>
