{{-- M20.03 The limits of reviews (/admin/reviews/settings). Needs $settings, $defaults. Added by hand (batch 17). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('shop_review.settings.title')">
    <a href="{{ route('admin.reviews.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('shop_review.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('shop_review.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_review.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.reviews.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('shop_review.settings.fields') as $key => $label)
            <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('shop_review.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('shop_review.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
