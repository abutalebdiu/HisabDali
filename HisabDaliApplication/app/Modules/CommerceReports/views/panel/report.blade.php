{{--
    M23.05 A seller's report of online selling (orders, commission, online money, money at the door). Added by hand (batch 16).
    One page for the four: the choices, four sums, notes, then the shared table and pages of the core reports.
--}}
@php
    use Illuminate\Support\HtmlString;

    $filters = new HtmlString(implode('', array_map(fn (array $s) => view('core_reports::partials.select', $s)->render(), $selects)));
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.panel :title="$title">
    @include('commerce_reports::partials.tabs', ['key' => $entry['key'], 'period' => $period])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters, 'keep' => $keep])

    @if (! $period->error)
        @if ($rows !== [])
            @include('commerce_reports::partials.boxes', ['boxes' => $boxes])
        @endif
        @include('core_reports::partials.notes', ['notes' => $notes])
        @include('core_reports::partials.body', ['empty' => __('commerce_reports.empty.'.\Illuminate\Support\Str::afterLast($entry['key'], '.'))])
        @if ($keep !== [])
            <p><a class="text-sm text-emerald-700 hover:underline" href="{{ request()->url().'?'.http_build_query($period->query()) }}">{{ __('commerce_reports.show_all') }}</a></p>
        @endif
    @endif
</x-layouts.panel>
