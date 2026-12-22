{{-- M15.14 A new vehicle or big machine. Added by hand (batch 17). --}}
<x-layouts.panel :title="__('ui.add_new', ['item' => __('big_listings.singular')])">
    <a href="{{ route('panel.big_listings.index') }}" class="btn-link !px-0 text-sm">← {{ __('big_listings.title') }}</a>
    <h1 class="mt-1 mb-4 text-xl font-semibold">{{ __('ui.add_new', ['item' => __('big_listings.singular')]) }}</h1>
    <form method="POST" action="{{ route('panel.big_listings.store') }}" novalidate>
        @csrf
        @include('big_listings::panel._form')
        <p class="help mt-4">{{ __('big_listings.help.photos_next') }}</p>
        <div class="mt-2 flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.big_listings.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
