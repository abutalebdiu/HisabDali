{{-- M50.01 Somebody becomes owner or tenant of a flat. Needs $flat, $kind, $there, $key, $today, $known, $owed. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\TickBox; $ask = session('ask'); $title = __('flats.in.title.'.$kind, ['flat' => $flat->label()]); $names = $there->map(fn ($p) => $p->party?->name)->implode(', '); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.flats.show', $flat) }}" class="btn-link !px-0">← {{ $flat->label() }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($owed > 0)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('flats.in.owes', ['sum' => SheetList::sum($owed)]) }}</p>@endif
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.flats.in.store', [$flat, $kind]) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        <x-form.text name="name" :label="__('flats.fields.name')" required maxlength="100" />
        @if ($ask === 'again')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="again" value="1" class="h-5 w-5"> {{ __('flats.in.again') }}</label>@endif
        <x-form.mobile name="mobile" :label="__('flats.fields.mobile')" />
        @if ($ask === 'same')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="same" value="1" class="h-5 w-5"> {{ __('flats.in.same') }}</label>@endif
        @if ($known !== [])<details @if (old('party_id') || $errors->has('party_id')) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('flats.in.pick') }}</summary><div class="mt-2"><x-form.select name="party_id" :label="__('flats.fields.party_id')" :options="$known" :help="__('flats.in.pick_help')" /></div></details>@endif
        <x-form.date name="from" :label="__('flats.fields.from')" :value="$today" />
        @if ($there->isNotEmpty())<label class="flex items-start gap-2">{{ TickBox::mark('replace') }}<input type="checkbox" name="replace" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('replace', true))> <span>{{ __('flats.in.replace.'.$kind, ['names' => $names]) }}<span class="help block">{{ __('flats.in.replace_help'.($kind === 'tenant' ? '_tenant' : '')) }}</span></span></label>@endif
        @error('replace')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($kind === 'tenant')<label class="flex items-center gap-2">{{ TickBox::mark('payer') }}<input type="checkbox" name="payer" value="tenant" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('payer', true))> {{ __('flats.in.payer') }}</label>@endif
        <label class="flex items-center gap-2">{{ TickBox::mark('sms_ok') }}<input type="checkbox" name="sms_ok" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('sms_ok'))> {{ __('flats.in.sms_ok') }}</label>
        <p class="help">{{ __('flats.in.nid') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.flats.show', $flat) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
