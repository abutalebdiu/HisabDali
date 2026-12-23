{{-- M42.04 Who gets what (/panel/salon_commission/rules). Needs $rules (now, later, before), $services, $staff, $kinds, $today. Added by hand (batch 26). --}}
@php use App\Modules\SalonCommission\Support\Rules; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.salon.commission.manage'); $scope = old('scope', 'all'); @endphp
<x-layouts.panel :title="__('salon_commission.rules.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_commission.rules.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_commission.rules.intro') }}</p>
    @include('salon_commission::partials.nav', ['at' => 'rules'])
    @error('form')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($rules->isEmpty())<p class="card mb-4 text-gray-600">{{ __('salon_commission.rules.none') }}</p>@endif
    @foreach (['now', 'later', 'before'] as $when)
        @continue(! isset($rules[$when]))
        <section class="card mb-4 max-w-3xl !p-0 text-sm" aria-labelledby="rules-{{ $when }}"><h2 id="rules-{{ $when }}" class="px-4 pt-3 font-semibold">{{ __('salon_commission.rules.'.$when) }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($rules[$when] as $rule)
                    <li class="flex items-start justify-between gap-3 px-4 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $rule->staff?->name ?? __('salon_commission.everybody') }}: {{ Rules::what($rule) }}</span><span class="block text-xs text-gray-600">{{ __('salon_commission.rules.from', ['day' => Display::date($rule->starts_on)]) }}</span>
                        @if ($may)<form method="POST" action="{{ route('panel.salon_commission.rules.take_back', $rule) }}">@csrf<button type="submit" class="btn-link !px-0 !py-1 text-xs" title="{{ __('salon_commission.rules.take_back_help') }}">{{ __('salon_commission.rules.take_back') }}</button></form>@endif</span>
                        <span class="shrink-0 font-semibold">{{ Rules::howMuch($rule->way, $rule->value) }}</span></li>
                @endforeach
            </ul></section>
    @endforeach

    @if ($may)
        <form method="POST" action="{{ route('panel.salon_commission.rules.store') }}" class="card mb-4 max-w-3xl space-y-4" novalidate>@csrf
            <h2 class="font-semibold">{{ __('salon_commission.rules.new') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="scope" :label="__('salon_commission.fields.scope')" :options="__('salon_commission.scopes')" :value="$scope" required :help="__('salon_commission.rules.goods_help')" />
                <div class="space-y-4"><x-form.select name="service_id" :label="__('salon_commission.fields.service_id')" :options="$services" />
                <x-form.select name="kind" :label="__('salon_commission.fields.kind')" :options="$kinds" /></div>
                <div><label for="staff_id" class="label">{{ __('salon_commission.fields.staff_id') }}</label><select id="staff_id" name="staff_id" class="input"><option value="">{{ __('salon_commission.everybody') }}</option>@foreach ($staff as $id => $name)<option value="{{ $id }}" @selected(old('staff_id') === $id)>{{ $name }}</option>@endforeach</select>@error('staff_id')<p class="error">{{ $message }}</p>@enderror</div>
                <x-form.date name="starts_on" :label="__('salon_commission.fields.starts_on')" :value="$today" required />
                <x-form.select name="way" :label="__('salon_commission.fields.way')" :options="__('salon_commission.ways')" value="percent" />
                <x-form.number name="value" :label="__('salon_commission.fields.value')" required :help="__('salon_commission.rules.zero_help')" />
            </div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
        <script>
            (() => { const f = document.getElementById('scope'); if (! f) return;
                const show = () => { for (const [id, on] of [['service_id', 'service'], ['kind', 'kind']]) document.getElementById(id).closest('div').hidden = f.value !== on; document.getElementById('way').closest('div').hidden = f.value === 'goods'; };
                f.addEventListener('change', show); show(); })();
        </script>
    @endif
    <section class="card max-w-3xl text-sm" aria-labelledby="order-title"><h2 id="order-title" class="font-semibold">{{ __('salon_commission.rules.order_title') }}</h2>
        <ol class="mt-2 list-inside space-y-1 {{ app()->getLocale() === 'en' ? 'list-decimal' : '' }}">@foreach (__('salon_commission.rules.order') as $i => $row)<li>@if (app()->getLocale() !== 'en'){{ Display::number($i + 1) }}. @endif{{ $row }}</li>@endforeach</ol>
        <p class="mt-2 text-gray-600">{{ __('salon_commission.rules.order_help') }}</p><p class="mt-1 text-gray-600">{{ __('salon_commission.rules.package_help') }}</p></section>
</x-layouts.panel>
