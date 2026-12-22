{{-- M21.03 The admin puts a product in front for nothing. Added by hand (batch 18). --}}
@php use App\Modules\Featured\Models\FeaturedListing; @endphp
<x-layouts.admin :title="__('featured.nav.create')">
    @include('featured::admin.nav', ['active' => 'create'])
    <h1 class="text-xl font-semibold">{{ __('featured.nav.create') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('featured.admin.free_help') }}</p>
    @unless ($on)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('featured.admin.off') }}</p>@endunless
    <form method="POST" action="{{ route('admin.featured.store') }}" class="card max-w-3xl" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.text name="product" :label="__('featured.fields.product')" required maxlength="300" :help="__('featured.admin.product_help')" /></div>
            <x-form.select name="place" :label="__('featured.fields.place')" required :options="__('featured.places')" />
            <x-form.date name="from" :label="__('featured.fields.from')" :value="FeaturedListing::today()" required />
            <x-form.number name="days" :label="__('featured.fields.days')" :value="7" :decimals="0" required />
            <x-form.text name="note" :label="__('featured.fields.note')" required maxlength="200" />
        </div>
        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('featured.admin.free_button') }}</button>
    </form>
</x-layouts.admin>
