{{--
    M03.10 আমার ঠিকানা (/account/addresses): the person's saved addresses, the
    default first, with change, make default and delete. In the shape of "php artisan
    hisab:crud addresses", written by hand (batch 13) for the website's
    account area. Needs: $addresses, $full, $max.
--}}
@php use App\Support\Display; $lang = app()->getLocale() === 'en' ? 'en' : 'bn'; @endphp
<x-layouts.site :title="__('addresses.title')">
    @include('site.partials.page-head', ['heading' => __('addresses.title'), 'intro' => __('addresses.intro'), 'parent' => [__('addresses.back'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @include('profile::partials.nav', ['active' => 'addresses'])

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">{{ __($full ? 'addresses.full' : 'addresses.limit_note', ['max' => Display::number($max)]) }}</p>
            @unless ($full)
                <a href="{{ route('account.addresses.create') }}" class="btn-primary h-11 justify-center">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('addresses.add') }}</a>
            @endunless
        </div>

        <ul class="mt-4 grid gap-4 sm:grid-cols-2">
            @forelse ($addresses as $address)
                @php $name = $address->names()[$lang]; @endphp
                <li class="card flex flex-col gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-gray-900">{{ $name }} @if ($address->is_default)<span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('addresses.default') }}</span>@endif</p>
                        <p class="mt-1 break-words text-sm text-gray-600">{{ Display::digits($address->address_line) }}</p>
                        <p class="text-sm text-gray-600">{{ $address->areaLabel() }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('account.addresses.edit', $address->id) }}" class="btn-secondary h-10">{{ __('addresses.edit_short') }}</a>
                        @unless ($address->is_default)
                            <form method="POST" action="{{ route('account.addresses.default', $address->id) }}">@csrf<button type="submit" class="btn-secondary h-10">{{ __('addresses.make_default') }}</button></form>
                        @endunless
                        <form method="POST" action="{{ route('account.addresses.destroy', $address->id) }}" onsubmit="return confirm(@js(__('addresses.delete_confirm', ['label' => $name])))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-secondary h-10 !text-red-700">{{ __('addresses.delete') }}</button>
                        </form>
                    </div>
                </li>
            @empty
                <li class="rounded-xl border border-dashed border-gray-300 p-5 text-sm text-gray-600 sm:col-span-2">{{ __('addresses.empty') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.site>
