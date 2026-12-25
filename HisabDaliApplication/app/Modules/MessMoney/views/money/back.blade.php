{{-- M54.04 Money paid back to a member. Needs $members, $places, $today, $key, $one, $now (party id => paisa). Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; $w = fn (string $k, array $v = []) => __('mess_money.back.'.$k, $v);
    $gets = fn ($m) => max(0, $now[$m->party_id] ?? 0); $options = $members->sortByDesc($gets)->mapWithKeys(fn ($m) => [$m->getKey() => $m->name().' · '.\App\Modules\MessMoney\Support\MemberAccount::said($now[$m->party_id] ?? 0)])->all(); $first = $members->firstWhere(fn ($m) => $m->getKey() === $one);
@endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_money.index') }}" class="btn-link !px-0">← {{ __('mess_money.money.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-4 text-sm text-gray-600">{{ $w('intro') }}</p>
    <form method="POST" action="{{ route('panel.mess_money.back.store') }}" class="card max-w-2xl space-y-5" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <div><x-form.select name="member" :label="__('mess_money.fields.member')" :value="$one" :options="$options" required />@if ($first !== null)<p class="help">{{ $w('now', ['sum' => Money::show($gets($first))]) }}</p>@endif</div>
        <x-form.number name="sum" :label="__('mess_money.form.sum')" :value="$first !== null && $gets($first) > 0 ? Money::toTaka($gets($first)) : null" required class="text-2xl" />
        @if ($errors->has('over') || old('over'))<div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p>{{ $errors->first('over') }}</p><label class="mt-1 flex items-center gap-2"><input type="checkbox" name="over" value="1" class="h-5 w-5" @checked(old('over'))> {{ $w('over') }}</label></div>@endif
        <x-form.select name="account" :label="$w('account')" :value="array_key_first($places)" :options="$places" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="__('mess_money.form.day')" :value="$today" :max="$today" required /><x-form.text name="words" :label="__('mess_money.give.words')" maxlength="200" /></div>
        <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('save') }}</button>
    </form>
</x-layouts.panel>
