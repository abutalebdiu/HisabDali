{{-- M33.05 An asset sold, given up or lost. Needs $book, $there, $stop, $today, $done, $money, $parties. Added by hand (batch 25). --}}
@php use App\Modules\Depreciation\Models\AssetDisposal; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; use Illuminate\Support\Str; $kindNow = old('kind', AssetDisposal::SOLD); @endphp
<x-layouts.panel :title="__('depreciation.sell.title')">
    <a href="{{ route('panel.depreciation.books.show', $book) }}" class="btn-link !px-0">← {{ $book->asset->label() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.sell.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('depreciation.sell.now', ['cost' => Money::signed($there['cost']), 'value' => Money::signed($there['cost'] - $there['lost'])]) }}</p>
    @if ($stop)
        <div class="card max-w-2xl border-amber-200 bg-amber-50 text-sm" role="alert"><p>{{ $stop['words'] }}</p><a href="{{ $stop['post'] ? route('panel.depreciation.runs.index') : route('panel.depreciation.books.show', $book) }}" class="btn-primary mt-2">{{ __($stop['post'] ? 'depreciation.see_and_post' : 'depreciation.sell.back') }}</a></div>
    @else
        <form method="POST" action="{{ route('panel.depreciation.disposals.store', $book) }}" class="card max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key') ?? Str::uuid() }}">
            <fieldset><legend class="label">{{ __('depreciation.fields.kind') }}</legend><div class="flex flex-wrap gap-4 text-sm">@foreach (AssetDisposal::KINDS as $kind)<label class="flex items-center gap-2"><input type="radio" name="kind" value="{{ $kind }}" @checked($kindNow === $kind)> {{ __('depreciation.kinds.'.$kind) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.date name="gone_on" :label="__('depreciation.fields.gone_on')" :value="$today" max="{{ $today }}" required :help="$book->lines->isEmpty() ? null : __('depreciation.sell.after', ['date' => Display::date(CarbonImmutable::parse($done))])" />
            <div class="grid gap-4 sm:grid-cols-2" data-show-for="sold">
                <x-form.number name="price" :label="__('depreciation.fields.price')" />
                <x-form.number name="received" :label="__('depreciation.fields.received')" :help="__('depreciation.help.received')" />
                <x-form.select name="payment_account_id" :label="__('depreciation.fields.received_in')" :options="$money" :value="array_key_first($money)" />
                <x-form.select name="party_id" :label="__('depreciation.fields.buyer')" :options="$parties" :help="__('depreciation.help.buyer')" />
            </div>
            <x-form.text name="why" :label="__('depreciation.fields.why')" maxlength="200" :help="__('depreciation.help.why')" />
            <button type="submit" class="btn-primary">{{ __('depreciation.create.look') }}</button>
        </form>
        @include('depreciation::partials.hide')
    @endif
</x-layouts.panel>
