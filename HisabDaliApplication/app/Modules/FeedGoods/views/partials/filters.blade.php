{{-- M60.01 What to show, for the list and for the lots. Needs $to (route name), $filters, $companies. Added by hand (batch 36). --}}
<form method="GET" action="{{ route($to) }}" class="mb-4 grid gap-2 sm:flex sm:flex-wrap sm:items-center print:hidden" role="search">
    <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('ui.search_placeholder') }}" class="input sm:max-w-56" aria-label="{{ __('ui.search') }}">
    <select name="kind" class="input sm:max-w-44" aria-label="{{ __('feed_goods.fields.kind') }}"><option value="">{{ __('feed_goods.all') }}</option>@foreach ((array) __('feed_goods.options.kind') as $key => $word)<option value="{{ $key }}" @selected($filters['kind'] === $key)>{{ $word }}</option>@endforeach</select>
    @if ($companies !== [])<select name="company" class="input sm:max-w-56" aria-label="{{ __('feed_goods.fields.company_name') }}"><option value="">{{ __('feed_goods.any_company') }}</option>@foreach ($companies as $key => $name)<option value="{{ $key }}" @selected($filters['company'] === (string) $key)>{{ $name }}</option>@endforeach</select>@endif
    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="cool" value="1" class="h-5 w-5 accent-emerald-600" @checked($filters['cool'])> {{ __('feed_goods.cool') }}</label>
    <button type="submit" class="btn-secondary">{{ __('feed_goods.filter') }}</button>
    @if (array_filter($filters) !== [])<a href="{{ route($to) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
</form>
