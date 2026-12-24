{{-- M49.01 Take the admission fee or money for shares; below it shares of the old book. Needs what ShareController::take gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $f = fn (string $k) => __('coop_members.fields.'.$k); $see = Access::allows('community.association.member.view'); @endphp
<x-layouts.panel :title="$w('take.title')">
    @if ($see)<p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a></p>@endif
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('take.title') }}</h1>
    <p class="mb-4 text-gray-700"><strong>{{ $party->name }}</strong> · {{ $w('take.now', ['n' => Display::number($shares['count']), 'sum' => Money::show($shares['paisa'])]) }}@if ($shares['due'] > 0) · <span class="text-amber-800">{{ $w('take.due', ['sum' => Money::show($shares['due'])]) }}</span>@endif</p>
    @unless ($now)<p class="alert-error max-w-2xl">{{ $w('errors.not_member', ['name' => $party->name]) }}</p>
    @else
        <form method="POST" action="{{ route('panel.coop_members.take.store', $party) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
            <x-form.number name="fee" :label="$f('fee')" :value="$feeLeft ? Money::toTaka($feeLeft) : null" :help="$feeLeft === null ? null : ($feeLeft > 0 ? $w('take.fee_left', ['sum' => Money::show($feeLeft)]) : $w('take.fee_none'))" />
            @if ($price !== null)<x-form.number name="count" :decimals="0" :label="$f('count')" :help="$w('take.price_now', ['sum' => Money::show($price)])" />
            @else<p class="text-sm text-gray-600">{{ $w('take.no_price') }} @allowed('community.association.share.manage')<a href="{{ route('panel.coop_members.settings') }}" class="underline">{{ $w('take.set_price') }}</a>@endallowed</p>@endif
            @if ($shares['due'] > 0 || ($settings['share_parts'] && $price !== null))<x-form.number name="paid" :label="$f('paid')" :value="$shares['due'] > 0 ? Money::toTaka($shares['due']) : null" :help="$w('help.paid')" />@endif
            <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="$f('day')" :value="$today" required /></div>
            <x-form.text name="note" :label="$f('note')" maxlength="200" />
            <button type="submit" class="btn-primary">{{ $w('take.save') }}</button>
        </form>
        @if ($mayOld)
            <details id="old" class="card mt-4 max-w-2xl" @if ($errors->hasAny(['old_count', 'old_paid', 'old_day', 'old_key'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('take.old_title') }}</summary>
                <p class="mt-2 text-sm text-gray-700">{{ $w('help.old') }}</p>
                <form method="POST" action="{{ route('panel.coop_members.old.store', $party) }}" class="mt-3 space-y-3" novalidate autocomplete="off">@csrf <input type="hidden" name="old_key" value="{{ old('old_key', $oldKey) }}">
                    <div class="grid gap-4 sm:grid-cols-3"><x-form.number name="old_count" :decimals="0" :label="$f('count')" required /><x-form.number name="old_paid" :label="$f('old_paid')" required /><x-form.date name="old_day" :label="$f('day')" :value="$today" required /></div>
                    <button type="submit" class="btn-secondary">{{ $w('take.old_save') }}</button></form></details>
        @endif
    @endunless
</x-layouts.panel>
