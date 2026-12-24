{{-- M50.04, M51.03 A big repair, project or event, new or changed. Needs $work, $funds, $today, $key. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; $w = fn (string $k, array $v = []) => __('community_works.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $new = ! $work->exists; $title = $new ? $t('new') : $w('edit', ['name' => $work->name]); $fund = (string) old('fund_id', $work->fund_id); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? $to('index') : $to('show', $work) }}" class="btn-link !px-0">← {{ $new ? $t('title') : $work->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? $to('store') : $to('update', $work) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@else @method('PUT') @endif
        <x-form.text name="name" :label="$f('name')" :value="$work->name" maxlength="120" required :help="$t('name_help')" />
        @if ($type === \App\Modules\CommunityWorks\Support\Works::PROGRAM)<fieldset><legend class="label">{{ $f('is_event') }}</legend><div class="flex gap-4">@foreach ([0 => 'project', 1 => 'event'] as $v => $k)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="is_event" value="{{ $v }}" class="h-5 w-5" @checked((int) old('is_event', $work->is_event) === $v)> {{ $w($k) }}</label>@endforeach</div></fieldset>@endif
        <x-form.text name="place" :label="$f('place')" :value="$work->place" maxlength="160" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="budget" :label="$f('budget')" :value="$work->budget_paisa === null ? null : Money::toTaka($work->budget_paisa)" :help="$w('help.budget')" />
            @if ($funds !== [])<div><label for="fund_id" class="label">{{ $f('fund_id') }}</label><select id="fund_id" name="fund_id" class="input">@foreach ($funds as $id => $name)<option value="{{ $id }}" @selected($fund === (string) $id)>{{ $name }}</option>@endforeach</select>@error('fund_id')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <x-form.date name="starts_on" :label="$f('starts_on')" :value="$work->starts_on?->toDateString() ?? $today" required />
            <x-form.date name="ends_on" :label="$f('ends_on')" :value="$work->ends_on?->toDateString()" />
        </div>
        <x-form.textarea name="notes" :label="$f('notes')" :value="$work->notes" maxlength="1000" rows="3" />
        @if ($new)<x-form.checkbox name="started" :label="$f('started')" />@endif
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $new ? $to('index') : $to('show', $work) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
