{{-- M51.05 The annual report of one year as it will look (/panel/club_year/{year}). Needs what ClubYearController::report() and show() give. Added by hand (batch 32). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_years.'.$k, $v); $final = (bool) $row?->isFinal(); $at = $year['starts_on']; $name = $w('of', ['year' => Display::digits($year['name'])]); @endphp
<x-layouts.panel :title="$name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_year.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
            <p class="text-sm text-gray-600">{{ $final ? $w('final_by', ['date' => Display::date($row->final_at->timezone('Asia/Dhaka')), 'name' => $row->finisher?->name ?? '']) : $w('draft_follows') }}</p></div>
        <div class="flex flex-wrap gap-2">@if ($may && ! $final)<a href="{{ route('panel.club_year.edit', $at) }}" class="btn-primary">{{ $w($row ? 'edit' : 'write') }}</a>@endif
            <a href="{{ route('panel.club_year.paper', $at) }}" target="_blank" rel="noopener" class="btn-secondary">{{ $w('print') }}</a>
            @if ($excel)<a href="{{ route('panel.club_year.excel', $at) }}" class="btn-secondary">{{ $w('excel') }}</a>@endif
            @if ($may)<a href="{{ route('panel.club_year.audit', $at) }}" class="btn-secondary">{{ $w('for_audit') }}</a>@endif</div>
    </div>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($stale)<p class="card mb-3 max-w-4xl !border-amber-300 bg-amber-50 text-sm text-amber-900" role="status">{{ $w('stale_help') }}</p>@endif
    <div class="card mb-4 max-w-4xl space-y-1 text-sm text-gray-700">@include('club_year::partials.marks')</div>
    <div class="max-w-4xl space-y-4">
        @foreach (['did'] as $key)@if (filled($row?->$key))<section class="card"><h2 class="font-semibold">{{ $w('fields.'.$key) }}</h2><p class="mt-1 whitespace-pre-line text-gray-800">{{ $row->$key }}</p></section>@endif @endforeach
        @if ($sees['meeting'] && ($figures['meetings']['words'] ?? []) !== [])<section class="card"><h2 class="font-semibold">{{ $w('decisions') }}</h2>@foreach ($figures['meetings']['words'] as $d)<p class="mt-2 text-sm"><span class="font-medium">{{ $w('decision', ['number' => Display::digits($d['number'])]) }}</span><br><span class="whitespace-pre-line">{{ $d['words'] }}</span></p>@endforeach</section>@endif
        @foreach ($parts as $part)
            <section class="card !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $part['title'] }}</h2>
                <div class="overflow-x-auto px-1 pb-2">@include('club_year::partials.table', ['class' => 'mt-2 w-full text-sm', 'paper' => false])</div>
                @if ($part['note'])<p class="help px-4 pb-4 !mt-0">{{ $part['note'] }}</p>@endif</section>
        @endforeach
        @if ($parts === [])<p class="card text-gray-600">{{ $w('nothing') }}</p>@endif
        @foreach (['plans', 'thanks'] as $key)@if (filled($row?->$key))<section class="card"><h2 class="font-semibold">{{ $w('fields.'.$key) }}</h2><p class="mt-1 whitespace-pre-line text-gray-800">{{ $row->$key }}</p></section>@endif @endforeach
        @if ($may)
            @if ($final)
                <details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('reopen') }}</summary><p class="help">{{ $w('reopen_help') }}</p>
                    <form method="POST" action="{{ route('panel.club_year.reopen', $at) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.text name="reason" :label="$w('fields.reason')" maxlength="250" required /><button type="submit" class="btn-danger">{{ $w('reopen') }}</button></form></details>
            @elseif ($over)
                <form method="POST" action="{{ route('panel.club_year.finish', $at) }}" class="card">@csrf<h2 class="font-semibold">{{ $w('finish_title') }}</h2><p class="help">{{ $w('finish_help') }}</p><button type="submit" class="btn-primary mt-3">{{ $w('finish') }}</button></form>
            @else<p class="card text-sm text-gray-700">{{ $w('errors.not_over') }}</p>@endif
        @endif
    </div>
</x-layouts.panel>
