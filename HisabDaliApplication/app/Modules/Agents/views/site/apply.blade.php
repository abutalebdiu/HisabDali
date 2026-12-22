{{-- M19.05 Asking to be a delivery agent (/agent/apply); while it waits or was refused the same form with what was sent. Needs $agent, $have, $rules. Added by hand (batch 17). --}}
@php use App\Modules\Agents\Models\DeliveryAgent; use App\Support\Display; $box = 'space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6'; @endphp
<x-layouts.site :title="__('agents.link.apply')">
    @include('site.partials.page-head', ['heading' => __($agent === null ? 'agents.link.apply' : 'agents.link.applied'), 'intro' => __('agents.apply.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        @error('agent')<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ $message }}</p>@enderror
        @if ($agent?->state === DeliveryAgent::WAITING)
            <p class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('agents.apply.waiting', ['number' => $agent->number]) }}</p>
        @elseif ($agent !== null)
            <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('agents.apply.refused', ['why' => $agent->reason]) }}</p>
        @endif
        <form method="POST" action="{{ route('agent.apply.store') }}" enctype="multipart/form-data" class="space-y-5" novalidate>
            @csrf
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ __('agents.apply.who') }}</h2>
                <x-form.text name="name" :label="__('agents.fields.name')" :value="$agent?->name ?? auth()->user()->name" maxlength="100" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.text name="nid" :label="__('agents.fields.nid')" :help="$agent?->nid_last4 ? __('agents.apply.nid_saved', ['last4' => Display::digits($agent->nid_last4)]) : __('agents.apply.nid_help')" inputmode="numeric" autocomplete="off" maxlength="25" />
                    <x-form.date name="birth_date" :label="__('agents.fields.birth_date')" :value="$agent?->birth_date" required />
                </div>
            </div>
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ __('agents.apply.where') }}</h2>
                <p class="text-sm text-gray-600">{{ __('agents.apply.zones_help') }}</p>
                @include('agents::partials.zones', ['zones' => $agent?->zones ?? collect()])
                @include('agents::partials.work', ['agent' => $agent])
            </div>
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ __('agents.apply.pictures') }}</h2>
                @include('agents::partials.pictures', ['have' => $have])
                <x-form.textarea name="note" :label="__('agents.fields.note')" :value="$agent?->note" maxlength="500" rows="2" />
            </div>
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ __('agents.apply.rules') }}</h2>
                <div class="prose prose-sm max-h-80 max-w-none overflow-y-auto rounded-xl bg-gray-50 p-4 text-sm">{!! $rules !!}</div>
                <x-form.checkbox name="agree" :label="__('agents.fields.agree')" />
                <button type="submit" class="btn-primary h-11 px-6">{{ __($agent === null ? 'agents.apply.send' : 'agents.apply.again') }}</button>
            </div>
        </form>
    </section>
</x-layouts.site>
