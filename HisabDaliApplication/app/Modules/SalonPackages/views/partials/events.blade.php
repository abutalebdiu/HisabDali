{{-- M42.03 What happened to a package or a card besides selling and using. Needs $events. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($events->isNotEmpty())
    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('salon_packages.events.title') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($events as $event)
                <li class="py-2"><p>{{ Display::date($event->day) }}: {{ __('salon_packages.events.'.$event->kind, ['was' => Display::date($event->was_on), 'date' => Display::date($event->ends_on), 'back' => Money::show($event->back_paisa), 'worth' => Money::show($event->worth_paisa)]) }}</p>
                    <p class="text-xs text-gray-600">{{ collect([$event->creator?->name, $event->reason, $event->undone_at ? __('salon_packages.events.undone') : null])->filter()->implode(' · ') }}</p></li>
            @endforeach
        </ul>
    </section>
@endif
