{{-- M16.04 Saved products at HisabDali (/admin/wishlists): the limits and what is saved most. Needs $settings, $defaults, $most. Added by hand (batch 17). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('wishlist.admin.title')">
    <h1 class="text-xl font-semibold">{{ __('wishlist.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('wishlist.admin.intro') }}</p>
    <form method="POST" action="{{ route('admin.wishlists.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (['max', 'drop_percent'] as $key)
            <x-form.number :name="$key" :label="__('wishlist.admin.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('wishlist.admin.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2"><x-form.checkbox name="tell_news" :label="__('wishlist.admin.fields.tell_news')" :checked="$settings['tell_news'] === 1" :disabled="! $may" /></div>
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('wishlist.admin.only_super') }}</p>@endif</div>
    </form>

    <h2 class="mt-6 mb-2 font-semibold">{{ __('wishlist.admin.most') }}</h2>
    @if ($most->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('wishlist.admin.none') }}</p>
    @else
        <div class="card max-w-3xl overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('wishlist.admin.product') }}</th><th>{{ __('wishlist.admin.seller') }}</th><th class="text-right">{{ __('wishlist.admin.people') }}</th></tr></thead>
                <tbody>@foreach ($most as $row)<tr><td>{{ $row['listing']->title() }}</td><td>{{ $row['listing']->business?->name }}</td><td class="text-right">{{ Display::number($row['n']) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
