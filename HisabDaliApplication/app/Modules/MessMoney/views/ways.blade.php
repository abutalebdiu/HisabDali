{{-- M54.05 How each heading of costs is shared, who has no part in it, and SMS at the end of a month. Needs $rows (account id => name, way, by_days, out), $members, $fallback, $sms. Added by hand (batch 33). --}}
@php use App\Modules\MessMoney\Support\Ways; $w = fn (string $k) => __('mess_money.ways.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('mess_money::partials.nav', ['at' => 'ways'])
    <form method="POST" action="{{ route('panel.mess_ways.update') }}" class="max-w-2xl space-y-4">@csrf @method('PUT')
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <ul class="card text-sm">@foreach (Ways::ALL as $way)<li><strong>{{ $w('names.'.$way) }}</strong>: {{ $w('help.'.$way) }}</li>@endforeach</ul>
        @foreach ($rows as $id => $r)
            <fieldset class="card"><legend class="sr-only">{{ $r['name'] }}</legend><p class="font-semibold">{{ $r['name'] }}</p>
                <div class="mt-2 grid grid-cols-2 gap-2">@foreach (Ways::ALL as $way)<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm"><input type="radio" name="ways[{{ $id }}][way]" value="{{ $way }}" @checked(old('ways.'.$id.'.way', $r['way']) === $way)> {{ $w('names.'.$way) }}</label>@endforeach</div>
                @if (in_array($id, $fallback, true))<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('fallback') }} @if (Route::has('panel.mess_rooms.index') && \App\Support\Access\Access::allows('home.mess.member.view'))<a class="underline" href="{{ route('panel.mess_rooms.index') }}">{{ $w('rooms') }}</a>@endif</p>@endif
                <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="ways[{{ $id }}][by_days]" value="1" class="h-5 w-5" @checked(old('ways') === null ? $r['by_days'] : old('ways.'.$id.'.by_days'))> {{ $w('by_days') }}</label>
                <details class="mt-2 text-sm" @if ($r['out'] !== []) open @endif><summary class="cursor-pointer text-emerald-800">{{ $w('out') }}</summary><p class="help">{{ $w('out_help') }}</p><div class="mt-1 flex flex-wrap gap-x-4 gap-y-2">@foreach ($members as $m)<label class="flex items-center gap-2"><input type="checkbox" name="ways[{{ $id }}][out][]" value="{{ $m->getKey() }}" class="h-5 w-5" @checked(in_array($m->getKey(), (array) (old('ways') === null ? $r['out'] : old('ways.'.$id.'.out', [])), true))> {{ $m->name() }}</label>@endforeach</div></details>
            </fieldset>
        @endforeach
        <div class="card"><label class="flex items-start gap-2"><input type="checkbox" name="sms_close" value="1" class="mt-1 h-5 w-5" @checked($sms)> <span>{{ $w('sms') }}<span class="help block">{{ $w('sms_help') }}</span></span></label></div>
        <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('save') }}</button>
    </form>
</x-layouts.panel>
