{{-- M48.03 The pay of a month for everybody (/panel/mosque_pay/month?month=2026-11). Needs what PaySheetController::show gives. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\Ledger\Support\Money; use App\Modules\MosquePay\Support\MosquePay; $again = old('form_key') !== null; $can = $own && $manage && array_filter($open, fn ($r) => $r['pay'] !== null && ! $r['hr']) !== []; @endphp
<x-layouts.panel :title="PayHouses::say('sheet.title', ['month' => MosquePay::month($month)])">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ PayHouses::say('sheet.title', ['month' => MosquePay::month($month)]) }}</h1>
    @include('mosque_pay::partials.nav', ['at' => 'sheet'])
    <p class="mb-4 flex max-w-3xl justify-between gap-3 text-sm"><a href="{{ PayHouses::route('sheet', ['month' => $before]) }}" class="btn-secondary">← {{ MosquePay::month($before) }}</a>@if ($after)<a href="{{ PayHouses::route('sheet', ['month' => $after]) }}" class="btn-secondary">{{ MosquePay::month($after) }} →</a>@endif</p>
    @foreach (['rows', 'month'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @unless ($own)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ PayHouses::say('errors.hr_on') }}</p>@endunless
    @if ($rows === [])<p class="card max-w-3xl text-gray-600">{{ PayHouses::say('sheet.nobody') }}</p>@endif

    @if ($written !== [])
        <section class="card mb-4 max-w-3xl"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ PayHouses::say('sheet.written') }}</h2><a href="{{ PayHouses::route('sheet.print', ['month' => $month]) }}" class="btn-secondary">{{ PayHouses::say('buttons.paper') }}</a></div>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($written as $r) @php $w = $r['wage']; @endphp<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><a href="{{ PayHouses::route('person', $r['staff']) }}" class="font-medium hover:underline">{{ $r['staff']->name() }}</a> · {{ $r['staff']->postLabel() }}
                @if ($w->isPart())<span class="block text-gray-600">{{ PayHouses::say('days', ['n' => MosquePay::n($w->days), 'of' => MosquePay::n($w->of_days)]) }}</span>@endif
                @if ($w->add_paisa)<span class="block text-gray-600">+ {{ $w->add_words }}: {{ Money::show($w->add_paisa) }}</span>@endif
                @if ($w->less_paisa)<span class="block text-gray-600">− {{ $w->less_words }}: {{ Money::show($w->less_paisa) }}</span>@endif</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show($w->total_paisa) }}</span></div>
                @if ($mayUndo)@include('mosque_pay::partials.undo', ['action' => PayHouses::route('wage.undo', $w), 'title' => PayHouses::say('buttons.undo_wage'), 'id' => $w->getKey()])@endif</li>@endforeach</ul>
            <p class="mt-2 flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ PayHouses::say('total') }}</span><span class="tabular-nums">{{ Money::show(array_sum(array_map(fn ($r) => $r['wage']->total_paisa, $written))) }}</span></p>
            @if ($manage)<p class="mt-3"><a href="{{ PayHouses::route('pay') }}" class="btn-primary">{{ PayHouses::say('buttons.pay') }}</a></p>@endif
        </section>
    @endif

    @if ($open !== [])
        @if ($can)<form method="POST" action="{{ PayHouses::route('sheet.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="month" value="{{ $month }}">@else<div class="max-w-3xl space-y-3">@endif
            <h2 class="font-semibold">{{ PayHouses::say('sheet.open') }}</h2>
            @if ($can)<p class="text-sm text-gray-600">{{ PayHouses::say('sheet.help') }}</p>@endif
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($open as $r) @php $id = (string) $r['staff']->getKey(); $ok = $can && $r['pay'] !== null && ! $r['hr']; $wide = filled(old("rows.$id.add")) || filled(old("rows.$id.less")) || $errors->has("rows.$id.*"); @endphp
                <li class="px-4 py-3"><div class="flex items-center justify-between gap-3">
                    <label class="flex min-w-0 items-center gap-3">@if ($ok)<input type="checkbox" name="rows[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($again ? (bool) old("rows.$id.on") : true)>@endif<span class="min-w-0"><span class="block font-medium">{{ $r['staff']->name() }}</span><span class="text-sm text-gray-600">{{ $r['staff']->postLabel() }}@if ($r['days'] < $r['of']) · {{ PayHouses::say('days', ['n' => MosquePay::n($r['days']), 'of' => MosquePay::n($r['of'])]) }}@endif</span></span></label>
                    <span class="shrink-0 text-right font-semibold tabular-nums">{{ $r['pay'] === null ? '—' : Money::show($r['pay']) }}</span></div>
                    @if ($r['pay'] === null)<p class="mt-1 text-sm text-amber-800">{{ PayHouses::say('no_rate') }} @if ($own && $manage)<a href="{{ PayHouses::route('person', $r['staff']) }}#rate" class="underline">{{ PayHouses::say('buttons.rate') }}</a>@endif</p>
                    @elseif ($r['hr'])<p class="mt-1 text-sm text-amber-800">{{ PayHouses::say('sheet.in_hr') }}</p>
                    @elseif ($ok)
                        <input type="hidden" name="rows[{{ $id }}][seen]" value="{{ $r['pay'] }}">
                        <details class="mt-1" @if ($wide) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ PayHouses::say('sheet.more') }}</summary>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <x-form.number :name="'rows['.$id.'][add]'" :label="PayHouses::say('fields.add')" />
                                <x-form.text :name="'rows['.$id.'][add_words]'" :label="PayHouses::say('fields.add_words')" maxlength="80" :placeholder="PayHouses::say('sheet.add_example')" />
                                <x-form.number :name="'rows['.$id.'][less]'" :label="PayHouses::say('fields.less')" />
                                <x-form.text :name="'rows['.$id.'][less_words]'" :label="PayHouses::say('fields.less_words')" maxlength="80" :placeholder="PayHouses::say('sheet.less_example')" />
                            </div></details>
                    @endif
                    @error("rows.$id")<p class="error" role="alert">{{ $message }}</p>@enderror</li>@endforeach</ul>
            @if ($can)<div class="card flex flex-wrap items-end justify-between gap-3"><x-form.date name="day" :label="PayHouses::say('fields.written_on')" :value="$day" :help="PayHouses::say('sheet.day_help')" required /><button type="submit" class="btn-primary w-full justify-center py-3 sm:w-auto">{{ PayHouses::say('buttons.write') }}</button></div>@endif
        @if ($can)</form>@else</div>@endif
    @endif
</x-layouts.panel>
