{{-- M82.01 Many dishes from pasted lines, with a look before saving. Needs $sections, $rows (null before the look). Added by hand (batch 46). --}}
@php use App\Support\Display; $right = $rows === null ? 0 : count(array_filter($rows, fn ($r) => $r['why'] === null)); @endphp
<x-layouts.panel :title="__('rest_menu.paste.title')">
    <a href="{{ route('panel.rest_menu.index') }}" class="btn-link !px-0">← {{ __('rest_menu.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold">{{ __('rest_menu.paste.title') }}</h1>
    <form method="POST" action="{{ route('panel.rest_menu.paste.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @if ($rows !== null)
            <section class="card !p-0" aria-label="{{ __('rest_menu.paste.look') }}">
                <h2 class="px-4 pt-3 font-semibold">{{ __('rest_menu.paste.found', ['n' => Display::number($right), 'all' => Display::number(count($rows))]) }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li @class(['flex justify-between gap-3 px-4 py-2', 'bg-red-50' => $r['why'] !== null])><span class="min-w-0">{{ $r['name'] }}@if ($r['why'] !== null)<span class="block text-red-700">{{ __('rest_menu.paste.why.'.$r['why']) }}</span>@endif</span><span class="shrink-0 text-right">{{ $r['full'] === null ? '' : Display::money($r['full']) }}@if ($r['half'] !== null)<span class="block text-gray-600">{{ __('rest_menu.sizes.half') }} {{ Display::money($r['half']) }}</span>@endif</span></li>@endforeach</ul>
            </section>
            @if ($right > 0)<div><button type="submit" name="save" value="1" class="btn-primary">{{ __('rest_menu.paste.save', ['n' => Display::number($right)]) }}</button>@if ($right < count($rows))<p class="help">{{ __('rest_menu.paste.wrong_left') }}</p>@endif</div>@endif
        @endif
        <div class="card space-y-4">
            <x-form.textarea name="text" :label="__('rest_menu.fields.text')" rows="10" required :help="__('rest_menu.paste.help')" />
            @include('rest_menu::partials.section')
            @include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('rest_menu.fields.kind'), 'options' => (array) __('rest_menu.options.kind'), 'value' => 'cooked', 'required' => true])
            @include('dairy_cows::partials.radios', ['name' => 'unit', 'label' => __('rest_menu.fields.unit'), 'options' => (array) __('rest_menu.options.unit'), 'value' => 'plate', 'required' => true])
            <div class="max-w-xs"><x-form.number name="half_share" :label="__('rest_menu.fields.half_share')" :decimals="3" :help="__('rest_menu.help.half_share')" /></div>
            <button type="submit" @class([$rows === null ? 'btn-primary' : 'btn-secondary'])>{{ __($rows === null ? 'rest_menu.paste.look' : 'rest_menu.paste.look_again') }}</button>
        </div>
    </form>
</x-layouts.panel>
