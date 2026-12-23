{{-- M45.05 One security (/panel/con_bills/securities/{security}): what is still out, what came back, another last day. Needs $security, $held, $state, $today. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $manage = Access::allows('service.contractor.money.manage'); $live = in_array($state, ['open', 'part', 'late'], true); @endphp
<x-layouts.panel :title="$security->kindLabel()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.securities') }}" class="btn-link !px-0">← {{ __('con_bills.security.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $security->kindLabel() }}</h1><p class="text-gray-700">{{ $security->project->label() }}</p></div>
        @if ($security->isMoney() && $held > 0)@allowed('service.contractor.money.receive')<a href="{{ route('panel.con_bills.money.create', ['project' => $security->project_id, 'kind' => 'security', 'security' => $security->getKey()]) }}" class="btn-primary">{{ __('con_bills.security.got') }}</a>@endallowed @endif</div>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div><dt class="text-gray-600">{{ __('con_bills.security.forms.'.$security->form) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($security->amount_paisa) }}</dd></div>
        @if ($security->isMoney())<div><dt class="text-gray-600">{{ __('con_bills.security.held') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($held) }}</dd></div>@endif
        <div><dt class="text-gray-600">{{ __('con_bills.columns.state') }}</dt><dd @class(['text-red-700' => $state === 'late'])>{{ __('con_bills.security.states.'.$state) }}</dd></div>
        <div><dt class="text-gray-600">{{ __('con_bills.security.fields.given_on') }}</dt><dd>{{ Display::date($security->given_on) }}</dd></div>
        @if ($security->ends_on)<div><dt class="text-gray-600">{{ __('con_bills.security.fields.ends_on') }}</dt><dd>{{ Display::date($security->ends_on) }}</dd></div>@endif
        @foreach (['bank', 'number', 'note'] as $f)@if ($security->{$f})<div><dt class="text-gray-600">{{ __('con_bills.security.fields.'.$f) }}</dt><dd>{{ $security->{$f} }}</dd></div>@endif @endforeach
    </dl>
        <p class="mt-3 text-xs text-gray-600">{{ __('con_bills.by', ['name' => $security->creator?->name ?? '—']) }}@if ($security->voucher) · <a href="{{ route('panel.vouchers.show', $security->voucher_id) }}" class="underline">{{ __('con_bills.voucher') }} {{ Display::digits($security->voucher->number) }}</a>@endif @if ($security->closed_on) · {{ __('con_bills.security.closed', ['day' => Display::date($security->closed_on)]) }} {{ $security->closed_note }}@endif</p></section>
    @if ($security->steps->isNotEmpty())<section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('con_bills.security.steps') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($security->steps as $step)<li><a href="{{ route('panel.con_bills.money.show', $step) }}" @class(['flex justify-between gap-3 py-2 hover:underline', 'text-gray-500 line-through' => ! $step->stands()])><span>{{ Display::date($step->day) }} · {{ $step->kindLabel() }}</span><span class="tabular-nums">{{ Money::show($step->amount_paisa) }}</span></a></li>@endforeach</ul></section>@endif

    @if ($manage && $live)
        <details class="card mb-4" @if ($errors->hasAny(['ends_on', 'bank', 'number', 'note'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_bills.security.change') }}</summary>
            <form method="POST" action="{{ route('panel.con_bills.securities.update', $security) }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate>@csrf @method('PUT')
                <x-form.date name="ends_on" :label="__('con_bills.security.fields.ends_on')" :value="$security->ends_on?->toDateString()" />@foreach (['bank' => 100, 'number' => 80, 'note' => 300] as $f => $max)<x-form.text :name="$f" :label="__('con_bills.security.fields.'.$f)" :value="$security->{$f}" :maxlength="$max" />@endforeach
                <div><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form></details>
        @if ($security->isMoney())
            <details class="card mb-4" @if ($errors->hasAny(['amount', 'security_id'])) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('con_bills.security.lose') }}</summary>@include('con_bills::securities.lose', ['project' => $security->project, 'kind' => 'security'])</details>
            @if ($security->steps->filter->stands()->isEmpty())@include('con_bills::partials.take_back', ['action' => route('panel.con_bills.securities.reverse', $security), 'title' => __('con_bills.security.take_back'), 'help' => __('con_bills.security.take_back_help'), 'id' => 'security_back'])@endif
        @else
            <section class="card"><h2 class="font-semibold">{{ __('con_bills.security.close') }}</h2><p class="help">{{ __('con_bills.security.close_help') }}</p>
                <form method="POST" action="{{ route('panel.con_bills.securities.close', $security) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="day" :label="__('con_bills.fields.day')" :value="$today" :max="$today" required /><x-form.text name="words" :label="__('con_bills.fields.words')" maxlength="150" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></section>
        @endif
    @endif
</x-layouts.panel>
