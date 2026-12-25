{{-- M54.04 Money of several members at once. Needs $members, $places, $today, $key, $one (member id to begin with). Added by hand (batch 33). --}}
@php $w = fn (string $k) => __('mess_money.give.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_money.index') }}" class="btn-link !px-0">← {{ __('mess_money.money.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-4 text-sm text-gray-600">{{ $w('intro') }}</p>
    <form method="POST" action="{{ route('panel.mess_money.give.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'sums', 'member'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <ul class="divide-y divide-gray-100">@foreach ($members->sortByDesc(fn ($m) => $m->getKey() === $one) as $m)
            <li class="flex items-center justify-between gap-3 py-2"><label for="s{{ $loop->index }}" class="min-w-0 flex-1">{{ $m->name() }}@unless ($m->isHere())<span class="block text-xs text-gray-600">{{ $w('left') }}</span>@endunless</label>
                <span class="w-36"><input type="text" id="s{{ $loop->index }}" name="sums[{{ $m->getKey() }}]" value="{{ old('sums.'.$m->getKey()) }}" inputmode="decimal" class="input text-right text-lg" placeholder="৳" @if ($m->getKey() === $one) autofocus @endif>@error('sums.'.$m->getKey())<span class="error">{{ $message }}</span>@enderror</span></li>
        @endforeach</ul>
        <x-form.select name="account" :label="$w('account')" :value="array_key_first($places)" :options="$places" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="__('mess_money.form.day')" :value="$today" :max="$today" required /><x-form.text name="words" :label="$w('words')" maxlength="200" /></div>
        <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('save') }}</button>
    </form>
</x-layouts.panel>
