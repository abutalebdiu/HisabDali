{{-- M49.06 SMS, notice of decisions, how many must come. Needs $set, $consents, $law. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $f = fn (string $k) => __('meetings.fields.'.$k); @endphp
<x-layouts.panel :title="$w('settings.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.meetings.index') }}" class="btn-link !px-0">← {{ $w('back') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.meetings.settings.save') }}" class="card max-w-xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.checkbox name="sms" :label="$f('sms')" :checked="$set['sms']" :help="$w($consents ? 'help.sms' : 'call.no_consents')" />
        <x-form.checkbox name="decision_news" :label="$f('decision_news')" :checked="$set['decision_news']" :help="$w('help.decision_news')" />
        <x-form.number name="quorum_general" :decimals="0" :label="$f('quorum_general')" :value="$set['quorum_general']" :help="$w($law ? 'help.quorum_law' : 'help.quorum')" />
        <x-form.number name="quorum_committee" :decimals="0" :label="$f('quorum_committee')" :value="$set['quorum_committee']" :help="$w('help.quorum')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
