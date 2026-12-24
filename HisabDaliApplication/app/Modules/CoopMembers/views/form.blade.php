{{-- M49.01 Write or change one member. Needs what CoopMemberController::create or edit gives. Added by hand (batch 30). --}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $new = $party === null; $title = $new ? __('coop_members.new') : __('community_people.edit_title', ['name' => $party->name]);
    $f = fn (string $k) => __('community_people.fields.'.$k); $h = fn (string $k, array $v = []) => __('community_people.help.'.$k, $v); $c = fn (string $k) => __('coop_members.fields.'.$k); $ch = fn (string $k) => __('coop_members.help.'.$k);
    $facts = $new || Access::allows('core.party.party.update'); $ask = session('ask'); $back = $new ? route('panel.coop_members.index') : route('panel.coop_members.show', $party);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $back }}" class="btn-link !px-0">← {{ $new ? __('community_people.back.member') : $party->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.coop_members.store') : route('panel.coop_members.update', $party) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@else @method('PUT') @endif
        @if ($facts)
            <x-form.text name="name" :label="$f('name')" :value="$party?->name" required maxlength="100" />
            @if ($ask === 'again')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="again" value="1" class="h-5 w-5"> {{ __('community_people.again') }}</label>@endif
            <x-form.mobile name="mobile" :label="$f('mobile')" :value="$party?->mobile" :help="$h('mobile')" />
            @if ($ask === 'same')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="same" value="1" class="h-5 w-5"> {{ __('community_people.same') }}</label>@endif
        @else<p class="text-sm text-gray-600">{{ $h('facts') }}</p>@endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="number" :decimals="0" :label="$f('number')" :value="$number" :help="$new ? $h('number', ['n' => Display::number($next)]) : $h('number_edit')" />
            <x-form.date name="since" :label="$f('since')" :value="$since" :help="$new ? $h('since') : null" />
            <x-form.text name="guardian" :label="$c('guardian')" :value="$row?->guardian" maxlength="100" />
            <x-form.text name="occupation" :label="$c('occupation')" :value="$row?->occupation" maxlength="60" />
            @if ($facts)<x-form.text name="village" :label="$f('village')" :value="$party?->village" maxlength="100" /><x-form.text name="address" :label="$f('address')" :value="$party?->address" maxlength="250" />@endif
            @if ($groups !== [])<x-form.select name="group_id" :label="$c('group_id')" :options="$groups" :value="$row?->group_id" />@endif
            @if ($members !== [])<x-form.select name="introducer_id" :label="$c('introducer_id')" :options="$members" :value="$row?->introducer_id" />@endif
        </div>
        <fieldset class="space-y-4 rounded-lg border border-gray-200 p-3"><legend class="px-1 font-semibold">{{ __('coop_members.nominee') }}</legend>
            <p class="help !mt-0">{{ $ch('nominee') }}</p>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="nominee_name" :label="$c('nominee_name')" :value="$row?->nominee_name" maxlength="100" /><x-form.text name="nominee_relation" :label="$c('nominee_relation')" :value="$row?->nominee_relation" maxlength="60" /></div>
            <x-form.text name="nominee_share" :label="$c('nominee_share')" :value="$row?->nominee_share" maxlength="100" :help="$ch('nominee_share')" /></fieldset>
        <x-form.checkbox name="sms_ok" :label="$c('sms_ok')" :checked="(bool) $row?->sms_ok" :help="$ch('sms_ok')" />
        <x-form.textarea name="note" :label="$f('note')" :value="$note" maxlength="500" :help="$ch('note')" />
        <p class="help">{{ $ch('no_nid') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@if ($new)<button type="submit" name="next" value="1" class="btn-secondary">{{ __('community_people.actions.save_next') }}</button>@endif<a href="{{ $back }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
