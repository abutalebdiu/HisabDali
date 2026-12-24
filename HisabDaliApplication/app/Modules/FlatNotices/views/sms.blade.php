{{-- M50.05 Whom to send an SMS to: a notice (its words can be made shorter) or the account of a month ($text null). Needs $title, $back, $action, $rows, $text, $blocks, $open. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('flat_notices.sms.'.$k, $v); $can = in_array(null, $blocks, true); $ticks = old('pick'); @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ $back }}" class="btn-link !px-0">← {{ $title }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @foreach (['pick', 'pick.*'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @unless ($open)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('closed') }}</p>@endunless
    @if ($rows->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('nobody') }}</p>
    @else
        <form method="POST" action="{{ $action }}" class="max-w-2xl space-y-4" novalidate>@csrf
            @if ($text === null)<p class="card text-sm">{{ $rows->first()->body }}</p>
            @else<div class="card"><x-form.textarea name="text" :label="__('flat_notices.fields.text')" :value="$text" rows="4" maxlength="300" :help="$w('text_help')" required /></div>@endif
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $id => $r)
                <li><label class="flex items-center gap-3 px-4 py-3"><input type="checkbox" name="pick[]" value="{{ $id }}" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($blocks[$id] === null && ($ticks === null || in_array($id, (array) $ticks, true))) @disabled($blocks[$id] !== null)><span class="min-w-0 flex-1"><span class="block font-medium">{{ $r->party->name }}</span><span class="block text-gray-600">{{ implode(', ', $r->flats) }}</span></span>@if ($blocks[$id])<span class="text-xs text-gray-600">{{ $w('blocks.'.$blocks[$id]) }}</span>@endif</label></li>
            @endforeach</ul>
            @if ($can)<button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('look') }}</button>@else<p class="text-sm text-amber-800">{{ $w('nobody') }}</p>@endif
        </form>
    @endif
</x-layouts.panel>
