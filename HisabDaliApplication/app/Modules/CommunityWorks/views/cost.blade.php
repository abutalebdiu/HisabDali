{{-- M50.04, M51.03 The short form of a cost on a work. Needs what WorkController::cost() gives. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('community_works.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $work->name.': '.$w('cost'); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $to('show', $work) }}" class="btn-link !px-0">← {{ $work->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($type === \App\Modules\CommunityWorks\Support\Works::PROGRAM)<p class="help mb-3 max-w-2xl">{{ $w('no_name') }}</p>@endif
    <form method="POST" action="{{ $to('cost.store', $work) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="amount" :label="$f('amount')" class="text-lg" required />
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" :value="(string) array_key_first($headings)" required />
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
            @include('funds::partials.pick', ['selected' => $work->fund_id])
        </div>
        <x-form.text name="words" :label="$f('words')" maxlength="300" :help="$t('words_help')" />
        @if ($suppliers !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$suppliers" />@endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
