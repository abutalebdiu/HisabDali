{{-- M48.01 Write or change one member or donor. Needs $house, $kind, $to, $party, $row, $next, $key, $mobiles. Added by hand (batch 29). --}}
@php
    use App\Modules\CommunityPeople\Support\CommunitySettings; use App\Support\Access\Access; use App\Support\Display; use App\Support\TickBox;
    $new = $party === null; $title = $new ? __('community_people.new.'.$kind) : __('community_people.edit_title', ['name' => $party->name]); $f = fn (string $k) => __('community_people.fields.'.$k); $h = fn (string $k, array $v = []) => __('community_people.help.'.$k, $v);
    $facts = $new || Access::allows('core.party.party.update'); $other = $kind === 'member' ? 'donor' : 'member'; $ask = session('ask');
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? $to('index') : $to('show', $party) }}" class="btn-link !px-0">← {{ $new ? __('community_people.back.'.$kind) : $party->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? $to('store') : $to('update', $party) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@else @method('PUT') @endif
        @if ($facts)
            <x-form.text name="name" :label="$f('name')" :value="$party?->name" required maxlength="100" />
            @if ($ask === 'again')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="again" value="1" class="h-5 w-5"> {{ __('community_people.again') }}</label>@endif
            <x-form.mobile name="mobile" :label="$f('mobile')" :value="$party?->mobile" :help="$h('mobile')" />
            @if ($ask === 'same')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="same" value="1" class="h-5 w-5"> {{ __('community_people.same') }}</label>@endif
            <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="village" :label="$f('village')" :value="$party?->village" maxlength="100" /><x-form.text name="address" :label="$f('address')" :value="$party?->address" maxlength="250" /></div>
        @else<p class="text-sm text-gray-600">{{ $h('facts') }}</p>@endif
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($kind === 'member')<x-form.number name="number" :decimals="0" :label="$f('number')" :value="$row?->number" :help="$new ? $h('number', ['n' => Display::number($next)]) : $h('number_edit')" />@endif
            <x-form.date name="since" :label="$f('since')" :value="$new ? CommunitySettings::today() : $row?->{$kind.'_since'}?->toDateString()" :help="$new ? $h('since') : null" />
        </div>
        @if ($kind === 'donor')<x-form.checkbox name="show_name" :label="$f('show_name')" :checked="(bool) $row?->show_name" :help="$h('show_name')" />@endif
        @if ($house === 'club') @include('club_people::partials.fields') @endif
        <x-form.textarea name="note" :label="$f('note')" :value="$row?->{$kind.'_note'}" maxlength="500" :help="$h('note.'.$kind)" />
        @if ($new && Access::allows('community.'.$house.'.'.$other.'.manage'))<label class="flex items-center gap-2 text-sm">{{ TickBox::mark('both') }}<input type="checkbox" name="both" value="1" class="h-4 w-4 rounded border-gray-300" @checked(TickBox::on('both'))> {{ __('community_people.both.'.$kind) }}</label>@endif
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@if ($new)<button type="submit" name="next" value="1" class="btn-secondary">{{ __('community_people.actions.save_next') }}</button>@endif<a href="{{ $new ? $to('index') : $to('show', $party) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
