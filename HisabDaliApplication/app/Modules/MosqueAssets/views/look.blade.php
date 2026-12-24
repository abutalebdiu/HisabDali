{{-- M48.07 The yearly look over the things (/panel/mosque_assets/look). Needs $things, $rows, $today. Added by hand (batch 30). --}}
@php use App\Support\Display; $again = old('rows') !== null; @endphp
<x-layouts.panel :title="__('mosque_assets.nav.look')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mosque_assets.nav.look') }}</h1>
    @include('mosque_assets::partials.nav', ['at' => 'look'])
    @if ($things->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('mosque_assets.none.things') }} <a href="{{ route('panel.mosque_assets.create') }}" class="underline">{{ __('mosque_assets.buttons.add') }}</a></p>@else
        <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3"><p class="max-w-xl text-sm text-gray-600">{{ __('mosque_assets.look.help') }}</p><a href="{{ route('panel.mosque_assets.look.print') }}" class="btn-secondary">{{ __('mosque_assets.buttons.look_paper') }}</a></div>
        <form method="POST" action="{{ route('panel.mosque_assets.look.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf
            @error('rows')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($things as $a) @php $id = (string) $a->getKey(); $row = $rows[$id] ?? null; @endphp
                <li class="px-4 py-3"><label class="flex items-center gap-3"><input type="checkbox" name="rows[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($again && old("rows.$id.on"))><span class="min-w-0"><span class="block font-medium">{{ $a->name }}</span><span class="text-xs text-gray-600">{{ $row?->looked_on ? __('mosque_assets.look.last', ['date' => Display::date($row->looked_on)]) : __('mosque_assets.look.never') }}</span></span></label>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3"><x-form.number :name="'rows['.$id.'][pieces]'" :decimals="0" :label="__('mosque_assets.fields.pieces')" :value="$row?->pieces" /><x-form.select :name="'rows['.$id.'][condition]'" :label="__('mosque_assets.fields.condition')" :options="__('mosque_assets.conditions')" :value="$row?->condition" /><div class="col-span-2 sm:col-span-1"><x-form.text :name="'rows['.$id.'][kept_at]'" :label="__('mosque_assets.fields.kept_at')" :value="$row?->kept_at" maxlength="120" /></div></div></li>@endforeach</ul>
            <div class="card flex flex-wrap items-end justify-between gap-3"><x-form.date name="day" :label="__('mosque_assets.fields.looked_on')" :value="$today" required /><button type="submit" class="btn-primary w-full justify-center py-3 sm:w-auto">{{ __('mosque_assets.buttons.look_keep') }}</button></div>
        </form>
    @endif
</x-layouts.panel>
