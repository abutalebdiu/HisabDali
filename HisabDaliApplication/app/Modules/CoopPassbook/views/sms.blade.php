{{-- M49.04 The account by SMS: choose, look at words and cost, say yes. Needs $members, $groups, $group, $one, $plan (null before the look), $monthly, $maySet, $open. Added by hand (batch 30). --}}
@php use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_passbook.sms.'.$k, $v); $p = $plan['preview'] ?? null; @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_passbook.index') }}" class="btn-link !px-0">← {{ __('coop_passbook.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ $w('help') }}</p>
    @foreach (['pick', 'pick.*'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @unless ($open)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('closed') }}</p>@endunless
    @if ($plan !== null)
        <section class="card max-w-3xl space-y-3 text-sm">
            @if ($plan['ready'] === [])<p>{{ $w('nobody') }}</p>
            @else
                <p class="text-gray-600">{{ $w('example') }}:</p><p class="rounded-lg bg-gray-50 px-3 py-2">{{ \App\Modules\CoopPassbook\Support\Statements::veiled() ? __('coop_passbook.hidden') : $plan['ready'][0]['body'] }}</p>
                <p class="font-medium">{{ $w('cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
                <p class="text-gray-600">{{ collect($plan['ready'])->map(fn ($r) => $r['party']->name)->join(', ') }}</p>
                @if (! $p['enough'])<p class="text-amber-800">{{ $w('not_enough') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('buy') }}</a>@endif</p>
                @elseif ($open)<form method="POST" action="{{ route('panel.coop_passbook.sms.send') }}">@csrf<input type="hidden" name="yes" value="1">@foreach ($plan['ready'] as $r)<input type="hidden" name="pick[]" value="{{ $r['party']->getKey() }}">@endforeach<button type="submit" class="btn-primary">{{ $w('send') }}</button></form>@endif
            @endif
            <p><a href="{{ route('panel.coop_passbook.sms') }}" class="underline">{{ $w('again') }}</a></p>
        </section>
    @else
        @if ($groups !== [] && $one === null)<form method="GET" action="{{ route('panel.coop_passbook.sms') }}" class="mb-3 flex gap-2"><select name="group" class="input w-auto" aria-label="{{ __('coop_members.fields.group_id') }}"><option value="">{{ __('coop_members.all_groups') }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected($id === $group)>{{ $name }}</option>@endforeach</select><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>@endif
        @if ($members->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('nobody') }}</p>
        @else
            <form method="POST" action="{{ route('panel.coop_passbook.sms.send') }}" class="max-w-3xl">@csrf
                <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($members as $m)
                    <li><label class="flex items-center gap-3 px-4 py-3"><input type="checkbox" name="pick[]" value="{{ $m['party']->getKey() }}" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($m['block'] === null) @disabled($m['block'] !== null)><span class="min-w-0 flex-1">{{ $m['party']->member_number ? Display::number($m['party']->member_number).'. ' : '' }}{{ $m['party']->name }}</span>@if ($m['block'])<span class="text-xs text-gray-600">{{ $w('blocks.'.$m['block']) }}</span>@endif</label></li>
                @endforeach</ul>
                @if ($members->contains(fn ($m) => $m['block'] === null))<button type="submit" class="btn-primary mt-3">{{ $w('look') }}</button>@else<p class="mt-3 text-sm text-amber-800">{{ $w('nobody') }}</p>@endif
            </form>
        @endif
        @if ($maySet && $one === null)
            <form method="POST" action="{{ route('panel.coop_passbook.sms.monthly') }}" class="card mt-4 max-w-3xl">@csrf<x-form.checkbox name="sms_monthly" :label="$w('monthly')" :checked="$monthly" :help="$w('monthly_help')" /><button type="submit" class="btn-secondary mt-3">{{ __('ui.save') }}</button></form>
        @endif
    @endif
</x-layouts.panel>
