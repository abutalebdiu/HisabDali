{{-- M45.05 Bills, money and securities of one project (/panel/con_bills/project/{project}). Needs what ConBillController::project() gives. Added by hand (batch 28). --}}
@php use App\Modules\ConBills\Support\Securities; use App\Modules\Ledger\Support\Money; use App\Support\Display; $contract = (int) $project->contract_paisa; @endphp
<x-layouts.panel :title="$project->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.index') }}" class="btn-link !px-0">← {{ __('con_bills.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1><p class="text-gray-700">{{ $project->party->name }}</p>
            @if (Route::has('panel.con_projects.show'))@allowed('service.contractor.project.view')<p class="text-sm"><a href="{{ route('panel.con_projects.show', $project) }}" class="underline">{{ Display::digits($project->number()) }}</a></p>@endallowed @endif</div>
        <div class="flex flex-wrap gap-2">
            @allowed('service.contractor.money.receive')<a href="{{ route('panel.con_bills.money.create', ['project' => $project->getKey()]) }}" class="btn-secondary">{{ __('con_bills.take_money') }}</a>@endallowed
            @if ($project->isOpen())@allowed('service.contractor.bill.create')<a href="{{ route('panel.con_bills.create', ['project' => $project->getKey()]) }}" class="btn-primary">+ {{ __('con_bills.new') }}</a>@endallowed @endif
        </div>
    </div>
    <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        @if ($contract > 0)<div><dt class="text-gray-600">{{ __('con_bills.figures.contract') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($contract) }}</dd></div><div><dt class="text-gray-600">{{ __('con_bills.figures.left_to_bill') }}</dt><dd class="tabular-nums">{{ Money::signed($contract - $money['billed']) }}</dd></div>@endif
        @foreach (['billed', 'received', 'due', 'retention', 'advance_left', 'security', 'vat', 'tax'] as $key)<div><dt class="text-gray-600">{{ __('con_bills.figures.'.$key) }}</dt><dd @class(['tabular-nums', 'font-semibold' => in_array($key, ['billed', 'received', 'due'], true), 'text-amber-800' => $key === 'due' && $money['due'] > 0])>{{ Money::show($money[$key]) }}</dd></div>@endforeach
    </dl>

    <h2 class="mb-2 font-semibold">{{ __('con_bills.nav.bills') }}</h2>
    @if ($bills->isEmpty())<p class="card mb-4 text-gray-600">{{ __('con_bills.none') }}</p>
    @else<ul class="card mb-4 divide-y divide-gray-100 !p-0">@foreach ($bills as $bill)@include('con_bills::partials.bill_row', ['withProject' => false])@endforeach</ul>@endif

    <h2 class="mb-2 font-semibold">{{ __('con_bills.money.title') }}</h2>
    @if ($entries->isEmpty())<p class="card mb-4 text-gray-600">{{ __('con_bills.one.no_payments') }}</p>
    @else<ul class="card mb-4 divide-y divide-gray-100 !p-0">@foreach ($entries as $entry)
        <li><a href="{{ route('panel.con_bills.money.show', $entry) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => ! $entry->stands()])>
            <span class="min-w-0"><span class="font-medium">{{ $entry->kindLabel() }}</span><span class="block text-xs text-gray-600">{{ Display::date($entry->day) }}@if (! $entry->stands()) · {{ __('con_bills.reversed') }}@endif @if ($entry->note) · {{ $entry->note }}@endif</span></span>
            <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show($entry->amount_paisa) }}</span>@foreach ($entry->deductions as $cut)<span class="block text-xs text-gray-600">{{ __('con_bills.deduction.'.$cut->kind.'_short') }} {{ Money::show($cut->amount_paisa) }}</span>@endforeach</span></a></li>
    @endforeach</ul>@endif

    @if ($securities->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ __('con_bills.security.given_title') }}</h2>
        <ul class="card mb-4 divide-y divide-gray-100 !p-0">@foreach ($securities as $security)@include('con_bills::securities.row', ['held' => $held[(string) $security->getKey()], 'state' => Securities::state($security, $held[(string) $security->getKey()]), 'withProject' => false])@endforeach</ul>
    @endif
    @if ($money['advance_left'] > 0)@allowed('service.contractor.money.manage')
        <details id="give_back" class="card mt-4" @if ($errors->hasAny(['amount', 'account_id']) && old('way') === 'give_back') open @endif><summary class="cursor-pointer text-sm font-medium">{{ __('con_bills.give_back.title') }}</summary>
            <form method="POST" action="{{ route('panel.con_bills.give_back', $project) }}" class="mt-3 grid max-w-lg gap-3" novalidate>@csrf
                <input type="hidden" name="form_key" value="{{ old('way') === 'give_back' ? old('form_key') : (string) Str::uuid() }}"><input type="hidden" name="way" value="give_back">
                <p class="text-sm text-gray-600">{{ __('con_bills.give_back.help', ['amount' => Money::show($money['advance_left'])]) }}</p>
                <x-form.number name="amount" id="back_amount" :label="__('con_bills.fields.amount')" required /><x-form.select name="account_id" id="back_account" :label="__('con_bills.give_back.account')" :options="$accounts" :value="$cash" required /><x-form.date name="day" id="back_day" :label="__('con_bills.fields.day')" :value="\App\Modules\ConBills\Support\BillSettings::today()" required /><x-form.text name="words" id="back_words" :label="__('con_bills.fields.note')" maxlength="150" />
                <div><button type="submit" class="btn-primary">{{ __('con_bills.give_back.save') }}</button></div>
            </form></details>
    @endallowed @endif
    @if ($money['retention'] > 0)@allowed('service.contractor.money.manage')
        <details class="card mt-4" @if ($errors->hasAny(['amount', 'why']) && old('way') === null) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('con_bills.kinds.retention_lost') }}</summary>@include('con_bills::securities.lose', ['project' => $project, 'kind' => 'retention', 'security' => null, 'held' => $money['retention'], 'today' => \App\Modules\ConBills\Support\BillSettings::today()])</details>
    @endallowed @endif
</x-layouts.panel>
