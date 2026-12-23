{{-- M38.06 What a driver wrote because the account does not match, and the answers. Needs $driver, $notes. Added by hand (batch 24). --}}
@php use App\Modules\DriverLedger\Models\DriverNote; use App\Support\Access\Access; use App\Support\Display; $can = Access::allows('transport.collection.driver_view.manage'); $at = fn ($t) => Display::digits($t->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<section class="card mb-3" id="notes" aria-labelledby="notes-title">
    <h2 id="notes-title" class="font-semibold">{{ __('driver_ledger.notes.title') }}</h2>
    <ul class="mt-2 divide-y divide-gray-100 text-sm">
        @foreach ($notes as $note)
            <li class="py-3">
                <p class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ __('driver_ledger.notes.line', ['day' => Display::date($note->day)]) }}</span><span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-900' => $note->state === DriverNote::OPEN, 'bg-emerald-50 text-emerald-800' => $note->state === DriverNote::ANSWERED, 'bg-gray-100 text-gray-700' => $note->isClosed()])>{{ __('driver_ledger.notes.states.'.$note->state) }}</span></p>
                <p class="whitespace-pre-line">{{ $note->body }}</p>
                <p class="text-xs text-gray-500">{{ __('driver_ledger.notes.at', ['at' => $at($note->created_at)]) }} · <a href="{{ route('panel.daily_deposits.index', ['day' => $note->day->toDateString()]) }}" class="hover:underline">{{ __('driver_ledger.notes.see_day') }}</a></p>
                @if ($note->answer)<p class="mt-1 rounded-lg bg-gray-50 px-3 py-2"><span class="whitespace-pre-line">{{ $note->answer }}</span> <span class="block text-xs text-gray-500">{{ __('driver_ledger.notes.by', ['name' => $note->answerer?->name ?? '—', 'at' => $at($note->answered_at)]) }}</span></p>@endif
                @if ($can && ! $note->isClosed())
                    <div class="mt-2 flex flex-wrap items-end gap-2">
                        @if ($note->state === DriverNote::OPEN)
                            <form method="POST" action="{{ route('panel.driver_ledger.notes.answer', [$driver, $note]) }}" class="flex min-w-0 flex-1 flex-wrap items-end gap-2" novalidate>
                                @csrf
                                <div class="min-w-0 flex-1 basis-60"><label for="answer_{{ $note->id }}" class="label">{{ __('driver_ledger.notes.answer') }}</label><input type="text" id="answer_{{ $note->id }}" name="answer" maxlength="300" class="input w-full" required></div>
                                <button type="submit" class="btn-primary">{{ __('driver_ledger.notes.send') }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('panel.driver_ledger.notes.close', [$driver, $note]) }}">@csrf<button type="submit" class="btn-secondary">{{ __('driver_ledger.notes.close') }}</button></form>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
    @error('answer')<p class="error">{{ $message }}</p>@enderror
    @if ($can)<p class="help">{{ __('driver_ledger.notes.answer_help') }}</p>@endif
</section>
