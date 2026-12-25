{{-- M54.03 Planning a time: the order as a number beside each name, how many days each. Added by hand (batch 33). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_turns.plan.'.$k, $v); $n = 0; @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    @if ($members->isEmpty())<p class="card max-w-xl text-gray-600">{{ $w('nobody') }}</p>
    @else
        <form method="POST" action="{{ route('panel.mess_turns.plan.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
            <p class="text-sm text-gray-600">{{ $w('intro') }}</p>
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-3"><x-form.date name="from" :label="$w('fields.from')" :value="$from" :min="$today" required /><x-form.date name="until" :label="$w('fields.until')" :value="$until" :min="$today" required /><x-form.number name="days" :label="$w('fields.days')" :value="$days" :decimals="0" required /></div>
            <div><p class="label">{{ $w('fields.order') }}</p>@error('order')<p class="error">{{ $message }}</p>@enderror
                <ul class="divide-y divide-gray-100">@foreach ($members as $member)
                    @php $id = (string) $member->getKey(); $at = $member->eats ? ++$n : null; @endphp
                    <li class="flex items-center justify-between gap-3 py-2"><label for="order_{{ $id }}" class="flex-1">{{ $member->name() }}</label><input type="text" inputmode="numeric" autocomplete="off" id="order_{{ $id }}" name="order[{{ $id }}]" value="{{ old('order.'.$id, $at === null ? '' : Display::number($at)) }}" @class(['input !h-11 !w-16 text-center', 'input-error' => $errors->has('order.'.$id)])></li>@error('order.'.$id)<li class="error">{{ $message }}</li>@enderror
                @endforeach</ul></div>
            <div><label class="label" for="start">{{ $w('fields.start') }}</label><select class="input !h-12" id="start" name="start"><option value="">{{ $w('start_first') }}</option>@foreach ($members as $member)<option value="{{ $member->getKey() }}" @selected((string) old('start', $start) === (string) $member->getKey())>{{ $member->name() }}</option>@endforeach</select>@error('start')<p class="error">{{ $message }}</p>@enderror<p class="help">{{ $w('passes') }}</p></div>
            <x-form.checkbox name="replace" :label="$w('fields.replace')" :help="$w('replace_help')" />
            <div class="flex gap-2"><button type="submit" class="btn-primary px-6 py-3">{{ $w('save') }}</button><a href="{{ route('panel.mess_turns.index') }}" class="btn-secondary py-3">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
