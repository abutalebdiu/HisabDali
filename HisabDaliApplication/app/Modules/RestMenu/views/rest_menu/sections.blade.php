{{-- M82.01 The parts of the menu in the house's own words. Needs $sections (with dishes_count). Added by hand (batch 46). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_menu.nav.sections')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('rest_menu.nav.sections') }}</h1>
    @include('rest_menu::partials.nav', ['at' => 'sections'])
    @foreach ([...$sections, null] as $s)
        <div class="card mb-3 max-w-3xl">
            @if ($s === null)<h2 class="mb-2 font-semibold">{{ __('rest_menu.new_section') }}</h2>@endif
            <form method="POST" action="{{ $s ? route('panel.rest_menu.sections.update', $s) : route('panel.rest_menu.sections.store') }}" class="flex flex-wrap items-end gap-3" novalidate>
                @csrf @if ($s) @method('PUT') @endif
                @php $id = $s?->getKey() ?? 'new'; @endphp
                <div class="min-w-40 flex-1"><label class="label" for="name_{{ $id }}">{{ __('rest_menu.fields.section') }}</label><input class="input" id="name_{{ $id }}" name="name" value="{{ $s?->name }}" maxlength="60" required></div>
                <div class="w-24"><label class="label" for="sort_{{ $id }}">{{ __('rest_menu.fields.sort') }}</label><input class="input" id="sort_{{ $id }}" name="sort" value="{{ $s ? Display::number($s->sort) : '' }}" inputmode="numeric" autocomplete="off"></div>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="hidden" name="kitchen" value="0"><input type="checkbox" name="kitchen" value="1" class="h-5 w-5" @checked($s === null || $s->kitchen)> {{ __('rest_menu.fields.kitchen') }}</label>
                <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
            </form>
            @if ($s)<div class="mt-2 flex items-center justify-between gap-3 text-sm text-gray-600"><span>{{ __('rest_menu.n_dishes', ['n' => Display::number($s->dishes_count)]) }}</span>@if ($s->dishes_count === 0)<form method="POST" action="{{ route('panel.rest_menu.sections.destroy', $s) }}">@csrf @method('DELETE')<button type="submit" class="btn-link min-h-11 !px-0 text-red-700">{{ __('ui.delete') }}</button></form>@endif</div>@endif
        </div>
    @endforeach
    @if ($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    <p class="help max-w-3xl">{{ __('rest_menu.help.kitchen') }}</p>
</x-layouts.panel>
