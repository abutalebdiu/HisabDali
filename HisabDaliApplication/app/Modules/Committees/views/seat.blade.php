{{-- M48.01 Put somebody into a committee, or mend, end or delete a seat. Needs $committee, $seat (null = new), $people, $words, $mayAdd. Added by hand (batch 29). --}}
@php
    use App\Modules\Committees\Support\Posts; use App\Modules\CommunityPeople\Support\CommunitySettings;
    $c = $committee; $new = $seat === null; $w = fn (string $k, array $v = []) => __('committees.'.$k, $v); $title = $new ? $w('add_title', ['name' => $c->name]) : $seat->name(); $posts = Posts::options(); $own = ! $new && ! isset($posts[$seat->post]); $ask = session('ask');
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.committees.show', $c) }}" class="btn-link !px-0">← {{ $c->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($new && ($people !== [] || $words !== ''))<form method="GET" action="{{ route('panel.committees.people.create', $c) }}" class="mb-3 flex max-w-2xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input" placeholder="{{ $w('find') }}" aria-label="{{ $w('find') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>@endif
    <form method="POST" action="{{ $new ? route('panel.committees.people.store', $c) : route('panel.committees.people.update', [$c, $seat]) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @unless ($new) @method('PUT') @endunless
        @if ($new)
            @if ($people !== [])<x-form.select name="party_id" :label="$w('from_list')" :options="$people" :value="count($people) === 1 && $words !== '' ? array_key_first($people) : null" />
            @else<p class="text-sm text-gray-600">{{ $w('no_list') }}@if (! $mayAdd && App\Modules\CommunityPeople\Support\CommunityAccess::on(App\Support\Access\CurrentBusiness::get(), ['M49', 'M50'])) {{ $w('first_a_member') }}@endif</p>@error('party_id')<p class="error">{{ $message }}</p>@enderror @endif
            @if ($mayAdd)
                <details @if ($people === [] || $errors->hasAny(['name', 'mobile']) || filled(old('name'))) open @endif><summary class="cursor-pointer text-emerald-800">{{ $w('or_new') }}</summary><p class="help">{{ $w('help.new_person') }}</p>
                    <div class="mt-2 grid gap-4 sm:grid-cols-2"><x-form.text name="name" :label="$w('fields.person')" maxlength="100" /><x-form.mobile name="mobile" :label="$w('fields.mobile')" /></div>
                    @foreach (['again', 'same'] as $yes)@if ($ask === $yes)<label class="mt-2 flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="{{ $yes }}" value="1" class="h-5 w-5"> {{ __('community_people.'.$yes) }}</label>@endif @endforeach</details>
            @endif
        @endif
        @if ($ask === 'two')<div class="rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><p>{{ $errors->first('two') }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="two" value="1" class="h-5 w-5"> {{ $w('two_yes') }}</label></div>@endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="post" :label="$w('fields.post')" :options="$posts" :value="$new || $own ? null : $seat->post" />
            <x-form.text name="post_words" :label="$w('fields.post_words')" :value="$own ? $seat->post : null" maxlength="60" :help="$w('help.post_words')" />
            <x-form.date name="from_on" :label="$w('fields.seat_from')" :value="($seat ?? $c)->from_on->toDateString()" :help="$new ? $w('help.seat_from') : null" />
            @unless ($new)<x-form.number name="sort" :decimals="0" :label="$w('fields.sort')" :value="$seat->sort" :help="$w('help.sort')" />@endunless
        </div>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __($new ? 'committees.add' : 'ui.save') }}</button>@if ($new)<button type="submit" name="next" value="1" class="btn-secondary">{{ $w('add_next') }}</button>@endif<a href="{{ route('panel.committees.show', $c) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @unless ($new)
        <div class="mt-4 max-w-2xl space-y-3">
            @if ($seat->until_on === null)
                <section class="card"><h2 class="font-semibold">{{ $w('leave.title') }}</h2><p class="help !mt-0">{{ $w('leave.help') }}</p>
                    <form method="POST" action="{{ route('panel.committees.people.leave', [$c, $seat]) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="day" :label="$w('fields.day')" :value="$c->ended_on?->toDateString() ?? CommunitySettings::today()" required /><x-form.text name="reason" :label="$w('fields.reason')" maxlength="200" /><button type="submit" class="btn-secondary">{{ $w('leave.button') }}</button></form></section>
            @endif
            <details class="card"><summary class="cursor-pointer font-semibold">{{ $w('remove.title') }}</summary><p class="help">{{ $w('remove.help') }}</p><form method="POST" action="{{ route('panel.committees.people.destroy', [$c, $seat]) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ $w('remove.button') }}</button></form></details>
        </div>
    @endunless
</x-layouts.panel>
