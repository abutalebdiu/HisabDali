{{-- M42.01 Opening hours, closed days and rules of booking (/panel/salon_services/settings). Needs $settings, $closed (from today on). Added by hand (batch 26). --}}
@php use App\Modules\SalonServices\Support\SalonSettings; use App\Support\Display; use App\Support\TickBox; $stay = TickBox::picked('closed', $closed); @endphp
<x-layouts.panel :title="__('salon_services.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_services.settings.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_services.settings.intro') }}</p>
    @include('salon_services::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.salon_services.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card"><h2 class="font-semibold">{{ __('salon_services.settings.hours') }}</h2>
            @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)
                @php $row = $settings['hours'][$day]; $at = 'hours['.$day.']'; $old = 'hours.'.$day; @endphp
                <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 py-2 text-sm">
                    {{ TickBox::mark($at.'[open]') }}
                    <label class="flex w-40 items-center gap-2 font-medium"><input type="checkbox" name="{{ $at }}[open]" value="1" @checked(TickBox::on($at.'[open]', ! $row['off'])) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ __('salon_services.weekdays.'.$day) }}</label>
                    @foreach (['from', 'to'] as $f)<input type="time" name="{{ $at }}[{{ $f }}]" value="{{ old($old.'.'.$f, $row[$f]) }}" aria-label="{{ __('salon_services.weekdays.'.$day) }}: {{ __('salon_services.fields.'.$f) }}" @class(['input !w-32', 'input-error' => $errors->has($old.'.'.$f)])>@endforeach
                    @foreach (['from', 'to'] as $f) @error($old.'.'.$f)<p class="error w-full">{{ $message }}</p>@enderror @endforeach
                </div>
            @endforeach
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('salon_services.settings.closed') }}</h2><p class="help">{{ __('salon_services.help.closed') }}</p>
            {{ TickBox::mark('closed') }}
            @if ($closed === [])<p class="py-2 text-sm text-gray-600">{{ __('salon_services.settings.closed_none') }}</p>
            @else<p class="mt-2 text-sm">{{ __('salon_services.settings.closed_keep') }}</p><div class="my-2 flex flex-wrap gap-3 text-sm">@foreach ($closed as $day)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-1.5"><input type="checkbox" name="closed[]" value="{{ $day }}" @checked(in_array($day, $stay, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ Display::date(\Illuminate\Support\Carbon::parse($day)) }}</label>@endforeach</div>@endif
            <p class="mt-3 text-sm font-medium">{{ __('salon_services.settings.closed_add') }}</p>
            <div class="mt-1 grid gap-4 sm:grid-cols-2"><x-form.date name="closed_from" :label="__('salon_services.fields.closed_from')" /><x-form.date name="closed_to" :label="__('salon_services.fields.closed_to')" /></div>
        </section>
        <section class="card"><h2 class="mb-3 font-semibold">{{ __('salon_services.settings.rules') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="slot_minutes" :label="__('salon_services.fields.slot_minutes')" :options="collect(SalonSettings::get('slot_choices'))->mapWithKeys(fn ($n) => [$n => __('salon_services.settings.minutes', ['n' => Display::number($n)])])->all()" :value="$settings['slot_minutes']" :help="__('salon_services.help.slot_minutes')" required />
                <x-form.number name="ahead_days" :decimals="0" :label="__('salon_services.fields.ahead_days')" :value="$settings['ahead_days']" required />
                <x-form.number name="grace_minutes" :decimals="0" :label="__('salon_services.fields.grace_minutes')" :value="$settings['grace_minutes']" :help="__('salon_services.help.grace_minutes')" required />
                <x-form.number name="chairs" :decimals="0" :label="__('salon_services.fields.chairs')" :value="$settings['chairs']" :help="__('salon_services.help.chairs')" required />
            </div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
