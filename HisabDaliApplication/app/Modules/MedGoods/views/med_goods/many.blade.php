{{-- M83.01 Many medicines at once: paste, look at every line, then add. Written by hand (batch 46): a process of two steps. Needs $read (null before the look), $text, $per. --}}
@php use App\Modules\MedGoods\Support\MedSettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('med_goods.many.title')">
    <a href="{{ route('panel.med_goods.index') }}" class="btn-link !px-0">← {{ __('med_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('med_goods.many.title') }}</h1>
    <p class="max-w-3xl text-sm text-gray-600">{{ __('med_goods.many.help', ['n' => Display::number(MedSettings::get('paste_max'))]) }}</p>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('med_goods.many.order') }}</p>

    @if ($read !== null)
        <section class="card mb-4 max-w-3xl space-y-3 text-sm">
            <p class="font-medium">{{ __('med_goods.many.after') }}</p>
            <p class="flex flex-wrap gap-2">
                <span class="rounded-full bg-emerald-100 px-3 py-1 text-emerald-900">{{ __('med_goods.many.ok') }}: {{ Display::number($read['ok']) }}</span>
                @if ($read['there'] > 0)<span class="rounded-full bg-gray-100 px-3 py-1">{{ __('med_goods.many.there') }}: {{ Display::number($read['there']) }}</span>@endif
                @if ($read['wrong'] > 0)<span class="rounded-full bg-rose-100 px-3 py-1 text-rose-900">{{ __('med_goods.many.wrong_lines') }}: {{ Display::number($read['wrong']) }}</span>@endif
            </p>
            @foreach (['wrong', 'there', 'ok'] as $state)
                @php $rows = array_filter($read['rows'], fn ($r) => $r['state'] === $state); @endphp
                @continue($rows === [])
                <details @if ($state === 'wrong' || ($state === 'ok' && count($rows) <= 30)) open @endif><summary class="cursor-pointer font-medium">{{ __(['wrong' => 'med_goods.many.wrong_lines', 'there' => 'med_goods.many.there', 'ok' => 'med_goods.many.show_ok'][$state]) }}</summary>
                    <ul class="divide-y divide-gray-100">@foreach ($rows as $r)<li class="py-2"><span class="text-xs text-gray-500">{{ __('med_goods.many.line_no', ['n' => Display::number($r['no'])]) }}</span>
                        @if ($state === 'wrong')<span class="block break-words">{{ \Illuminate\Support\Str::limit(str_replace("\t", ', ', $r['line']), 160) }}</span><span class="block text-rose-700">{{ $r['error'] }}</span>
                        @else @php $d = $r['data']; $price = $d['sell_piece'] ?? $d['sell_strip'] ?? $d['sell_box'] ?? null; $unit = isset($d['sell_strip']) ? 'strip' : (isset($d['sell_box']) ? 'box' : 'piece'); @endphp
                            <span class="block font-medium">{{ trim($d['brand'].' '.$d['strength']) }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([$d['generic'], $d['form'] ? __('med_goods.options.form.'.$d['form']) : null, $d['company_name'], $d['strip_pieces'] ? __('med_goods.fields.strip_pieces').': '.Display::number($d['strip_pieces']) : null, $d['box_count'] ? __('med_goods.fields.box_count').': '.Display::number($d['box_count']) : null, $price ? __('med_goods.per', ['price' => Display::money($price), 'unit' => __('med_goods.units.'.$unit)]) : null])) }}</span>@endif</li>@endforeach</ul></details>
            @endforeach
            @if ($read['ok'] > 0)
                <form method="POST" action="{{ route('panel.med_goods.many.look') }}">@csrf<input type="hidden" name="save" value="1"><input type="hidden" name="per" value="{{ $per }}"><textarea name="lines" hidden aria-hidden="true">{{ "\n".$text }}</textarea>
                    <button type="submit" class="btn-primary">{{ __('med_goods.many.save', ['n' => Display::number($read['ok'])]) }}</button></form>
                <p class="text-gray-600">{{ __('med_goods.many.stock_after') }}</p>
            @else<p class="text-gray-600">{{ __('med_goods.many.nothing') }}</p>@endif
        </section>
    @endif

    <form method="POST" action="{{ route('panel.med_goods.many.look') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <x-form.textarea name="lines" :label="__('med_goods.many.lines')" :value="$text" class="min-h-60" :placeholder="__('med_goods.many.example')" required />
        @include('dairy_cows::partials.radios', ['name' => 'per', 'label' => __('med_goods.many.per'), 'options' => (array) __('med_goods.units'), 'value' => $per, 'required' => true])
        <button type="submit" @class(['btn-primary' => $read === null, 'btn-secondary' => $read !== null])>{{ __('med_goods.many.look') }}</button>
    </form>
</x-layouts.panel>
