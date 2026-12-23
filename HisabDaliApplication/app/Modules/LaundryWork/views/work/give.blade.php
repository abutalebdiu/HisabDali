{{-- M43.03 Handing over at the counter: the pieces, who took them, the bill and the money in one press. Needs what LaundryHandoverController::create gives. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryWork\Support\WorkSteps; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access;
    $here = $order->pieces->reject(fn ($p) => in_array($p->state, ['given', 'missing'], true));
    $ticked = is_array(old('pieces')) ? old('pieces') : $here->where('state', 'done')->map(fn ($p) => (string) $p->getKey())->all();
    $can = $figures['billed'] || $takes;
@endphp
<x-layouts.panel :title="__('laundry_work.give.title', ['n' => $order->number()])">
    <a href="{{ route('panel.laundry_work.show', $order) }}" class="btn-link !px-0">← {{ __('laundry_work.order', ['n' => $order->number()]) }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.give.title', ['n' => $order->number()]) }}</h1>
    <p class="mb-3 text-gray-700">{{ $order->name() }}</p>
    @error('work')<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror
    @if ($trip !== null)<p class="mb-4 max-w-2xl rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('laundry_work.give.trip', ['number' => $trip->number()]) }}@allowed('service.laundry.trip.view') <a href="{{ route('panel.laundry_trips.show', $trip) }}" class="btn-link">{{ __('laundry_work.look') }}</a>@endallowed</p>@endif
    @if ($here->isEmpty())
        <p class="card text-gray-600">{{ __('laundry_work.give.none') }}</p>
    @else
    <form method="POST" action="{{ route('panel.laundry_work.give.store', $order) }}" class="max-w-2xl" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('laundry_work.give.which') }}</h2>
            @error('pieces')<p class="error">{{ $message }}</p>@enderror
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($here as $piece)
                    <li class="flex items-start gap-3 py-2"><input type="checkbox" id="g_{{ $piece->no }}" name="pieces[]" value="{{ $piece->getKey() }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $piece->getKey(), $ticked, true))><label for="g_{{ $piece->no }}" class="grow"><span class="font-medium">{{ $piece->tagText() }}</span> {{ $piece->line?->label() ?? $piece->garment?->label() }}@if ($piece->state !== 'done')<span class="block text-xs text-amber-900">{{ __('laundry_work.give.not_done', ['where' => WorkSteps::where($piece)]) }}</span>@endif</label></li>
                @endforeach
            </ul>
            @if ($order->pieces->contains('state', 'missing'))<p class="mt-2 text-sm text-amber-900">{{ __('laundry_work.give.missing', ['tags' => $order->pieces->where('state', 'missing')->map(fn ($p) => $p->tagText())->implode(', ')]) }}</p>@endif
            <div class="mt-3"><x-form.text name="person" :label="__('laundry_work.fields.person')" :help="__('laundry_work.give.person_help')" maxlength="100" autocomplete="off" /></div>
        </section>

        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('laundry_work.give.money') }}</h2>
            <dl class="mt-1 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
                <dt class="text-gray-600">{{ __('laundry_work.give.total') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['total']) }}</dd>
                @if ($figures['paid'] > 0)<dt class="text-gray-600">{{ __('laundry_work.give.paid') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['paid']) }}</dd>@endif
                @if ($credit > 0)<dt class="text-gray-600">{{ __('laundry_work.give.credit') }}</dt><dd class="text-right tabular-nums">{{ Money::show($credit) }}</dd>@endif
                <dt class="font-semibold">{{ __('laundry_work.give.due') }}</dt><dd class="text-right text-base font-semibold tabular-nums">{{ Money::show(max(0, $figures['due'] - $credit)) }}</dd>
            </dl>
            @if (! $figures['billed'])<p class="help">{{ __($can ? 'laundry_work.give.bill_now' : 'laundry_work.errors.no_bill_right') }}@if ($can && Route::has('panel.laundry_bills.create')) <a href="{{ route('panel.laundry_bills.create', ['order' => $order->getKey()]) }}" class="btn-link !px-0">{{ __('laundry_work.give.bill_page') }}</a>@endif</p>@endif
        </section>

        @if ($takes && $figures['due'] - $credit > 0)
            @include('laundry_bills::partials.pay', ['help' => __('laundry_work.give.pay_help')])
            @if ($order->party_id === null)
                <details class="card mb-4" @if ($errors->hasAny(['new_name', 'new_mobile', 'party_id']) || old('new_mobile')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_work.give.on_account') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __('laundry_work.give.on_account_help') }}</p>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="__('laundry_work.fields.new_name')" :value="$order->customer_name" maxlength="100" /><x-form.mobile name="new_mobile" :label="__('laundry_work.fields.new_mobile')" :value="$order->mobile" /></div>
                    @error('party_id')<p class="error">{{ $message }}</p>@enderror
                </details>
            @endif
        @endif
        @if ($can)<button type="submit" class="btn-primary w-full sm:w-auto">{{ __('laundry_work.give.button') }}</button>@endif
    </form>
    @endif
</x-layouts.panel>
