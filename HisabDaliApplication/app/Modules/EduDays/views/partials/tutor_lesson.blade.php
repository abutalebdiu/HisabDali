{{-- M75.03 One lesson of a day of a tutor: two big buttons, or what was written. Needs $l (Sessions::on), $record, $key. Added by hand (batch 44). --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Modules\EduDays\Models\EduSession; $s = $l->session; $t = fn (string $k, array $v = []) => __('edu_days.tutor.'.$k, $v); $hidden = ['form_key' => $key, 'group' => $l->group->getKey(), 'day' => $l->day, 'from' => $l->from, 'until' => $l->until]; @endphp
<li @class(['card', 'text-gray-500' => $l->off, 'border-emerald-300' => $s?->isHeld()])>
    <p class="font-semibold">{{ $l->group->label() }}</p>
    <p class="text-sm text-gray-600">{{ $l->from === '' ? $t('no_time') : Lessons::span($l->from, $l->until) }}@if (! $l->planned) · {{ $t('extra') }}@endif</p>
    @if ($l->off)<p class="mt-1 text-sm">{{ $t('off', ['why' => $l->why]) }}</p>
    @elseif ($s !== null)<p @class(['mt-2 font-medium', 'text-emerald-800' => $s->isHeld(), 'text-amber-800' => ! $s->isHeld()])>{{ $s->isHeld() ? $t('held') : $t('missed', ['why' => $t('why.'.$s->why)]) }}</p>
        @if ($record)<details class="mt-1 text-sm"><summary class="cursor-pointer text-gray-600">{{ $t('change') }}</summary><form method="POST" action="{{ route('panel.tutor_days.undo', $s) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $t('undo') }}</button></form></details>@endif
    @elseif ($record)
        <div class="mt-3 grid grid-cols-2 items-start gap-3">
            <form method="POST" action="{{ route('panel.tutor_days.store') }}">@csrf @foreach ($hidden as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="state" value="{{ EduSession::HELD }}"><button type="submit" class="btn-primary min-h-14 w-full text-lg">{{ $t('yes') }}</button></form>
            <details><summary class="btn-secondary min-h-14 w-full cursor-pointer list-none text-lg">{{ $t('no') }}</summary>
                <form method="POST" action="{{ route('panel.tutor_days.store') }}" class="mt-2 space-y-2">@csrf @foreach ($hidden as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="state" value="{{ EduSession::MISSED }}">
                    <p class="text-sm text-gray-600">{{ $t('no_why') }}</p>@foreach (EduSession::WHY as $why)<button type="submit" name="why" value="{{ $why }}" class="btn-secondary w-full">{{ $t('why.'.$why) }}</button>@endforeach</form></details>
        </div>
    @else<p class="mt-1 text-sm text-amber-800">{{ $t('not_yet') }}</p>@endif
</li>
