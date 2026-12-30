{{-- M82.04 The list to take to the market (/panel/rest_market/list): words, how much, a tick when it is bought; no sums. Needs $rows, $low, $text, $n, $record. Added by hand (batch 46). --}}
<x-layouts.panel :title="__('rest_market.list.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.rest_market.index') }}" class="btn-link !px-0">← {{ __('rest_market.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rest_market.list.title') }}</h1>
    @error('form')<p class="alert-error max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.rest_market.list.store') }}" class="card max-w-2xl space-y-2" novalidate>@csrf
        @if ($rows->isEmpty())<p class="text-sm text-gray-600">{{ __('rest_market.list.none') }}</p>@endif
        @foreach ($rows as $r) @php $k = 'list.'.$r->getKey(); @endphp
            <div class="grid grid-cols-[1.75rem_1fr_7rem] items-center gap-2"><input type="checkbox" name="list[{{ $r->getKey() }}][bought]" value="1" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked($r->bought_at !== null) @disabled(! $record) aria-label="{{ __('rest_market.list.bought') }}: {{ $r->words }}">
                <input type="text" name="list[{{ $r->getKey() }}][words]" value="{{ old($k.'.words', $r->words) }}" maxlength="80" class="input" @readonly(! $record) aria-label="{{ __('rest_market.fields.name') }}"><input type="text" name="list[{{ $r->getKey() }}][qty]" value="{{ old($k.'.qty', $r->qty) }}" maxlength="40" class="input" @readonly(! $record) aria-label="{{ __('rest_market.fields.qty') }}"></div>
        @endforeach
        @if ($record)
            @for ($i = 0; $i < $n; $i++)
                <div class="grid grid-cols-[1.75rem_1fr_7rem] gap-2 print:hidden"><span></span><input type="text" name="new[{{ $i }}][words]" value="{{ old("new.$i.words") }}" maxlength="80" class="input" placeholder="{{ __('rest_market.fields.name') }}" aria-label="{{ __('rest_market.fields.name') }}"><input type="text" name="new[{{ $i }}][qty]" value="{{ old("new.$i.qty") }}" maxlength="40" class="input" placeholder="{{ __('rest_market.fields.qty') }}" aria-label="{{ __('rest_market.fields.qty') }}"></div>
            @endfor
            @if ($low !== [])
                <fieldset class="rounded-lg bg-amber-50 p-3 print:hidden"><legend class="font-medium">{{ __('rest_market.list.low') }}</legend>
                    @foreach ($low as $id => $one)<label class="flex min-h-10 items-center gap-2"><input type="checkbox" name="low[]" value="{{ $id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ $one['name'] }} <span class="text-sm text-gray-600">{{ $one['left'] }}</span></label>@endforeach
                </fieldset>
            @endif
            <p class="help print:hidden">{{ __('rest_market.list.help') }}</p>
            <div class="flex flex-wrap gap-2 print:hidden"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@if ($rows->whereNotNull('bought_at')->isNotEmpty())<a href="{{ route('panel.rest_market.create', ['from' => 'list']) }}" class="btn-secondary">{{ __('rest_market.list.write') }}</a>@endif <button type="button" onclick="window.print()" class="btn-secondary">{{ __('rest_market.print') }}</button></div>
        @endif
    </form>
    @if ($text !== '')<details class="mt-4 max-w-2xl print:hidden"><summary class="cursor-pointer text-sm text-emerald-700">{{ __('rest_market.list.copy') }}</summary><textarea readonly rows="{{ min(12, substr_count($text, "\n") + 2) }}" class="input mt-2" onfocus="this.select()" aria-label="{{ __('rest_market.list.copy') }}">{{ $text }}</textarea></details>@endif
</x-layouts.panel>
