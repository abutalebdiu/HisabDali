{{-- M77.05 Where the papers of one bill are, and the buttons: ready, handed over, put right. Every button is a button of the one form. Needs $bill (with lines), $record, $owed (paisa; 0 = say nothing). Added by hand (batch 45). --}}
@php
    use App\Modules\DiagReady\Support\Ready; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('diag_ready.'.$k, $v); $is = Ready::ofBill($bill); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); $mine = old('bill') === (string) $bill->getKey();
    $to = fn (string $step) => route('panel.diag_ready.'.$step, $bill); $some = $is['lines']->count() > 1; $anyReady = $is['lines']->contains(fn ($l) => $l->ready_at !== null && $l->handed_at === null);
@endphp
<form method="POST" action="{{ $to('mark') }}" class="space-y-3 text-sm" novalidate>@csrf<input type="hidden" name="bill" value="{{ $bill->getKey() }}">
    @if ($mine)@foreach (['papers', 'how', 'sure', 'lines'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach @endif
    <ul class="divide-y divide-gray-100">@foreach ($is['lines'] as $l)<li class="flex items-start justify-between gap-3 py-1.5">
        <label class="flex items-start gap-2">@if ($record && ($some || $l->ready_at !== null))<input type="checkbox" name="lines[]" value="{{ $l->getKey() }}" class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600">@endif<span>{{ $l->name }}</span></label>
        <span @class(['shrink-0 text-right', 'text-gray-600' => $l->ready_at === null || $l->handed_at !== null, 'text-emerald-800' => $l->ready_at !== null && $l->handed_at === null])>{{ $l->handed_at !== null ? $w('line.handed', ['time' => $time($l->handed_at)]) : ($l->ready_at !== null ? $w('line.ready', ['time' => $time($l->ready_at)]) : $w('line.waiting')) }}@if ($l->handed_how)<span class="block text-xs">{{ $w('how.'.$l->handed_how) }}</span>@endif</span></li>@endforeach</ul>
    @if ($record)
        @if ($is['left'])<div class="flex flex-wrap gap-2"><button type="submit" name="all" value="1" class="btn-primary !py-3">{{ $w('do.all_ready') }}</button>@if ($some)<button type="submit" class="btn-secondary !py-3">{{ $w('do.some_ready') }}</button>@endif</div>@endif
        @if ($is['can_hand'])
            <div class="space-y-2 rounded-lg bg-gray-50 p-3">
                <fieldset><legend class="label">{{ $w('fields.how') }}</legend><div class="flex flex-wrap gap-x-4 gap-y-1">@foreach (Ready::HOW as $i => $how)<label class="flex items-center gap-2 py-1"><input type="radio" name="how" value="{{ $how }}" @checked($mine && old('how') !== null ? old('how') === $how : $i === 0) class="size-5 border-gray-300 text-emerald-600">{{ $w('how.'.$how) }}</label>@endforeach</div></fieldset>
                @if ($owed > 0)<p class="text-amber-900">{{ $w('owed', ['sum' => Money::show($owed)]) }} @allowed('health.diagnostic.bill.record')<a href="{{ route('panel.diag_bills.show', $bill) }}" class="underline">{{ $w('take') }}</a>@endallowed</p>
                    <label class="flex items-start gap-2 py-1"><input type="checkbox" name="sure" value="1" class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600"><span>{{ $w('sure') }}</span></label>@endif
                <div class="flex flex-wrap gap-2"><button type="submit" name="all" value="1" formaction="{{ $to('hand') }}" class="btn-primary !py-3">{{ $w('do.hand') }}</button>@if ($some)<button type="submit" formaction="{{ $to('hand') }}" class="btn-secondary !py-3">{{ $w('do.hand_some') }}</button>@endif</div></div>
        @endif
        @if ($anyReady || $is['today'])<details><summary class="cursor-pointer py-1 text-gray-700">{{ $w('do.more') }}</summary><div class="mt-2 flex flex-wrap gap-2">
            @if ($anyReady)<button type="submit" formaction="{{ $to('unmark') }}" class="btn-secondary">{{ $w('do.unready') }}</button>@endif
            @if ($is['today'])<button type="submit" name="all" value="1" formaction="{{ $to('undo') }}" class="btn-secondary">{{ $w('do.undo') }}</button>@endif</div></details>@endif
    @endif
</form>
