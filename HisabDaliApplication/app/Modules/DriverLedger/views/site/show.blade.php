{{--
    M38.06 The driver's own account with one business
    (/account/driver_accounts/{view}). Everything here comes from OwnBook,
    which gives only what is his. Needs $view, $today, $balance, $duties,
    $shares, $book, $notes, $days (first and last to write about), $key.
    Added by hand (batch 24).
--}}
@php
    use App\Modules\DriverLedger\Models\DriverNote; use App\Modules\DriverLedger\Support\LedgerSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $biz = ['business' => $view->business->name];
    $w = fn (string $k, array $more = []) => __('driver_account.'.$k, $biz + $more);
    $date = fn (string $d) => Display::date(Carbon::parse($d));
@endphp
<x-layouts.site :title="$view->business->name.' · '.$w('title')">
    @include('site.partials.page-head', ['heading' => $view->business->name, 'intro' => $view->party->name, 'parent' => [$w('title'), route('account.driver_accounts.index')]])
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-6">
        <div class="{{ $box }}">@include('driver_ledger::partials.balance')</div>

        <div class="{{ $box }}">
            <h2 class="text-lg font-bold text-gray-900">{{ $w('today', ['day' => $date($days[1])]) }}</h2>
            @if ($today['stood'])<p class="mt-2 text-gray-700">{{ $w('today_stood') }}</p>
            @elseif (! $today['written'] && $today['in'] === 0)<p class="mt-2 text-gray-700">{{ $w('today_none') }}</p>
            @else
                <dl class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @if ($today['due'] > 0)<div><dt class="text-sm text-gray-600">{{ $w('today_due') }}</dt><dd class="text-xl font-semibold">{{ Money::show($today['due']) }}</dd></div>@elseif ($today['brings'])<div><dt class="text-sm text-gray-600">{{ $w('today_due') }}</dt><dd class="font-medium">{{ $w('today_brings') }}</dd></div>@endif
                    <div><dt class="text-sm text-gray-600">{{ $w('today_in') }}</dt><dd class="text-xl font-semibold text-emerald-700">{{ Money::show($today['in']) }}</dd></div>
                    @if ($today['let'] > 0)<div><dt class="text-sm text-gray-600">{{ $w('today_let') }}</dt><dd class="text-xl font-semibold text-violet-800">{{ Money::show($today['let']) }}</dd></div>@endif
                    @if ($today['due'] > 0)<div><dt class="text-sm text-gray-600">{{ $w('today_left') }}</dt><dd @class(['text-xl font-semibold', 'text-rose-700' => $today['left'] > 0])>{{ Money::show($today['left']) }}</dd></div>@endif
                </dl>
            @endif
            <p class="mt-3 text-sm text-gray-600">{{ $w('vehicle') }}</p>
            @forelse ($duties as $d)<p class="font-medium">{{ $d['vehicle'] }} · {{ __('daily_deposits.shifts.'.$d['shift']) }}@if ($d['hours']) ({{ Display::digits($d['hours']) }})@endif</p>@empty<p class="text-gray-700">{{ $w('no_vehicle') }}</p>@endforelse
        </div>

        @if ($shares->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ $w('shares') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($shares as $s)<li class="flex items-start justify-between gap-3 py-2"><span>{{ $s['label'] }}<span class="block text-xs text-gray-500">{{ $w('share_states.'.$s['state'], ['left' => Money::show((int) $s['left'])]) }}</span></span><span @class(['whitespace-nowrap font-semibold', 'text-gray-400 line-through' => $s['state'] === 'back'])>{{ Money::show($s['paisa']) }}</span></li>@endforeach</ul>
            </div>
        @endif

        <div class="{{ $box }} !px-2 sm:!px-5">
            <h2 class="px-2 text-lg font-bold text-gray-900">{{ $w('book', ['days' => Display::number((int) LedgerSettings::get('own_days'))]) }}</h2>
            <p class="mb-2 px-2 text-sm text-gray-600">{{ $w('book_help') }}</p>
            <div class="overflow-x-auto">@include('driver_ledger::partials.statement', ['mine' => true])</div>
        </div>

        <div class="{{ $box }}" id="notes">
            <h2 class="text-lg font-bold text-gray-900">{{ $w('note.title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $w('note.help') }}</p>
            <form method="POST" action="{{ route('account.driver_accounts.note', $view->id) }}" class="mt-3 space-y-3" novalidate>
                @csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
                <x-form.date name="day" :label="$w('note.day')" :value="$days[1]" min="{{ $days[0] }}" max="{{ $days[1] }}" required />
                <x-form.textarea name="body" :label="$w('note.body')" :help="$w('note.example')" maxlength="300" required />
                <button type="submit" class="btn-primary h-11">{{ $w('note.send') }}</button>
            </form>
            @if ($notes->isNotEmpty())
                <h3 class="mt-6 font-semibold text-gray-900">{{ $w('note.mine') }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($notes as $note)
                        <li class="py-3"><p class="font-medium">{{ $w('note.line', ['day' => Display::date($note->day)]) }} · <span class="font-normal text-gray-600">{{ $w('note.states.'.$note->state) }}</span></p><p class="whitespace-pre-line">{{ $note->body }}</p>
                            @if ($note->answer)<p class="mt-1 rounded-lg bg-emerald-50 px-3 py-2"><span class="block text-xs text-gray-600">{{ $w('note.answer') }}</span><span class="whitespace-pre-line">{{ $note->answer }}</span></p>@endif
                            @if ($note->state !== DriverNote::CLOSED)<form method="POST" action="{{ route('account.driver_accounts.note.close', [$view->id, $note->id]) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $w('note.close') }}</button></form>@endif</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <p class="text-sm text-gray-600">{{ $w('only_you') }}</p>
        <details class="text-sm text-gray-600"><summary class="cursor-pointer">{{ $w('end') }}</summary><p class="mt-2">{{ $w('end_help') }}</p><form method="POST" action="{{ route('account.driver_accounts.end', $view->id) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $w('end_do') }}</button></form></details>
    </section>
</x-layouts.site>
