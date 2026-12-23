{{--
    M10.03 Section "অ্যাপে যুক্ত" on the party page (PG-A37), included from
    parties::parties.show with @includeIf. Written by hand (batch 8).
    Shows by state (BR-M10.03-01): none → "অ্যাপে যুক্ত করুন" with the switch
    "হিসাব দেখতে দিন" (disabled without a number, MSG-M10.03-02); pending
    (also a refusal before it runs out) → "অপেক্ষায় · {date} পর্যন্ত";
    accepted → MSG-M10.03-05 with "হ্যাঁ, ইনিই" / "না"; linked → badge
    "যাচাই করা", the switch and "যোগ বাদ দিন"; no_answer → MSG-M10.03-07
    and "আবার পাঠান". Actions need core.party.party.link; online only.
--}}
@php
    use App\Modules\Parties\Support\PartyLinks;
    use App\Support\Display;

    $plReady = PartyLinks::ready();
    $pl = $plReady ? PartyLinks::state($party) : null;
    $plLink = $pl['link'] ?? null;
    $plHasNumber = PartyLinks::partyHash($party) !== null;
@endphp

@if ($plReady)
    <section class="card text-sm" aria-labelledby="party-link-title">
        <div class="flex items-center justify-between gap-2">
            <h2 id="party-link-title" class="font-semibold">{{ __('party_links.section') }}</h2>
            @if ($pl['state'] === 'linked' && $pl['paused'])
                <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">{{ __('party_links.paused') }}</span>
            @elseif ($pl['state'] === 'linked')
                <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">{{ __('party_links.verified') }}</span>
            @endif
        </div>
        <p class="help">{{ __('party_links.section_help') }}</p>

        @if ($pl['state'] === 'pending')
            <p class="mt-3">{{ __('party_links.waiting_until', ['date' => Display::date($plLink->expires_at->timezone('Asia/Dhaka'))]) }}</p>
        @elseif ($pl['state'] === 'accepted')
            <p class="mt-3 font-medium">{{ __('party_links.msg.confirm_user', ['user_name' => $pl['user_name'], 'party_name' => $party->name]) }}</p>
            @allowed('core.party.party.link')
                <div class="mt-3 flex gap-2">
                    <form method="POST" action="{{ route('panel.party_links.confirm', $party) }}">
                        @csrf
                        <input type="hidden" name="link_id" value="{{ $plLink->id }}">
                        <input type="hidden" name="confirm" value="1">
                        <button type="submit" class="btn-primary">{{ __('party_links.yes_this') }}</button>
                    </form>
                    <form method="POST" action="{{ route('panel.party_links.confirm', $party) }}">
                        @csrf
                        <input type="hidden" name="link_id" value="{{ $plLink->id }}">
                        <input type="hidden" name="confirm" value="0">
                        <button type="submit" class="btn-secondary">{{ __('party_links.no') }}</button>
                    </form>
                </div>
            @endallowed
        @elseif ($pl['state'] === 'linked')
            <p class="mt-3">{{ __('party_links.linked_as', ['name' => $pl['user_name'], 'date' => Display::date($plLink->linked_at?->timezone('Asia/Dhaka'))]) }}</p>
            @if ($pl['paused'])
                <div class="mt-3 rounded-lg bg-amber-50 px-3 py-3 text-amber-900" role="status">
                    <p>{{ __('party_links.msg.number_changed', ['party_name' => $party->name]) }}</p>
                    @allowed('core.party.party.link')
                        <form method="POST" action="{{ route('panel.party_links.same', $party) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="link_id" value="{{ $plLink->id }}">
                            <button type="submit" class="btn-primary">{{ __('party_links.same_person') }}</button>
                        </form>
                    @endallowed
                </div>
            @endif
            @if ($plLink->statement_viewed_at)
                <p class="help">{{ __('party_links.viewed_on', ['date' => Display::date($plLink->statement_viewed_at->timezone('Asia/Dhaka'))]) }}</p>
            @endif
        @elseif ($pl['state'] === 'no_answer')
            <p class="mt-3">{{ __('party_links.msg.no_answer', ['party_name' => $party->name]) }}</p>
        @endif

        @allowed('core.party.party.link')
            @if (in_array($pl['state'], ['pending', 'accepted', 'linked'], true))
                <form method="POST" action="{{ route('panel.party_links.update', $party) }}" class="mt-3 flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="link_id" value="{{ $plLink->id }}">
                    <input type="hidden" name="allow_statement" value="0">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="allow_statement" value="1" @checked($plLink->allow_statement) class="h-4 w-4 rounded border-gray-300 text-emerald-600" onchange="this.form.submit()">
                        <span>{{ __('party_links.allow_statement') }}</span>
                    </label>
                    <noscript><button type="submit" class="btn-link">{{ __('ui.save') }}</button></noscript>
                </form>
                <form method="POST" action="{{ route('panel.party_links.destroy', $party) }}" class="mt-2"
                      onsubmit="return confirm(@js($pl['state'] === 'linked' ? __('party_links.end_confirm', ['party_name' => $party->name]) : __('party_links.cancel_confirm')))">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="link_id" value="{{ $plLink->id }}">
                    <button type="submit" class="btn-link !px-0 !text-red-700">{{ $pl['state'] === 'linked' ? __('party_links.end') : __('party_links.withdraw') }}</button>
                </form>
            @else
                <form method="POST" action="{{ route('panel.party_links.store', $party) }}" class="mt-3 space-y-2">
                    @csrf
                    <input type="hidden" name="allow_statement" value="0">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="allow_statement" value="1" checked class="h-4 w-4 rounded border-gray-300 text-emerald-600" @disabled(! $plHasNumber)>
                        <span>{{ __('party_links.allow_statement') }}</span>
                    </label>
                    <button type="submit" class="btn-secondary w-full justify-center" @disabled(! $plHasNumber)>{{ $pl['state'] === 'no_answer' ? __('party_links.send_again') : __('party_links.link') }}</button>
                    @unless ($plHasNumber)
                        <p class="help">{{ __('party_links.msg.needs_mobile', ['name' => $party->name]) }}</p>
                    @endunless
                </form>
            @endif
        @endallowed
    </section>
@endif
