{{-- M35.01 QR codes of the business (/panel/qr_codes): tick and print, figures. Needs $codes, $labels, $sums, $kinds, $kind, $filter, $search, $recent, $days. Added by hand (batch 18). --}}
@php
    use App\Modules\QrCodes\Support\QrSettings; use App\Modules\QrCodes\Support\QrSheet; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('core.qr.code.print');
    $tab = 'rounded-full px-3 py-1.5 text-sm ring-1 ring-inset';
    $n = Display::number($days);
@endphp
<x-layouts.panel :title="__('qr_codes.title')">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('qr_codes.title') }}</h1>
            <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('qr_codes.intro') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.qr_codes.usual') }}" class="btn-secondary">{{ __('qr_codes.usual.title') }}</a>
            @allowed('core.qr.code.create')<a href="{{ route('panel.qr_codes.create') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('qr_codes.new') }}</a>@endallowed
        </div>
    </div>
    <p class="card my-4 text-sm">{{ __('qr_codes.figures.recent', ['days' => $n]) }}: <strong class="text-lg">{{ Display::number($recent) }}</strong> <span class="block text-xs text-gray-500">{{ __('qr_codes.figures.help') }}</span></p>

    <nav class="mb-3 flex flex-wrap gap-2" aria-label="{{ __('qr_codes.fields.kind') }}">
        <a href="{{ route('panel.qr_codes.index', array_filter(['filter' => $filter, 'q' => $search])) }}" @if ($kind === null) aria-current="page" @endif @class([$tab, 'bg-emerald-600 text-white ring-emerald-600' => $kind === null, 'bg-white text-gray-700 ring-gray-300' => $kind !== null])>{{ __('qr_codes.all') }}</a>
        @foreach ($kinds as $k)
            <a href="{{ route('panel.qr_codes.index', array_filter(['kind' => $k, 'filter' => $filter, 'q' => $search])) }}" @if ($kind === $k) aria-current="page" @endif @class([$tab, 'bg-emerald-600 text-white ring-emerald-600' => $kind === $k, 'bg-white text-gray-700 ring-gray-300' => $kind !== $k])>{{ __('qr_codes.kinds.'.$k) }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('panel.qr_codes.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('qr_codes.search') }}" class="input max-w-xs" aria-label="{{ __('ui.search') }}">
        <select name="filter" class="input max-w-48" aria-label="{{ __('qr_codes.fields.state') }}">
            <option value="">{{ __('qr_codes.filters.now') }}</option>
            @foreach (['on', 'off', 'replaced'] as $f)<option value="{{ $f }}" @selected($filter === $f)>{{ __('qr_codes.states.'.$f) }}</option>@endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $filter)<a href="{{ route('panel.qr_codes.index', array_filter(['kind' => $kind])) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($codes->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $filter === null ? __('qr_codes.empty') : __('ui.no_match') }}</p>
    @else
        <form method="GET" action="{{ route('panel.qr_codes.print') }}" target="_blank">
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr>
                        @if ($may)<th class="w-10"><input type="checkbox" class="h-4 w-4" aria-label="{{ __('qr_codes.print.all') }}" onclick="document.querySelectorAll('[data-qr-pick]').forEach(function (c) { c.checked = this.checked }, this)"></th>@endif
                        <th>{{ __('qr_codes.fields.name') }}</th><th>{{ __('qr_codes.fields.number') }}</th><th>{{ __('qr_codes.fields.state') }}</th><th class="text-right">{{ __('qr_codes.figures.recent', ['days' => $n]) }}</th><th class="text-right">{{ __('qr_codes.figures.all') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($codes as $code)
                            @php $label = $labels[(string) $code->id]; $sum = $sums[(string) $code->id]; @endphp
                            <tr>
                                @if ($may)<td>@if ($code->isOn())<input type="checkbox" name="codes[]" value="{{ $code->id }}" class="h-4 w-4" data-qr-pick aria-label="{{ $label['name'] }}">@endif</td>@endif
                                <td><a href="{{ route('panel.qr_codes.show', $code) }}" class="font-medium text-emerald-700 hover:underline">{{ $label['name'] }}</a><span class="block text-xs text-gray-500">{{ __('qr_codes.kinds.'.$code->kind) }}@if ($label['code'] !== '') · {{ $label['code'] }}@endif</span></td>
                                <td class="whitespace-nowrap font-mono">{{ $code->numberText() }}</td>
                                <td>{{ $code->stateLabel() }}</td>
                                <td class="text-right">{{ Display::number($sum['recent']) }}</td>
                                <td class="text-right">{{ Display::number($sum['all']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($may)
                <fieldset class="card mt-4 grid items-end gap-4 sm:grid-cols-4">
                    <legend class="sr-only">{{ __('qr_codes.print.title') }}</legend>
                    <div><label for="size" class="label">{{ __('qr_codes.fields.size') }}</label>
                        <select id="size" name="size" class="input">@foreach (QrSheet::SIZES as $size)<option value="{{ $size }}" @selected($size === 'medium')>{{ __('qr_codes.print.sizes.'.$size) }} ({{ __('qr_codes.print.on_page', ['count' => Display::number(QrSheet::layout($size)['per_page'])]) }})</option>@endforeach</select></div>
                    <x-form.number name="copies" :label="__('qr_codes.fields.copies')" :value="1" :decimals="0" />
                    <x-form.number name="skip" :label="__('qr_codes.fields.skip')" :value="0" :decimals="0" />
                    <div><button type="submit" class="btn-primary">{{ __('qr_codes.print.button') }}</button></div>
                    <p class="help sm:col-span-4">{{ __('qr_codes.print.help', ['most' => Display::number(QrSettings::get('max_stickers'))]) }}</p>
                </fieldset>
            @endif
        </form>
        <div class="mt-4">{{ $codes->links() }}</div>
    @endif
</x-layouts.panel>
