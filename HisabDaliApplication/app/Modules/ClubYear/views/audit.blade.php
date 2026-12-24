{{-- M51.05 The file for the audit: what is inside, what to look after first, and the button. Needs $year, $look (AuditBook::look), $names. Added by hand (batch 32). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; $w = fn (string $k, array $v = []) => __('club_years.'.$k, $v); $n = fn (int $x) => Display::number($x); $name = $w('audit_page.title', ['year' => Display::digits($year['name'])]); @endphp
<x-layouts.panel :title="$name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_year.show', $year['starts_on']) }}" class="btn-link !px-0">← {{ $w('of', ['year' => Display::digits($year['name'])]) }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('audit_page.intro') }}</p>
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('audit_page.first') }}</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-800">
            <li>{{ $w($look['closed'] ? 'closed' : 'not_closed') }}</li>
            @if ($look['papers'] > 0)<li>{{ $w('audit_page.papers', ['n' => $n($look['papers'])]) }}</li>@endif
            @if ($look['cheques'] > 0)<li>{{ $w('audit_page.cheques', ['n' => $n($look['cheques'])]) }}</li>@endif
            @if ($look['late'] > 0)<li>{{ $w('audit_page.late', ['n' => $n($look['late'])]) }}</li>@endif
            @if ($look['undone'] > 0)<li>{{ $w('audit_page.undone', ['n' => $n($look['undone'])]) }}</li>@endif
            @foreach ($look['banks'] as $bank)<li>{{ $bank['name'] }}: {{ $w('recon.'.$bank['state']) }}@if ($bank['until']) ({{ Display::date(Carbon::parse($bank['until'])) }})@endif</li>@endforeach
        </ul></section>
    <form method="GET" action="{{ route('panel.club_year.audit.file', $year['starts_on']) }}" class="card max-w-3xl space-y-3">
        <h2 class="font-semibold">{{ $w('audit_page.inside') }}</h2><p class="text-sm text-gray-700">{{ $w('audit_page.list') }}</p>
        @if ($names)<label class="flex items-start gap-3 text-sm"><input type="checkbox" name="names" value="1" class="mt-0.5 h-5 w-5 shrink-0"><span>{{ $w('audit_page.names') }}<span class="block text-gray-600">{{ $w('audit_page.names_help') }}</span></span></label>
        @else<p class="text-sm text-gray-600">{{ $w('without_names') }}</p>@endif
        <button type="submit" class="btn-primary">{{ $w('audit_page.button') }}</button>
        <p class="help">{{ $w('no_audit') }} {{ $w('auditor_decides') }} {{ $w('audit_page.logged') }}</p>
    </form>
</x-layouts.panel>
