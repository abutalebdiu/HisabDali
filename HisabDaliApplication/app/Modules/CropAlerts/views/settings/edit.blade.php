{{--
    M28.02 Which alerts come, when, and the SMS with what they can cost
    (/panel/weather/alerts/settings). Needs $set, $cost (AlertSms::cost),
    $people, $choices, $search, $empty. Added by hand (batch 25).
--}}
@php use App\Modules\CropAlerts\Support\AlertSettings; use App\Support\Access\Access; use App\Support\Display; $numbers = fn (int $n) => collect(range(1, $n))->mapWithKeys(fn ($i) => [$i => Display::number($i)])->all(); @endphp
<x-layouts.panel :title="__('crop_alerts.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('crop_alerts.settings.title') }}</h1>
    @include('crop_alerts::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.crop_alerts.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card" aria-labelledby="app-title">
            <h2 id="app-title" class="font-semibold">{{ __('crop_alerts.settings.app_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('crop_alerts.settings.app_help') }}</p>
            <x-form.checkbox name="notice" :label="__('crop_alerts.settings.fields.notice')" :checked="(bool) $set['notice']" />
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.select name="hour" :label="__('crop_alerts.settings.fields.hour')" :options="array_intersect_key(__('crop_alerts.settings.hours'), array_flip((array) AlertSettings::get('hours')))" :value="$set['hour']" required />
                <x-form.select name="ahead" :label="__('crop_alerts.settings.fields.ahead')" :options="$numbers((int) AlertSettings::get('ahead_max'))" :value="$set['ahead']" :help="__('crop_alerts.settings.ahead_help')" required />
                <x-form.number name="late_days" :label="__('crop_alerts.settings.fields.late_days')" :value="$set['late_days']" :decimals="0" required />
                <x-form.checkboxes name="kinds" :label="__('crop_alerts.settings.fields.kinds')" :options="__('crop_alerts.kinds')" :value="$set['kinds']" />
            </div>
            <x-form.checkbox name="sudden" :label="__('crop_alerts.settings.fields.sudden')" :checked="(bool) $set['sudden']" />
        </section>
        <section class="card" aria-labelledby="sms-title">
            <h2 id="sms-title" class="font-semibold">{{ __('crop_alerts.settings.sms_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('crop_alerts.settings.sms_help') }}</p>
            @if ($empty)<p class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ __('crop_alerts.empty_sms') }}</p>@endif
            <p class="mt-3 text-xs text-gray-500">{{ __('crop_alerts.settings.example') }}</p>
            <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ $cost['text'] }}</p>
            <p class="mt-2 text-sm font-medium">{{ __('crop_alerts.settings.'.($cost['people'] > 0 ? 'cost' : 'cost_nobody'), ['people' => Display::number($cost['people']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
            <p class="text-sm text-gray-600">{{ __('crop_alerts.settings.balance', ['count' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('crop_alerts.settings.buy') }}</a>@endif</p>
            <x-form.checkbox name="sms" :label="__('crop_alerts.settings.fields.sms')" :checked="(bool) $set['sms']" />
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.checkboxes name="sms_kinds" :label="__('crop_alerts.settings.fields.sms_kinds')" :options="__('crop_alerts.kinds')" :value="$set['sms_kinds']" />
                <x-form.select name="sms_day" :label="__('crop_alerts.settings.fields.sms_day')" :options="$numbers((int) AlertSettings::get('sms_day_max'))" :value="$set['sms_day']" required />
                <x-form.number name="sms_month" :label="__('crop_alerts.settings.fields.sms_month')" :value="$set['sms_month']" :decimals="0" required />
            </div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>

    <section id="people" class="card mt-6 max-w-3xl" aria-labelledby="people-title">
        <h2 id="people-title" class="font-semibold">{{ __('crop_alerts.settings.people_title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('crop_alerts.settings.people_help', ['max' => Display::number((int) AlertSettings::get('people_max'))]) }}</p>
        @if ($people->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ __('crop_alerts.settings.people_none') }}</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100">
                @foreach ($people as $person)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <div class="min-w-0"><p class="font-medium">{{ $person->name() }}</p><p @class(['text-xs', 'text-gray-500' => $person->mobile() !== null, 'text-rose-700' => $person->mobile() === null])>{{ $person->mobile() === null ? __('crop_alerts.settings.no_mobile') : __('crop_alerts.settings.agreed', ['day' => Display::date($person->agreed_at->timezone('Asia/Dhaka'))]) }}</p></div>
                        <form method="POST" action="{{ route('panel.crop_alerts.people.destroy', $person) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary">{{ __('crop_alerts.settings.remove') }}</button></form>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($people->count() < (int) AlertSettings::get('people_max'))
            @if ($choices['more'] || $search !== '')
                <form method="GET" action="{{ route('panel.crop_alerts.settings') }}#people" class="mt-4 flex flex-wrap items-end gap-2">
                    <div><label for="people_q" class="label">{{ __('crop_alerts.settings.search') }}</label><input type="search" id="people_q" name="q" value="{{ $search }}" maxlength="60" class="input"></div>
                    <button type="submit" class="btn-secondary">{{ __('crop_alerts.settings.find') }}</button>
                    @if ($choices['more'])<p class="basis-full text-xs text-gray-500">{{ __('crop_alerts.settings.more') }}</p>@endif
                </form>
            @endif
            @if ($choices['members'] === [] && $choices['parties'] === [])<p class="mt-4 text-sm text-gray-600">{{ __('crop_alerts.settings.nobody_left') }}</p>
            @else
                <form method="POST" action="{{ route('panel.crop_alerts.people.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label for="who" class="label">{{ __('crop_alerts.settings.who') }}</label>
                        <select id="who" name="who" class="input" required @error('who') aria-invalid="true" aria-describedby="who_error" @enderror>
                            <option value="">{{ __('crop_alerts.settings.pick') }}</option>
                            @foreach (['members', 'parties'] as $group)
                                @if ($choices[$group] !== [])<optgroup label="{{ __('crop_alerts.settings.'.$group) }}">@foreach ($choices[$group] as $value => $name)<option value="{{ $value }}" @selected(old('who') === $value)>{{ $name }}</option>@endforeach</optgroup>@endif
                            @endforeach
                        </select>
                        @error('who')<p id="who_error" class="error">{{ $message }}</p>@enderror
                    </div>
                    <x-form.checkbox name="agrees" :label="__('crop_alerts.settings.agrees')" />
                    <button type="submit" class="btn-primary">{{ __('crop_alerts.settings.add') }}</button>
                </form>
            @endif
        @endif
    </section>
</x-layouts.panel>
