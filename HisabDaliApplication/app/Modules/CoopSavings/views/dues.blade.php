{{-- M49.02 Whose savings have not all come (/panel/coop_savings/dues). Needs what DuesController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $send = $sms && $may['manage']; @endphp
<x-layouts.panel :title="__('coop_savings.dues.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.dues.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.dues.help') }}</p>
    @include('coop_savings::partials.nav')
    @include('coop_savings::partials.filter', ['route' => 'panel.coop_savings.dues'])
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' || $group ? __('ui.no_match') : __('coop_savings.dues.none') }}</p>@else
        <p class="mb-2 text-sm">{{ __('coop_savings.dues.total', ['n' => Display::number($rows->count()), 'sum' => SheetList::sum((int) $rows->sum('owed'))]) }}</p>
        @error('pick')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
        @if ($send)<form method="POST" action="{{ route('panel.coop_savings.dues.sms') }}" class="max-w-3xl" novalidate>@csrf @endif
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($rows as $r)
                <li class="px-4 py-3"><div class="flex items-start gap-3">
                    @if ($send)<input type="checkbox" name="pick[]" value="{{ $r->id }}" class="mt-1 h-6 w-6 rounded border-gray-300 text-emerald-600" aria-label="{{ __('coop_savings.dues.pick', ['name' => $r->name]) }}" @disabled($blocks[$r->id] !== null)>@endif
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.coop_savings.member', $r->id) }}" class="text-base font-medium text-emerald-800">{{ $r->number ? Display::number($r->number).'. ' : '' }}{{ $r->name }}</a>
                        <span class="block text-gray-600">{{ __('coop_savings.dues.since', ['date' => SheetList::date($r->since), 'n' => Display::number(count($r->state['unpaid'] ?? []) + count($r->second['unpaid'] ?? []))]) }}</span>
                        @if ($r->fine['paisa'] > 0)<span class="block text-gray-600">{{ __('coop_savings.dues.fine', ['sum' => SheetList::sum($r->fine['paisa'])]) }}</span>@endif
                        @if ($send && $blocks[$r->id])<span class="block text-xs text-gray-500">{{ __('coop_savings.dues.block.'.$blocks[$r->id]) }}</span>@endif</span>
                    <strong class="shrink-0 tabular-nums">{{ SheetList::sum($r->owed) }}</strong></div>
                    <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-700">{{ __('coop_savings.dues.words') }}</summary><div class="mt-2">@include('coop_savings::partials.copy', ['text' => $texts[$r->id], 'id' => 'text_'.$r->id])</div></details></li>
            @endforeach
        </ul>
        @if ($send)<button type="submit" class="btn-secondary mt-3">{{ __('coop_savings.dues.sms_button') }}</button></form>@endif
    @endif
    @if ($may['manage'] && ! $sms)<p class="help mt-3 max-w-3xl">{{ __('coop_savings.dues.sms_off') }} <a href="{{ route('panel.coop_savings.settings') }}" class="underline">{{ __('coop_savings.sub.settings') }}</a></p>@endif
</x-layouts.panel>
