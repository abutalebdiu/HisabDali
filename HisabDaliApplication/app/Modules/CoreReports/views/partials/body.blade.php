{{--
    M23.02 The table of a core report and its pages. Added by hand.
    Include: @include('core_reports::partials.body', ['columns', 'rows', 'totals', 'money', 'paginator', 'empty' => text])
    A row's "url" (built by the report's Support class) makes its first cell a link.
--}}
@php
    $links = [];
    foreach ($rows as $i => $row) {
        if (! empty($row['url'])) {
            $links[$i] = $row['url'];
        }
    }
@endphp
@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $rows === [] ? null : $totals, 'money' => $money, 'links' => $links, 'empty' => $empty ?? null])
@if ($paginator->hasPages())
    <div class="mb-4">{{ $paginator->links() }}</div>
@endif
