{{-- M72.03 What was agreed with a sardar for a season: add or change (/panel/brick_deals/create, /{deal}/edit). Needs what BrickDealController gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; $f = fn (string $k) => __('brick_dadons.fields.'.$k); $w = fn (string $k) => __('brick_dadons.deal.'.$k); @endphp
<x-layouts.panel :title="$w($deal->exists ? 'edit' : 'add')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w($deal->exists ? 'edit' : 'add') }}</h1>
    @include('brick_dadons::partials.nav', ['at' => 'sardars'])
    @if (! $deal->exists && $seasons === [])<p class="card max-w-3xl">{{ __('brick_dadons.no_season') }} @allowed('commerce.brick.season.manage')<a href="{{ route('panel.brick_seasons.create') }}" class="btn-link !px-0">{{ __('brick_dadons.to_season') }}</a>@endallowed</p>
    @elseif (! $deal->exists && $sardars === [])<p class="card max-w-3xl">{{ __('brick_dadons.nobody') }} <a href="{{ route('panel.brick_sardars.create') }}" class="btn-link !px-0">+ {{ __('brick_sardars.singular') }}</a></p>
    @else
        <form method="POST" action="{{ $deal->exists ? route('panel.brick_deals.update', $deal) : route('panel.brick_deals.store') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>@csrf @if ($deal->exists)@method('PUT')
                <p class="font-semibold sm:col-span-2">{{ $deal->sardar?->party?->name }} · {{ $deal->season?->name }} · {{ $deal->workLabel() }}</p>
                @error('operation_id')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
            @else
                <x-form.select name="sardar_id" :label="$f('sardar_id')" :options="$sardars" :value="$sardar?->getKey()" required /><x-form.select name="operation_id" :label="$f('operation_id')" :options="$seasons" :value="$season" required />
                <x-form.select name="work" :label="$f('work')" :options="__('brick_sardars.options.works')" :value="$sardar?->works[0] ?? 'raw'" required />
            @endif
            @if ($setsRate)<x-form.number name="rate" :label="$f('rate')" :value="$deal->rate_paisa === null ? null : Money::toTaka($deal->rate_paisa)" :help="$w('rate_help')" />@else<p class="text-sm text-gray-600">{{ $w('rate_hidden') }}</p>@endif
            <x-form.number name="people" :label="$f('people')" :value="$deal->exists ? $deal->people : $sardar?->people" :decimals="0" /><x-form.date name="agreed_on" :label="$f('agreed_on')" :value="$deal->agreed_on?->toDateString() ?? $today" required />
            <div class="sm:col-span-2"><x-form.textarea name="words" :label="$f('deal_words')" :value="$deal->words" maxlength="1000" rows="3" /></div>
            <div class="flex gap-2 sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $sardar ? route('panel.brick_sardars.show', $sardar) : route('panel.brick_sardars.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
        @if ($deal->exists && ($setsRate || $deal->rate_paisa === null))<form method="POST" action="{{ route('panel.brick_deals.destroy', $deal) }}" class="mt-3">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0">{{ $w('delete') }}</button></form>@endif
    @endif
</x-layouts.panel>
