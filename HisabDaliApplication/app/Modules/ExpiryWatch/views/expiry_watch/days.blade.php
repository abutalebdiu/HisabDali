{{-- M60.04 How long before the end the shop hears of it. Needs $set, $kinds. Written by hand (batch 37). --}}
<x-layouts.panel :title="__('expiry_watch.days.title')">
    <a href="{{ route('panel.expiry_watch.index') }}" class="btn-link !px-0">← {{ __('expiry_watch.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('expiry_watch.days.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('expiry_watch.days.help') }}</p>
    <form method="POST" action="{{ route('panel.expiry_watch.days.save') }}" class="card max-w-xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <div class="grid grid-cols-2 gap-4">
            @foreach ($kinds as $kind)<x-form.number :name="'days['.$kind.']'" :label="__('feed_goods.options.kind.'.$kind)" :value="$set['days'][$kind]" :decimals="0" required />@endforeach
        </div>
        <x-form.number name="again_days" :label="__('expiry_watch.days.again')" :value="$set['again_days']" :decimals="0" required />
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
