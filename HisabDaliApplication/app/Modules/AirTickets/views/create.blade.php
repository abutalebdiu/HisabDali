{{-- M44.04 Tickets sold (/panel/air_tickets/create?party=…): for whom, the journey, a box for each traveller, the money. Needs what AirTicketController::create() gives. Added by hand (batch 27). --}}
@php use App\Modules\AirTickets\Models\AirTicketSale; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('air_tickets.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.air_tickets.index') }}" class="btn-link !px-0">← {{ __('air_tickets.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('air_tickets.new') }}</h1>
    @include('air_tickets::partials.warnings')
    <form method="POST" action="{{ route('panel.air_tickets.store') }}" class="max-w-3xl" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        <section class="card mb-4">
            <h2 class="mb-2 font-semibold">{{ __('air_tickets.form.who') }}</h2>
            <x-form.select name="party_id" :label="__('air_tickets.fields.party_id')" :options="$parties" :value="$party?->getKey()" :help="__('air_tickets.form.customer_help')" />
            <details class="mt-3 text-sm" @if (filled(old('new_mobile')) || filled(old('new_name')) || $parties === []) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.form.customer_new') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="__('air_tickets.fields.new_name')" maxlength="100" /><x-form.mobile name="new_mobile" :label="__('air_tickets.fields.new_mobile')" /></div>
            </details>
        </section>

        <section class="card mb-4">
            <h2 class="mb-2 font-semibold">{{ __('air_tickets.form.flight') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><x-form.select name="airline_id" :label="__('air_tickets.fields.airline_id')" :options="$airlines" />
                    <details class="mt-1 text-sm" @if (filled(old('airline_name')) || $airlines === []) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.form.airline_new') }}</summary><div class="mt-2"><x-form.text name="airline_name" :label="__('air_tickets.fields.airline_name')" maxlength="80" /></div></details></div>
                <div><x-form.select name="supplier_id" :label="__('air_tickets.fields.supplier_id')" :options="$suppliers" :help="__('air_tickets.form.supplier_help')" />
                    <details class="mt-1 text-sm" @if (filled(old('supplier_name')) || $suppliers === []) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.form.supplier_new') }}</summary><div class="mt-2 grid gap-2"><x-form.text name="supplier_name" :label="__('air_tickets.fields.supplier_name')" maxlength="100" /><x-form.mobile name="supplier_mobile" :label="__('air_tickets.fields.supplier_mobile')" /></div></details></div>
            </div>
            <p class="help">{{ __('air_tickets.form.agency_rule') }}</p>
            <fieldset class="mt-3"><legend class="label">{{ __('air_tickets.fields.kind') }}</legend>
                <div class="flex flex-wrap gap-2">@foreach (AirTicketSale::KINDS as $kind)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="kind" value="{{ $kind }}" @checked(old('kind', 'one_way') === $kind) class="size-4 text-emerald-600">{{ __('air_tickets.kinds.'.$kind) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <x-form.text name="from_place" :label="__('air_tickets.fields.from_place')" maxlength="80" required />
                <x-form.text name="to_place" :label="__('air_tickets.fields.to_place')" maxlength="80" required />
                <x-form.date name="departs_on" :label="__('air_tickets.fields.departs_on')" />
                <x-form.date name="returns_on" :label="__('air_tickets.fields.returns_on')" :help="__('air_tickets.form.returns_help')" />
                <x-form.text name="pnr" :label="__('air_tickets.fields.pnr')" maxlength="20" autocapitalize="characters" />
                <x-form.date name="issued_on" :label="__('air_tickets.fields.issued_on')" :value="$today" required />
            </div>
            <details class="mt-3 text-sm" @if (filled(old('via')) || filled(old('group_id')) || filled(old('note'))) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.fields.via') }}, {{ __('air_tickets.one.group') }}, {{ __('air_tickets.fields.note') }}</summary>
                <div class="mt-2 grid gap-3"><x-form.text name="via" :label="__('air_tickets.fields.via')" maxlength="200" :help="__('air_tickets.form.via_help')" />
                    @if ($groups !== [])<x-form.select name="group_id" :label="__('air_tickets.fields.group_id')" :options="$groups" />@endif
                    <x-form.text name="note" :label="__('air_tickets.fields.note')" maxlength="300" /></div>
            </details>
        </section>

        @for ($i = 0; $i < $rows; $i++)
            <section class="card mb-4">
                <h2 class="mb-2 font-semibold">{{ __('air_tickets.form.row', ['n' => Display::number($i + 1)]) }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($travellers !== [])<x-form.select :name="'tickets['.$i.'][traveller_id]'" :label="__('air_tickets.fields.traveller_id')" :options="$travellers" :help="$i === 0 ? __('air_tickets.form.traveller_help') : null" />@endif
                    <x-form.text :name="'tickets['.$i.'][name]'" :label="__('air_tickets.fields.name')" maxlength="120" />
                    <x-form.text :name="'tickets['.$i.'][ticket_number]'" :label="__('air_tickets.fields.ticket_number')" maxlength="30" inputmode="numeric" :help="$i === 0 ? __('air_tickets.form.number_help') : null" />
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <x-form.number :name="'tickets['.$i.'][price]'" :label="__('air_tickets.fields.price')" :help="$i > 0 ? __('air_tickets.form.same') : null" />
                    <x-form.number :name="'tickets['.$i.'][cost]'" :label="__('air_tickets.fields.cost')" :help="$i === 0 ? __('air_tickets.form.cost_help') : null" />
                </div>
                <details class="mt-2 text-sm" @if (filled(old('tickets.'.$i.'.fare')) || $errors->hasAny(['tickets.'.$i.'.fare', 'tickets.'.$i.'.tax', 'tickets.'.$i.'.commission'])) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.form.parts') }}</summary>
                    <div class="mt-2 grid grid-cols-3 gap-2">@foreach (['fare', 'tax', 'commission'] as $part)<x-form.number :name="'tickets['.$i.']['.$part.']'" :label="__('air_tickets.fields.'.$part)" />@endforeach</div>
                    <p class="help">{{ __('air_tickets.form.parts_help') }}</p>
                </details>
            </section>
        @endfor
        @error('tickets')<p class="error mb-3">{{ $message }}</p>@enderror
        @if ($rows < $max)<p class="mb-4"><button type="submit" formaction="{{ route('panel.air_tickets.more') }}" class="btn-secondary">+ {{ __('air_tickets.form.more') }}</button></p>@endif
        @unless (Access::allows('service.travel.ticket.cost'))<p class="mb-3 text-sm text-gray-600">{{ __('air_tickets.form.cost_hidden') }}</p>@endunless
        @if ($errors->has('below_ok') || old('below_ok'))
            <div class="card mb-4 border-amber-300 bg-amber-50"><label class="flex items-start gap-2"><input type="checkbox" name="below_ok" value="1" class="mt-1 size-4" @checked(old('below_ok'))>{{ __('air_tickets.form.below_ok') }}</label>@error('below_ok')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        @include('salon_packages::partials.pay')
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('air_tickets.form.save') }}</button>
    </form>
</x-layouts.panel>
