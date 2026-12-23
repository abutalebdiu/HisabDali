{{-- M79.11 The rules of the business beside what we read in the law (/panel/staff_leaving/settings). Needs $settings, $law, $kinds, $allowances, $confirmed. Added by hand (batch 26). --}}
@php
    use App\Support\Display; use Illuminate\Support\Carbon;
    $t = fn (string $key, array $fill = []) => __('staff_leaving.settings.'.$key, $fill);
    $own = (array) $settings['own_days'];
    $number = fn ($n) => $n === null ? $t('unknown') : Display::number($n);
@endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('hr::partials.nav', ['at' => 'staff_leaving'])
    @include('staff_leaving::partials.links', ['at' => 'staff_leaving.settings.title'])
    @include('staff_leaving::partials.confirm')
    <form method="POST" action="{{ route('panel.staff_leaving.settings.save') }}" class="max-w-4xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card space-y-4"><h2 class="font-semibold">{{ $t('pay') }}</h2>
            <x-form.checkboxes name="leave_kinds" :label="$t('fields.leave_kinds')" :options="$kinds" :value="$settings['leave_kinds']" :help="$t('help.leave_kinds')" />
            <x-form.select name="leave_by" :label="$t('fields.leave_by')" :options="$t('leave_bys')" :value="$settings['leave_by']" required />
            <x-form.checkboxes name="wage_allowances" :label="$t('fields.wage_allowances')" :options="$allowances" :value="$settings['wage_allowances']" :help="$t('help.wage_allowances')" />
        </section>
        <section class="card"><h2 class="font-semibold">{{ $t('rules') }}</h2>
            <p class="help">{{ $t('source', ['source' => config('hisabdali.staff_leaving.rules_source'), 'day' => Display::date(Carbon::parse(config('hisabdali.staff_leaving.rules_read_on')))]) }}</p>
            @error('days.*.*.*')<p class="error">{{ $message }}</p>@enderror
            @foreach ($law as $why => $rule)
                <fieldset class="mt-4 border-t border-gray-100 pt-3"><legend class="font-medium">{{ __('staff_leaving.whys.'.$why) }} <span class="text-xs font-normal text-gray-500">{{ $t('section', ['section' => Display::digits($rule['section'])]) }}</span></legend>
                    @if ($rule['notice'] === [] && $rule['years'] === [])<p class="text-sm text-gray-600">{{ $t('nothing') }}</p>@endif
                    @if ($rule['notice'] !== [])<p class="mt-1 text-sm text-gray-600">{{ $t('notice_'.$rule['notice_from']) }}</p>
                        <div class="mt-1 grid gap-3 sm:grid-cols-2">@foreach ($rule['notice'] as $who => $days)<x-form.number :name="'days['.$why.'][notice]['.$who.']'" :label="__('staff_leaving.who.'.$who).' ('.$t('law').': '.$number($days).')'" :value="$own[$why]['notice'][$who] ?? null" :decimals="0" />@endforeach</div>@endif
                    @if ($rule['years'] !== [])<p class="mt-2 text-sm text-gray-600">{{ $t('per_year') }}</p>
                        <div class="mt-1 grid gap-3 sm:grid-cols-3">@foreach ($rule['years'] as $from => $days)<x-form.number :name="'days['.$why.'][years]['.$from.']'" :label="$t('from_year', ['years' => Display::number($from)]).' ('.$t('law').': '.$number($days).')'" :value="$own[$why]['years'][$from] ?? null" :decimals="0" />@endforeach</div>@endif
                </fieldset>
            @endforeach
        </section>
        <section class="card space-y-4"><h2 class="font-semibold">{{ $t('who') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="confirmed_by" :label="$t('fields.confirmed_by')" :value="$settings['confirmed_by']" maxlength="100" :help="$t('help.confirmed_by')" /><x-form.date name="confirmed_on" :label="$t('fields.confirmed_on')" :value="$settings['confirmed_on']" :max="now('Asia/Dhaka')->toDateString()" /></div>
            <x-form.checkbox name="two_people" :label="$t('fields.two_people')" :checked="(bool) $settings['two_people']" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
