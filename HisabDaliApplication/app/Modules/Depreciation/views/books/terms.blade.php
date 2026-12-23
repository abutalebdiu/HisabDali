{{-- M33.05 Another rule for an asset, from the first day that is not posted. Needs $book, $term, $there, $closed, $from, $never, $proposal. Added by hand (batch 25). --}}
@php use App\Modules\Depreciation\Support\Books; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('depreciation.terms.title')">
    <a href="{{ route('panel.depreciation.books.show', $book) }}" class="btn-link !px-0">← {{ $book->asset->label() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.terms.title') }}</h1>
    <p class="text-sm text-gray-600">{{ __('depreciation.terms.now', ['rule' => Books::rule($term)]) }}</p>
    <p class="mb-4 text-sm text-gray-600">{{ __('depreciation.terms.from', ['date' => Display::date(CarbonImmutable::parse($from)), 'cost' => Money::signed($there['cost']), 'lost' => Money::signed($there['lost'])]) }}</p>
    <form method="POST" action="{{ route('panel.depreciation.books.change', $book) }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <section class="card space-y-4">
            @include('depreciation::partials.rule_fields')
            @if ($closed)<x-form.number name="opening" :label="__('depreciation.terms.older')" :help="__('depreciation.terms.older_help', ['date' => Display::date(CarbonImmutable::parse($closed))])" />@endif
            <x-form.text name="note" :label="__('depreciation.fields.note')" maxlength="200" />
        </section>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="agreed" value="1" class="mt-1"><span>{{ __('depreciation.check.agree') }}</span></label>
        @error('agreed')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary">{{ __('depreciation.terms.save') }}</button>
    </form>
    @include('depreciation::partials.hide')
</x-layouts.panel>
