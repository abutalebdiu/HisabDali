{{-- M42.01 Add or change a service or a package. Needs $service, $kinds, $whom, $singles, $own. Added by hand (batch 26). --}}
@php
    $new = ! $service->exists;
    $title = $new ? __($service->is_package ? 'salon_services.new_package' : 'salon_services.new') : __('salon_services.edit_title', ['name' => $service->label()]);
    $picked = \App\Support\TickBox::picked('parts', $own);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_services.index') }}" class="btn-link !px-0">← {{ __('salon_services.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}@unless ($new || $service->active) <span class="rounded-full bg-gray-100 px-2 py-0.5 text-sm font-normal text-gray-700">{{ __('salon_services.off_mark') }}</span>@endunless</h1>
    @if ($service->is_package && $singles->count() < 2)
        <p class="card text-gray-600">{{ __('salon_services.help.parts_few') }} <a href="{{ route('panel.salon_services.create') }}" class="underline">{{ __('salon_services.new') }}</a></p>
    @else
        <form method="POST" action="{{ $new ? route('panel.salon_services.store') : route('panel.salon_services.update', $service) }}" class="max-w-3xl" novalidate>
            @csrf @unless ($new) @method('PUT') @endunless
            @if ($service->is_package)<input type="hidden" name="is_package" value="1">@endif
            <section class="card mb-4 grid gap-4 sm:grid-cols-2">
                <x-form.text name="name_bn" :label="__('salon_services.fields.name_bn')" :value="$service->name_bn" required maxlength="120" />
                <x-form.text name="name_en" :label="__('salon_services.fields.name_en')" :value="$service->name_en" maxlength="120" />
                <x-form.select name="kind" :label="__('salon_services.fields.kind')" :options="$kinds" :value="$service->kind" required />
                <x-form.select name="for_whom" :label="__('salon_services.fields.for_whom')" :options="$whom" :value="$service->for_whom" required />
                <x-form.number name="price" :label="__('salon_services.fields.price')" :value="$service->price_paisa === null ? null : \App\Modules\Ledger\Support\Money::toTaka($service->price_paisa)" :help="__('salon_services.help.price')" />
                <x-form.number name="minutes" :decimals="0" :label="__('salon_services.fields.minutes')" :value="$service->minutes" required />
                <div class="sm:col-span-2"><x-form.checkbox name="price_from" :label="__('salon_services.fields.price_from')" :checked="$service->price_from" :help="__('salon_services.help.price_from')" /></div>
                @if ($service->is_package)
                    <fieldset class="sm:col-span-2"><legend class="label">{{ __('salon_services.fields.parts') }} <span class="text-red-600">*</span></legend>
                        {{ \App\Support\TickBox::mark('parts') }}
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($singles as $one)
                                <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50"><input type="checkbox" name="parts[]" value="{{ $one->getKey() }}" @checked(in_array((string) $one->getKey(), $picked, true)) class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600"> <span>{{ $one->label() }} <span class="block text-xs text-gray-600">{{ $one->priceText() }} · {{ $one->minutesText() }}</span></span></label>
                            @endforeach
                        </div>
                        <p class="help">{{ __('salon_services.help.parts') }}</p>
                        @error('parts')<p class="error">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
                <x-form.text name="note" :label="__('salon_services.fields.note')" :value="$service->note" maxlength="200" :help="__('salon_services.help.note')" />
                <x-form.number name="sort" :decimals="0" :label="__('salon_services.fields.sort')" :value="$service->sort" :help="__('salon_services.help.sort')" />
            </section>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
        @unless ($new)
            <section class="card mt-6 max-w-3xl">
                @if ($service->active)<p class="mb-2 text-sm text-gray-600">{{ __('salon_services.turn_off_help') }}</p>@endif
                <form method="POST" action="{{ route('panel.salon_services.'.($service->active ? 'off' : 'on'), $service) }}">@csrf<button type="submit" class="btn-secondary">{{ __($service->active ? 'salon_services.turn_off' : 'salon_services.turn_on') }}</button></form>
                @allowed('core.inventory.item.view')<p class="mt-3 text-sm"><a href="{{ route('panel.items.show', $service->item_id) }}" class="btn-link !px-0">{{ __('salon_services.item_page') }}</a></p>@endallowed
            </section>
        @endunless
    @endif
</x-layouts.panel>
