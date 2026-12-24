{{-- M53.02 Money a member puts into the purse of the family, or correcting it. Needs $voucher, $rights, $old, $places, $members, $key, $today. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; $w = fn (string $k) => __('family.giving.'.$k); $title = $w($voucher === null ? 'title' : 'edit'); @endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-1 text-xl font-semibold">{{ $title }}</h1><p class="mb-4 text-sm text-gray-600">{{ $w('intro') }}</p>
    <form method="POST" action="{{ $voucher === null ? route('panel.family_costs.give.store') : route('panel.family_costs.update', $voucher) }}" class="card max-w-2xl space-y-4" novalidate>@csrf @if ($voucher !== null) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="__('family.form.sum')" :value="$voucher === null ? null : Money::toTaka((int) $voucher->total_paisa)" required class="text-2xl" />
        <x-form.select name="account" :label="$w('account')" :value="$old['account'] ?? array_key_first($places)" :options="$places" required />
        @if ($members !== [])<x-form.select name="by" :label="$w('by')" :value="$old['by']" :options="$members" required />@endif
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="__('family.form.day')" :value="$old['day']" :max="$today" required /><x-form.text name="words" :label="__('family.form.words')" :value="$voucher?->notes" maxlength="200" /></div>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button><a href="{{ route('panel.family_costs.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($voucher !== null) @include('family::partials.undo') @endif
</x-layouts.panel>
