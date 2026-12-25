{{-- M55.05 The advance on the page of a tenant. Needs $tenancy. Added by hand (batch 34). --}}
@php
    use App\Modules\RentAdvances\Support\Advances; use App\Modules\RentTerms\Support\TermWords; use App\Support\Access\Access;
    $row = Advances::row($tenancy); $can = Access::allows('home.rent.advance.manage'); $behind = $can ? Advances::behind($tenancy) : null;
@endphp
@if ($behind)@include('rent_advances::partials.behind')@endif
<section class="card"><div class="flex flex-wrap items-center justify-between gap-2"><div><h2 class="font-semibold">{{ __('rent_advances.singular') }}</h2><p class="text-lg font-semibold">{{ TermWords::sum($row->held) }}</p>@if ($row->left > 0)<p class="text-sm text-amber-800">{{ __('rent_advances.left', ['sum' => TermWords::sum($row->left)]) }}</p>@endif @if ($row->held > 0)<p class="text-sm text-gray-600">{{ __('rent_advances.not_income') }}</p>@endif</div>
    <p class="flex flex-wrap gap-2"><a href="{{ route('panel.rent_advances.show', $tenancy) }}" class="btn-secondary">{{ __($can && $row->held === 0 ? 'rent_advances.take.short' : 'rent_advances.look') }}</a>@if (! $tenancy->isNow())<a href="{{ route('panel.rent_advances.settle', $tenancy) }}" class="btn-secondary">{{ __('rent_advances.settle.title') }}</a>@endif</p></div></section>
