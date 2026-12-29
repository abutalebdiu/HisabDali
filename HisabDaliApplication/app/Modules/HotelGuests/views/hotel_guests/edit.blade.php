{{-- M69.03 What was written of a guest is put right, or taken away. Started by hisab:crud hotel_guests, then by hand (batch 41). --}}
<x-layouts.panel :title="__('hotel_guests.change')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-link !px-0">← {{ $title }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hotel_guests.change') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.hotel_guests.update', $guest) }}" class="card max-w-3xl" novalidate>@csrf @method('PUT')
        @include('hotel_guests::hotel_guests._form', ['at' => '', 'name' => null])
        @include('hotel_guests::partials.privacy')
        <div class="mt-4 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @if (! $guest->is_first && $stay->isOpen())
        <details class="card mt-4 max-w-3xl"><summary class="cursor-pointer text-sm text-red-700">{{ __('hotel_guests.stay.remove') }}</summary><p class="help mt-2">{{ __('hotel_guests.stay.remove_help') }}</p>
            <form method="POST" action="{{ route('panel.hotel_guests.destroy', $guest) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('hotel_guests.stay.remove') }}</button></form></details>
    @endif
</x-layouts.panel>
