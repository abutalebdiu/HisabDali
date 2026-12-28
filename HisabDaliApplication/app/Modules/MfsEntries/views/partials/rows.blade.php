{{-- M65.02 Entries, newest first, with "ভুল হয়েছে" where this person may. Needs $entries with float, $undo (ids). Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($entries->isEmpty())<p class="text-sm text-gray-600">{{ __('mfs_entries.none') }}</p>@else
<ul class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
    @foreach ($entries as $e)
        <li id="e-{{ $e->getKey() }}" @class(['flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2', 'text-gray-400' => ! $e->stands()])>
            <span class="min-w-0"><span class="font-medium">{{ __('mfs_entries.kinds.'.$e->kind) }}</span> · {{ $e->float->name }}@if ($e->n > 1) · {{ __('mfs_entries.n_of', ['n' => Display::number($e->n)]) }}@endif
                <span class="block text-xs text-gray-500">{{ Display::digits($e->entered_at->timezone('Asia/Dhaka')->format('H:i')) }}@if ($e->relationLoaded('by') && $e->by) · {{ $e->by->name }}@endif @if (! $e->stands()) · {{ __('mfs_entries.taken_back') }}@endif</span></span>
            <span class="flex items-center gap-3"><span @class(['text-lg font-semibold', 'line-through' => ! $e->stands()])>{{ Money::show($e->amount_paisa) }}</span>
                @if (in_array((string) $e->getKey(), $undo, true))
                    <details class="relative"><summary class="cursor-pointer text-sm text-red-700">{{ __('mfs_entries.undo.button') }}</summary>
                        <form method="POST" action="{{ route('panel.mfs_entries.undo', $e) }}" class="absolute right-0 z-10 mt-1 w-64 space-y-2 rounded-lg border border-gray-200 bg-white p-3 text-gray-900 shadow">@csrf
                            <label class="block text-sm">{{ __('mfs_entries.undo.word') }}<input name="word" maxlength="120" class="input mt-1"></label><p class="text-xs text-gray-500">{{ __('mfs_floats.no_names') }}</p>
                            <button type="submit" class="btn-primary w-full">{{ __('mfs_entries.undo.yes') }}</button></form></details>
                @endif</span>
        </li>
    @endforeach
</ul>@endif
@error('word')<p class="error">{{ $message }}</p>@enderror
