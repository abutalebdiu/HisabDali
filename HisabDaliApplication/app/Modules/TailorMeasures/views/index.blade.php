{{-- M62.02 Customers whose measurements are kept (/panel/tailor_measures?q=…): names only, no figure and no mobile in full. Needs $words, $found, $rows, $months. Added by hand (batch 37). --}}
@php use App\Modules\SalonPackages\Support\Buyers; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('commerce.tailoring.measure.manage'); @endphp
<x-layouts.panel :title="__('tailor_measures.title')">
    @include('tailor_measures::partials.nav', ['at' => 'measures'])
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('tailor_measures.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('tailor_measures.intro', ['n' => Display::number($months)]) }}</p>
    <form method="GET" action="{{ route('panel.tailor_measures.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('tailor_measures.search') }}" aria-label="{{ __('tailor_measures.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($found !== null)
        @if ($found->isEmpty())<p class="mb-3 text-sm text-gray-600">{{ __('tailor_measures.nobody') }}</p>
        @else<ul class="card mb-4 max-w-xl divide-y divide-gray-100 !p-0">@foreach ($found as $party)<li><a href="{{ route('panel.tailor_measures.show', $party) }}" class="block px-4 py-3 hover:bg-gray-50">{{ Buyers::shown($party) }}</a></li>@endforeach</ul>@endif
    @endif
    @if ($may)
        <details class="card mb-4 max-w-xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-semibold">+ {{ __('tailor_measures.new_customer') }}</summary>
            <form method="POST" action="{{ route('panel.tailor_measures.customer') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <x-form.text name="name" :label="__('tailor_measures.fields.name')" :value="$found?->isEmpty() ? $words : null" maxlength="100" required /><x-form.mobile name="mobile" :label="__('tailor_measures.fields.mobile')" />
                @error('same_person')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
                <div><button type="submit" class="btn-primary">{{ __('tailor_measures.measure') }}</button></div>
            </form></details>
    @endif
    @if ($rows->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('tailor_measures.none') }}</p>
    @else
        <ul class="card max-w-xl divide-y divide-gray-100 !p-0">@foreach ($rows as $row)<li><a href="{{ route('panel.tailor_measures.show', $row->party_id) }}" class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span><span class="block font-medium">{{ $row->name }}</span><span class="block text-sm text-gray-600">{{ __('tailor_measures.sets', ['n' => Display::number($row->sets)]) }}</span></span><span class="shrink-0 text-sm text-gray-600">{{ Display::date(\Carbon\CarbonImmutable::parse($row->last_on)) }}</span></a></li>@endforeach</ul>
        <div class="mt-4 max-w-xl">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
