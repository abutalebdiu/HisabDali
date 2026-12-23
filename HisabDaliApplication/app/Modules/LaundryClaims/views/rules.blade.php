{{-- M43.05 The laundry's own rule for what is proposed (/panel/laundry_claims/rules). Needs $rule, $rows. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('laundry_claims.rules.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_claims.rules.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_claims.rules.intro') }}</p>
    @include('laundry_claims::partials.nav', ['at' => 'rules'])
    <p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('laundry_claims.rules.law') }}</p>
    <form method="POST" action="{{ route('panel.laundry_claims.rules.save') }}" class="card grid max-w-2xl gap-4" novalidate>@csrf @method('PUT')
        <div class="sm:max-w-xs"><x-form.number name="times" :label="__('laundry_claims.rules.times')" :value="$rule['times']" :help="__('laundry_claims.rules.times_help')" /></div>
        <fieldset><legend class="font-semibold">{{ __('laundry_claims.rules.ages') }}</legend><p class="help">{{ __('laundry_claims.rules.ages_help') }}</p>@error('ages')<p class="error">{{ $message }}</p>@enderror
            @for ($i = 0; $i < $rows; $i++)
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number :name="'ages['.$i.'][months]'" :label="__('laundry_claims.rules.months')" :value="$rule['ages'][$i]['months'] ?? null" /><x-form.number :name="'ages['.$i.'][percent]'" :label="__('laundry_claims.rules.percent')" :value="$rule['ages'][$i]['percent'] ?? null" /></div>
            @endfor</fieldset>
        <div><button type="submit" class="btn-primary">{{ __('laundry_claims.rules.save') }}</button></div>
    </form>
</x-layouts.panel>
