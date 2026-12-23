{{--
    M42.06 One rule: on or off, when, SMS or not, and the words with an
    example and the SMS parts it needs. Needs $rule, $business, $locale (of
    the papers of the business), $range (least, most, start), $services (for
    "after a service"). Added by hand (batch 26).
--}}
@php
    use App\Modules\SalonReminders\Models\SalonReminderRule; use App\Modules\SalonReminders\Support\ReminderRules; use App\Modules\SalonReminders\Support\ReminderWords; use App\Support\Display;
    $after = $rule->kind === SalonReminderRule::AFTER_SERVICE;
    $title = $rule->exists || ! $after ? ReminderRules::label($rule) : __('salon_reminders.rules.new');
    $names = ['' => __('salon_reminders.any_service')] + $services->mapWithKeys(fn ($s) => [$s->getKey() => $s->label()])->all() + ($rule->service ? [$rule->service_id => $rule->service->label()] : []);
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.salon_reminders.rules') }}" class="btn-link !px-0 text-sm">← {{ __('salon_reminders.rules.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('salon_reminders.rule_help.'.$rule->kind) }}</p>
    <form method="POST" action="{{ $rule->exists || ! $after ? route('panel.salon_reminders.rules.update', $rule->ref()) : route('panel.salon_reminders.rules.store') }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @if ($rule->exists || ! $after) @method('PUT') @endif
        @if ($after)<x-form.select name="service_id" :label="__('salon_reminders.rules.which')" :options="$names" :value="$rule->service_id" />@endif
        @if ($rule->kind !== SalonReminderRule::DAY_BEFORE)<x-form.number name="n" :label="__('salon_reminders.n.'.$rule->kind)" :value="$rule->n" :decimals="0" :help="Display::number($range[0]).' – '.Display::number($range[1])" required />@endif
        <div>
            <x-form.checkbox name="is_on" :label="__('salon_reminders.rules.is_on')" :checked="$rule->exists ? $rule->is_on : $after" />
            <x-form.checkbox name="by_sms" :label="__('salon_reminders.rules.by_sms')" :checked="$rule->by_sms" />
        </div>
        <fieldset class="space-y-4 border-t border-gray-100 pt-4">
            <legend class="sr-only">{{ __('salon_reminders.rules.words_title') }}</legend>
            <h2 class="font-semibold">{{ __('salon_reminders.rules.words_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('salon_reminders.rules.words_help') }}</p>
            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">@foreach (ReminderWords::fields($rule->kind) as $field)<li><code class="rounded bg-gray-100 px-1">{{ '{'.$field.'}' }}</code> {{ __('salon_reminders.words.'.$field) }}</li>@endforeach</ul>
            @foreach (['bn', 'en'] as $one)
                @php $template = ReminderWords::template($rule->kind, $rule, $one); $parts = ReminderWords::mostParts($business, $template, $one); @endphp
                <div>
                    <x-form.textarea :name="'text_'.$one" :label="__('salon_reminders.fields.text_'.$one)" :value="$template" maxlength="400" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('salon_reminders.rules.sample') }} <span class="text-gray-700">{{ ReminderWords::sample($business, $template, $one) }}</span></p>
                    <p class="text-xs text-gray-500">{{ trans_choice('salon_reminders.rules.parts', $parts, ['n' => Display::number($parts)]) }}</p>
                </div>
            @endforeach
            <p class="text-xs text-gray-600">{{ __('salon_reminders.rules.words_locale', ['locale' => __('salon_reminders.rules.locale.'.$locale)]) }} {{ __('salon_reminders.rules.private') }}</p>
        </fieldset>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    @if ($rule->exists && $after)<form method="POST" action="{{ route('panel.salon_reminders.rules.destroy', $rule->ref()) }}" class="mt-3" onsubmit="return confirm(this.dataset.sure)" data-sure="{{ __('salon_reminders.rules.delete_sure') }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('salon_reminders.rules.delete') }}</button></form>@endif
</x-layouts.panel>
