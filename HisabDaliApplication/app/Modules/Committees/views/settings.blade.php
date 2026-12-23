{{-- M48.01 The notice before the planned end of a committee. Needs $set. Added by hand (batch 29). --}}
@php use App\Modules\CommunityPeople\Support\CommunitySettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('committees.settings')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.committees.index') }}" class="btn-link !px-0">← {{ __('committees.back') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('committees.settings') }}</h1>
    <form method="POST" action="{{ route('panel.committees.settings.save') }}" class="card max-w-xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.checkbox name="end_notice" :label="__('committees.fields.end_notice')" :checked="$set['end_notice']" />
        <x-form.number name="end_days" :decimals="0" :label="__('committees.fields.end_days')" :value="$set['end_days']" required :help="__('committees.help.end_days', ['n' => Display::number(CommunitySettings::get('end_days_max'))])" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
