{{--
    M01.07 The "?" of a panel page (BR-M01.07-01): a small round link that opens the help for this
    page, shown only when at least one visible article exists for it (or the pages it stands for).
    With :report => true it also shows "সমস্যা জানান", which opens the feedback form with the page
    and module filled. Added by hand; shared layouts are not edited — a page includes it where it
    wants the "?", for example next to its title:

        @include('help::partials.link', ['screen' => 'PG-W13'])
        @include('help::partials.link', ['screen' => 'PG-W13', 'module' => 'core.sales', 'report' => true])
--}}
@php
    use App\Modules\Help\Support\HelpCatalog;
    $screen = strtoupper((string) ($screen ?? ''));
    $module = $module ?? null;
    $report = $report ?? false;
    $hasHelp = $screen !== '' && HelpCatalog::hasHelp(\App\Support\Access\CurrentBusiness::get(), $screen);
@endphp
@if ($hasHelp || $report)
    <span class="inline-flex items-center gap-2 align-middle">
        @if ($hasHelp)
            <a href="{{ route('panel.help.index', ['screen' => $screen]) }}" class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200 text-sm font-semibold hover:bg-emerald-100" title="{{ __('help.open_help') }}" aria-label="{{ __('help.open_help') }}">?</a>
        @endif
        @if ($report)
            <a href="{{ route('panel.feedback.create', array_filter(['screen' => $screen ?: null, 'module' => $module, 'category' => 'bug'])) }}" class="text-xs text-gray-600 hover:text-emerald-700 hover:underline">{{ __('help.report_problem') }}</a>
        @endif
    </span>
@endif
