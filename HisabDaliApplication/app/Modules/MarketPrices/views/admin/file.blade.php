{{-- M29.01 Prices out of a file. Needs $files, $formKey; session price_faults. Added by hand (batch 25). --}}
@php use App\Support\Display; $faults = session('price_faults', []); @endphp
<x-layouts.admin :title="__('market_prices.file.title')">
    @include('market_prices::partials.nav', ['active' => 'file'])
    <h1 class="text-xl font-semibold">{{ __('market_prices.file.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('market_prices.file.text') }}</p>
    @if ($faults !== [])
        <section class="mb-4 max-w-3xl rounded-lg bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
            <h2 class="font-semibold">{{ __('market_prices.file.faults', ['count' => Display::number(session('price_faults_count'))]) }}</h2>
            <ul class="mt-2 space-y-1">@foreach ($faults as $fault)<li>{{ __('market_prices.file.row', ['row' => Display::number($fault['row'])]) }} {{ $fault['text'] }}</li>@endforeach</ul>
        </section>
    @endif
    <p class="mb-4"><a href="{{ route('admin.market_prices.template') }}" class="btn-secondary">{{ __('market_prices.file.template') }}</a></p>
    @allowed('admin.market_price.update')
    <form method="POST" action="{{ route('admin.market_prices.file.save') }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}">
        <div><label for="file" class="label">{{ __('market_prices.fields.file') }}</label><input type="file" id="file" name="file" accept=".csv,.txt,.xlsx" class="input">
            <p class="help">{{ __('market_prices.file.help') }}</p>@error('file')<p class="error">{{ $message }}</p>@enderror</div>
        @if (session('price_far'))<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="far_ok" value="1" class="mt-0.5 size-4"> <span>{{ __('market_prices.file.far_ok', ['count' => Display::number(session('price_far'))]) }}</span></label>@endif
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('market_prices.file.save') }}</button><button type="submit" name="look" value="1" class="btn-secondary">{{ __('market_prices.file.look') }}</button></div>
    </form>
    @endallowed
    @if ($files->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ __('market_prices.file.last') }}</h2>
        <ul class="card max-w-3xl space-y-1 text-sm">@foreach ($files as $file)<li>{{ Display::date($file->created_at->timezone('Asia/Dhaka')) }}: {{ $file->name }}, {{ __('market_prices.file.count', ['count' => Display::number($file->rows)]) }}@if ($file->user) ({{ $file->user->name }})@endif</li>@endforeach</ul>
    @endif
</x-layouts.admin>
