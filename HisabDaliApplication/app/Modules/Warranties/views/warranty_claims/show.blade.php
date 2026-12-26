{{-- M63.02 One thing under warranty and its next step. Needs $claim, $centers, $days, $late, $today. Written by hand (batch 38). --}}
@php use App\Support\Access\Access; use App\Support\Display; $sale = $claim->warranty?->sale ?? $claim->unit?->sale; @endphp
<x-layouts.panel :title="__('warranty_claims.no', ['n' => Display::number($claim->no)])">
    <a href="{{ route('panel.warranty_claims.index') }}" class="btn-link !px-0">← {{ __('warranty_claims.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">#{{ Display::number($claim->no) }} · {{ $claim->thing }}</h1>@if ($claim->number)<p class="font-mono">@if ($claim->unit)<a href="{{ route('panel.serials.show', $claim->unit) }}" class="hover:underline">{{ $claim->number }}</a>@else{{ $claim->number }}@endif</p>@endif</div>
        <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-700">{{ __('warranty_claims.states.'.$claim->state) }}</span>
    </div>
    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        <dl class="card grid grid-cols-[9rem_1fr] gap-x-4 gap-y-2 text-sm">
            <dt class="text-gray-600">{{ __('warranty_claims.fields.fault') }}</dt><dd>{{ $claim->fault }}</dd>
            <dt class="text-gray-600">{{ __('warranty_claims.customer') }}</dt><dd>{{ $claim->party?->name ?? '—' }}</dd>
            <dt class="text-gray-600">{{ __('warranty_claims.fields.came_on') }}</dt><dd>{{ Display::date($claim->came_on) }}@if ($claim->has_slip) · {{ __('warranty_claims.with_slip') }}@endif</dd>
            @if ($claim->warranty)<dt class="text-gray-600">{{ __('warranties.one') }}</dt><dd><a href="{{ route('panel.warranties.show', $claim->warranty) }}" class="btn-link !px-0">{{ __('warranties.until', ['day' => Display::date($claim->warranty->ends_on)]) }}</a></dd>@endif
            @if ($claim->sent_on)<dt class="text-gray-600">{{ __('warranty_claims.fields.sent_on') }}</dt><dd>{{ Display::date($claim->sent_on) }} · {{ $claim->center?->label() }}@if ($claim->job_no) · {{ $claim->job_no }}@endif <span @class(['block', 'text-amber-800' => $claim->state === 'sent' && $days >= $late])>{{ __('warranty_claims.days_away', ['n' => Display::number($days)]) }}</span></dd>@endif
            @if ($claim->back_on)<dt class="text-gray-600">{{ __('warranty_claims.fields.back_on') }}</dt><dd>{{ Display::date($claim->back_on) }} · {{ __('warranty_claims.results.'.$claim->result) }}@if ($claim->new_number) · <span class="font-mono">{{ $claim->new_number }}</span>@endif @if ($claim->result_note)<span class="block">{{ $claim->result_note }}</span>@endif</dd>@endif
            @if ($claim->handed_on)<dt class="text-gray-600">{{ __('warranty_claims.fields.handed_on') }}</dt><dd>{{ Display::date($claim->handed_on) }}</dd>@endif
        </dl>
        <section class="card space-y-4 text-sm">
            @allowed('commerce.phone_shop.warranty.manage')
                @if ($claim->state === 'here')
                    @if ($centers === [])<p class="text-gray-600">{{ __('warranty_claims.no_center') }} <a href="{{ route('panel.service_centers.create') }}" class="btn-link !px-0">{{ __('ui.add_new', ['item' => __('service_centers.singular')]) }}</a></p>
                    @else
                        <form method="POST" action="{{ route('panel.warranty_claims.send', $claim) }}" class="space-y-3" novalidate>@csrf
                            <h2 class="font-semibold">{{ __('warranty_claims.steps.send') }}</h2>
                            <x-form.select name="service_center_id" :label="__('service_centers.singular')" :options="$centers" :value="$claim->service_center_id" required />
                            <div class="grid grid-cols-2 gap-3"><x-form.date name="day" id="day_send" :label="__('warranty_claims.fields.sent_on')" :value="$today" :max="$today" required /><x-form.text name="job_no" :label="__('warranty_claims.fields.job_no')" maxlength="60" /></div>
                            <button type="submit" class="btn-primary">{{ __('warranty_claims.steps.send') }}</button>
                        </form>
                    @endif
                @endif
                @if (in_array($claim->state, ['here', 'sent'], true))
                    <details @if ($claim->state === 'sent' || $errors->hasAny(['result', 'note', 'new_number'])) open @endif><summary class="cursor-pointer font-semibold">{{ __($claim->state === 'sent' ? 'warranty_claims.steps.back' : 'warranty_claims.steps.back_here') }}</summary>
                        <form method="POST" action="{{ route('panel.warranty_claims.back', $claim) }}" class="mt-3 space-y-3" novalidate>@csrf
                            @include('dairy_cows::partials.radios', ['name' => 'result', 'label' => __('warranty_claims.fields.result'), 'options' => (array) __('warranty_claims.results'), 'value' => '', 'required' => true])
                            <x-form.date name="day" id="day_back" :label="__('warranty_claims.fields.back_on')" :value="$today" :max="$today" required />
                            <x-form.text name="new_number" :label="__('warranty_claims.fields.new_number')" maxlength="60" :help="__('warranty_claims.new_number_help')" />
                            @if ($claim->unit?->number2)<x-form.text name="new_number2" :label="__('serials.fields.number2')" maxlength="60" />@endif
                            @if ($claim->unit?->kind === 'imei')<label class="flex items-center gap-2"><input type="checkbox" name="anyway" value="1" class="size-5" @checked(old('anyway'))> {{ __('serials.anyway') }}</label>@endif
                            <x-form.text name="note" :label="__('warranty_claims.fields.note')" maxlength="500" />
                            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                        </form></details>
                @elseif ($claim->state === 'back')
                    @if ($claim->result === 'shop_new' && $sale)
                        <p>{{ __('warranty_claims.shop_new_help') }}</p>
                        <p class="flex flex-wrap gap-2">@allowed('core.sales.sale_return.create')<a href="{{ route('panel.sale_returns.create', ['sale' => $sale->getKey()]) }}" class="btn-secondary">{{ __('warranty_claims.to_return', ['number' => $sale->number]) }}</a>@endallowed @allowed('core.sales.sale.create')<a href="{{ route('panel.sales.create') }}" class="btn-secondary">{{ __('warranty_claims.to_sale') }}</a>@endallowed</p>
                    @endif
                    <form method="POST" action="{{ route('panel.warranty_claims.hand', $claim) }}" class="space-y-3" novalidate>@csrf
                        <h2 class="font-semibold">{{ __('warranty_claims.steps.hand') }}</h2>
                        <x-form.date name="day" id="day_hand" :label="__('warranty_claims.fields.handed_on')" :value="$today" :max="$today" required />
                        <button type="submit" class="btn-primary">{{ __('warranty_claims.steps.hand') }}</button>
                    </form>
                    @if (Route::has('panel.repairs.create'))@allowed('commerce.phone_shop.repair.create')<p class="help">{{ __('warranty_claims.charge') }} <a href="{{ route('panel.repairs.create') }}" class="btn-link !px-0">{{ __('warranty_claims.to_repair') }}</a></p>@endallowed @endif
                @endif
                @if ($claim->state !== 'here')<form method="POST" action="{{ route('panel.warranty_claims.undo', $claim) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('warranty_claims.steps.undo') }}</button></form>@endif
            @endallowed
            @if ($errors->has('form'))<p class="error">{{ $errors->first('form') }}</p>@endif
        </section>
    </div>
</x-layouts.panel>
