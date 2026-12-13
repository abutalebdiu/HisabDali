{{-- M09.03 Marks on one lot part of a movement: picked again through sync (MSG-M09.03-05), expired lot used, shortage. Added by hand. --}}
@if ($a->repicked || $a->expired || $a->shortage)
    <span class="inline-flex flex-wrap gap-1 text-xs align-middle">
        @if ($a->repicked)<span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5">{{ __('lots.flags.repicked') }}</span>@endif
        @if ($a->expired)<span class="rounded-full bg-rose-50 text-rose-700 px-2 py-0.5">{{ __('lots.chips.expired') }}</span>@endif
        @if ($a->shortage)<span class="rounded-full bg-amber-50 text-amber-800 px-2 py-0.5">{{ __('lots.flags.shortage') }}</span>@endif
    </span>
@endif
