{{-- M68.04 One form for a cost of an event (/panel/event_costs/create?event=&kind=&list=1). Needs $events, $chosen, $kind, $rows, $n, $suppliers, $people, $hrOn, $accounts, $account, $today, $key. Without javascript every part of it is open. Added by hand (batch 40). --}}
@php use App\Modules\EventCosts\Support\Costs; $id = $chosen?->getKey(); @endphp
<x-layouts.panel :title="__('event_costs.form.title')">
    <p class="mb-2 text-sm"><a href="{{ $id ? route('panel.event_costs.event', $id) : route('panel.event_costs.index') }}" class="btn-link !px-0">← {{ $chosen?->title ?? __('event_costs.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('event_costs.form.title') }}</h1>
    @if ($events === [])<p class="card max-w-2xl text-gray-600">{{ __('event_costs.no_events') }}</p>
    @else
        <form method="POST" action="{{ route('panel.event_costs.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-4" data-event-cost novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.select name="event" :label="__('event_costs.fields.event')" :options="$events" :value="$id" required />
            <fieldset><legend class="label">{{ __('event_costs.fields.kind') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (array_keys(Costs::KINDS) as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($kind === $one)> {{ __('event_costs.kinds.'.$one) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <fieldset data-only="bazar" class="space-y-2"><legend class="label">{{ __('event_costs.form.bazar') }}</legend>
                <p class="help !mt-0">{{ __('event_costs.form.bazar_help') }}</p>
                @for ($i = 0; $i < $n; $i++)
                    <div class="grid grid-cols-[1fr_5.5rem_6.5rem] gap-2">
                        @foreach (['words' => 80, 'qty' => 40, 'sum' => 20] as $f => $max)<div><input type="text" name="rows[{{ $i }}][{{ $f }}]" value="{{ is_scalar($rows[$i][$f] ?? null) ? $rows[$i][$f] : '' }}" maxlength="{{ $max }}" class="input" @if ($f === 'sum') inputmode="decimal" data-sum @endif aria-label="{{ __('event_costs.fields.'.['words' => 'words', 'qty' => 'row_qty', 'sum' => 'amount'][$f]) }}" placeholder="{{ __('event_costs.fields.'.['words' => 'words', 'qty' => 'row_qty', 'sum' => 'amount'][$f]) }}">@error("rows.$i.$f")<p class="error">{{ $message }}</p>@enderror</div>@endforeach
                    </div>
                @endfor
                <p class="text-right font-semibold" data-total hidden></p>
            </fieldset>
            <div data-only="cook people hire van other"><x-form.text name="words" :label="__('event_costs.fields.words')" maxlength="120" /></div>
            <fieldset data-only="hire" class="space-y-2 rounded-lg bg-gray-50 p-3"><legend class="sr-only">{{ __('event_costs.kinds.hire') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3"><x-form.number name="qty" :label="__('event_costs.fields.qty')" /><x-form.number name="days" :label="__('event_costs.fields.days')" /><x-form.date name="back_on" :label="__('event_costs.fields.back_on')" /></div></fieldset>
            <div data-only="bazar cook people hire van other" data-amount><x-form.number name="amount" :label="__('event_costs.fields.amount')" class="text-lg" /><p class="help" data-only="bazar">{{ __('event_costs.form.amount_help') }}</p></div>
            <fieldset data-only="people" class="space-y-2 rounded-lg bg-gray-50 p-3"><legend class="sr-only">{{ __('event_costs.kinds.people') }}</legend>
                @if ($hrOn && $people !== [])<x-form.select name="person_id" :label="__('event_costs.fields.person_id')" :options="$people" />@else<p class="font-medium">{{ __('event_costs.people.nameless') }}</p>@endif
                <p class="help !mt-0">{{ __('event_costs.people.'.($hrOn ? 'now_only' : 'hr_off')) }}</p></fieldset>
            <fieldset data-only="bazar cook hire van other" class="grid gap-3 sm:grid-cols-2"><legend class="label">{{ __('event_costs.form.who') }}</legend>
                @if ($suppliers !== [])<x-form.select name="party_id" :options="$suppliers" :aria-label="__('event_costs.fields.party_id')" />@endif<x-form.text name="who" maxlength="100" :placeholder="__('event_costs.fields.who')" :aria-label="__('event_costs.fields.who')" /><p class="help !mt-0 sm:col-span-2">{{ __('event_costs.form.who_help') }}</p></fieldset>
            @include('event_costs::partials.pay')
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('event_costs.form.save') }}</button>
        </form>
        <p class="mt-3 max-w-2xl text-sm text-gray-600">{{ __('event_costs.form.stock') }} <a href="{{ route('panel.event_costs.use', array_filter(['event' => $id])) }}" class="underline">{{ __('event_costs.use.title') }}</a></p>
        @include('event_costs::partials.script')
    @endif
</x-layouts.panel>
