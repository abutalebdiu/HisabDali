{{-- M53.01 "Who sees what" (/panel/family_members/rights): what the reader sees, who can see the own costs, the four levels. A member who sees only a part reads the names of those who can see everything, nobody else's. Needs $mine, $who, $levels. Added by hand (batch 32). --}}
@php $w = fn (string $k) => __('family.rights.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-4 text-xl font-semibold">{{ $w('title') }}</h1>
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('yours') }}</h2><p class="mt-1">{{ $w('yours_'.$mine->sees) }}</p>
        <h2 class="mt-4 font-semibold">{{ $w($mine->seesAll() ? 'who_family' : 'who') }}</h2>
        <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($who as $one)<li>{{ $one['name'] }} <span class="text-sm text-gray-600">({{ $w('how.'.$one['how']) }})</span></li>@endforeach @unless ($mine->seesAll())<li>{{ $w('and_you') }}</li>@endunless</ul>
        @if ($mine->sees === 'shared_own')<p class="help mt-2">{{ $w('common_seen') }}</p>@endif
    </section>
    @if ($mine->seesAll())
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('levels') }}</h2>
            <dl class="mt-2 space-y-3">@foreach ($levels as $level)<div><dt class="font-medium">{{ __('family.levels.'.$level.'.name') }}</dt><dd class="text-sm text-gray-600">{{ __('family.levels.'.$level.'.about') }} {{ __('family.levels.'.$level.'.example') }}</dd></div>@endforeach</dl>
            <p class="mt-4 text-sm">{{ $w('unmarked') }}</p><p class="mt-2 text-sm">{{ $w('head_only') }}</p></section>
    @endif
</x-layouts.panel>
