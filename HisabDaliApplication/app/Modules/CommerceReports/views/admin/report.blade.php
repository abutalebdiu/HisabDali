{{--
    M23.05 Online selling of all sellers: orders, speed and commission. Added by hand (batch 16).
    The same frame and table as the other reports; the file is a CSV of the whole table.
--}}
@php
    use Illuminate\Support\HtmlString;

    $select = fn (string $name, array $options, ?string $value, bool $all = true) => view('core_reports::partials.select', ['name' => $name, 'id' => 'f_'.$name, 'label' => __('commerce_reports.filters.'.$name),
        'options' => $options, 'value' => $value, 'all' => $all ? __('core_reports.all') : null])->render();
    $filters = new HtmlString($select('group_by', array_combine($groups, array_map(fn ($g) => __('commerce_reports.group_by.'.$g), $groups)), $by, false)
        .$select('seller', $sellers, $f['seller']).$select('district', $districts, $f['district']).$select('category', $categories, $f['category']));
    $rows = $paginator->items();
    $title = app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn'];
@endphp
<x-layouts.admin :title="$title">
    <nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('commerce_reports.parts.label') }}">
        @foreach ($parts as $p)
            <a href="{{ route('admin.commerce_report.index', array_filter(['show' => $p] + $f) + $period->query()) }}"
               @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $show === $p, 'text-gray-600 hover:bg-gray-100' => $show !== $p])
               @if ($show === $p) aria-current="page" @endif>{{ __('commerce_reports.parts.'.$p) }}</a>
        @endforeach
    </nav>

    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters, 'keep' => ['show']])

    @if (! $period->error)
        @include('commerce_reports::partials.boxes', ['boxes' => $boxes])
        @include('core_reports::partials.notes', ['notes' => array_map(fn ($text) => ['tone' => 'info', 'text' => $text], array_values($notes))])
        @include('core_reports::partials.body', ['money' => true, 'empty' => __('commerce_reports.empty.platform')])
    @endif
</x-layouts.admin>
