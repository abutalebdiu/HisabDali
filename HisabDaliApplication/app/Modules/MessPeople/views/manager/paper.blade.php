{{-- M54.06 The paper of one handover as both see it, and "I took it over". Needs $row, $sheet, $from, $to, $mayAccept, $list. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_people.handover.'.$k, $v); @endphp
<x-layouts.panel :title="$w('paper')">
    @if ($list)<p class="mb-2 text-sm"><a href="{{ route('panel.mess_manager.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>@endif
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold">{{ $w('paper') }}</h1><a href="{{ route('panel.mess_manager.paper', [$row, 'as' => 'print']) }}" class="btn-secondary">{{ $w('print') }}</a></div>
    <p class="text-lg">{{ $w('from_to', ['from' => $from, 'to' => $to]) }}</p>
    <p class="mb-4 text-sm text-gray-600">{{ Display::date($row->from_on) }} · {{ $row->accepted_at ? $w('accepted', ['date' => Display::date($row->accepted_at->timezone('Asia/Dhaka'))]) : $w('not_accepted') }}. {{ $w('as_of') }}</p>
    @if ($mayAccept)<form method="POST" action="{{ route('panel.mess_manager.accept', $row) }}" class="card mb-4 max-w-2xl">@csrf<button type="submit" class="btn-primary">{{ $w('accept') }}</button><p class="help">{{ $w('accept_help') }}</p></form>@endif
    <div class="space-y-4">
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('money') }}</h2><ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($sheet['money'] as $m)<li class="py-2"><span class="flex justify-between gap-3"><span class="font-medium">{{ $m['name'] }}</span><span>{{ $w('book') }}: {{ Money::signed($m['book']) }}</span></span>
                <span class="block text-gray-600">@if ($m['counted'] === null){{ $w('not_counted') }}@else{{ $w('counted') }}: {{ Money::show($m['counted']) }}@if (($d = $m['counted'] - $m['book']) !== 0), <span class="text-amber-800">{{ $w($d > 0 ? 'more' : 'less', ['sum' => Money::show(abs($d))]) }}</span>@if ($m['posted']) ({{ $w('posted') }})@endif @endif @endif</span></li>@endforeach</ul></section>
        @include('mess_people::manager.open')
        @if (filled($sheet['words'] ?? null))<section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('words') }}</h2><p class="mt-1 whitespace-pre-line text-sm">{{ $sheet['words'] }}</p></section>@endif
    </div>
</x-layouts.panel>
