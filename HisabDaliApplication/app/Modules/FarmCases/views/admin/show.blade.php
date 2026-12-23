{{-- M27.04 One question for an expert (/admin/farm_cases/{id}). Needs $case, $messages, $entries, $me, $formKey, $published, $experts, $guessed, $before. Added by hand (batch 25). --}}
@php use App\Modules\FarmCases\Models\FarmCase; use App\Modules\FarmCases\Models\FarmCaseMessage; use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Display; $mine = (string) $case->expert_id === $me; $button = '!bg-indigo-600 hover:!bg-indigo-700'; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '-'; $max = ((array) CaseSettings::get('answer'))[1]; $old = old('kind'); @endphp
<x-layouts.admin :title="$case->number">
    <a href="{{ route('admin.farm_cases.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('farm_cases.admin.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold">{{ $case->crop?->label() }} · {{ $case->business?->name }}</h1>@include('farm_cases::partials.state')@if ($case->isLate())<span class="text-sm font-semibold text-rose-700">{{ __('farm_cases.admin.late') }}</span>@endif</div>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">@include('farm_cases::partials.facts')<p class="mt-2 text-xs text-gray-500"><span class="font-mono">{{ $case->number }}</span> · {{ __('farm_cases.admin.sent') }} {{ $time($case->sent_at) }} · {{ __('farm_cases.admin.due') }} {{ $time($case->due_at) }} · {{ __('farm_cases.admin.expert') }}: {{ $case->expert?->name ?? '-' }}</p></section>
            @if ($guessed !== [])
                <section class="rounded-xl bg-amber-50 p-4 text-sm text-amber-950"><p class="font-semibold">{{ __('farm_cases.admin.ai_said') }}</p>
                    <ul class="list-disc pl-5">@foreach ((array) $case->look->guesses as $guess)@if (isset($guessed[$guess['key']]))<li>{{ $guessed[$guess['key']]->name() }} ({{ __('crop_photos.sure.'.$guess['sure']) }})</li>@endif @endforeach</ul>
                    @if ($case->look->outcome)<p>{{ __('farm_cases.admin.farmer_said', ['word' => __('crop_photos.outcomes.'.$case->look->outcome).($case->look->matched_key && isset($guessed[$case->look->matched_key]) ? ': '.$guessed[$case->look->matched_key]->name() : '')]) }}</p>@endif
                </section>
            @endif
            @include('farm_cases::partials.messages', ['viewer' => 'expert', 'photoRoute' => 'admin.farm_cases.photo'])
            @if ($case->photos_gone_at)<p class="help">{{ __('farm_cases.photos_gone') }}</p>@endif
            @include('farm_cases::partials.end')

            @allowed('admin.farm_case.answer')
                @if ($case->state === FarmCase::SENT)
                    <form method="POST" action="{{ route('admin.farm_cases.take', $case) }}" class="card flex flex-wrap items-center gap-3">@csrf<p class="text-sm">{{ __('farm_cases.admin.take_help') }}</p><button type="submit" class="btn-primary {{ $button }}">{{ __('farm_cases.admin.take') }}</button></form>
                @elseif ($mine && ! $case->hasEnded())
                    <form method="POST" action="{{ route('admin.farm_cases.speak', $case) }}" enctype="multipart/form-data" class="card space-y-4" novalidate>
                        @csrf
                        <input type="hidden" name="form_key" value="{{ $formKey }}">
                        <h2 class="font-semibold">{{ __('farm_cases.admin.write') }}</h2>
                        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ __('farm_cases.admin.dose_rule') }}</p>
                        <div>
                            <label for="body" class="label">{{ __('farm_cases.message') }}</label>
                            <textarea id="body" name="body" rows="6" maxlength="{{ $max }}" class="input" required>{{ $old === FarmCaseMessage::NOTE ? '' : old('body') }}</textarea>
                            @if ($old !== FarmCaseMessage::NOTE)@error('body')<p class="error">{{ $message }}</p>@enderror @endif
                        </div>
                        <fieldset>
                            <legend class="label">{{ __('farm_cases.fields.entries') }}</legend>
                            @if ($published->isEmpty())
                                <p class="help">{{ __('farm_cases.admin.no_entries') }}</p>
                            @else
                                <div class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-gray-200 p-2">
                                    @foreach ($published as $entry)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="entries[]" value="{{ $entry->key }}" @checked(in_array($entry->key, (array) old('entries', []), true)) class="mt-1"> <span>{{ $entry->name() }} <span class="text-gray-500">{{ $entry->shortSigns(80) }}</span></span></label>@endforeach
                                </div>
                            @endif
                            @error('entries')<p class="error">{{ $message }}</p>@enderror
                        </fieldset>
                        @include('crop_photos::partials.pictures', ['most' => (int) CaseSettings::get('photos'), 'required' => false, 'label' => __('farm_cases.admin.pictures_add')])
                        <x-form.checkbox name="see_somebody" :label="__('farm_cases.admin.see_somebody')" :help="__('farm_cases.admin.see_somebody_help')" :checked="$case->see_somebody" />
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" name="kind" value="answer" class="btn-primary {{ $button }}">{{ __('farm_cases.admin.answer') }}</button>
                            <button type="submit" name="kind" value="ask_back" class="btn-secondary">{{ __('farm_cases.admin.ask_back') }}</button>
                        </div>
                    </form>
                @endif
            @endallowed
        </div>
        <aside class="space-y-4 text-sm">
            @allowed('admin.farm_case.answer')
                <form method="POST" action="{{ route('admin.farm_cases.speak', $case) }}" class="card space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="kind" value="note">
                    <label for="note_body" class="label">{{ __('farm_cases.admin.note') }}</label>
                    <textarea id="note_body" name="body" rows="3" maxlength="{{ $max }}" class="input" required>{{ $old === FarmCaseMessage::NOTE ? old('body') : '' }}</textarea>
                    <p class="help">{{ __('farm_cases.admin.note_help') }}</p>
                    <button type="submit" class="btn-secondary">{{ __('farm_cases.admin.note_save') }}</button>
                </form>
                @if ($mine && ! $case->hasEnded())
                    <form method="POST" action="{{ route('admin.farm_cases.hand', $case) }}" class="card space-y-3" novalidate>
                        @csrf
                        <x-form.select name="to" :label="__('farm_cases.fields.to')" :options="($case->state === FarmCase::TAKEN ? ['queue' => __('farm_cases.admin.queue')] : []) + $experts" required />
                        <x-form.textarea name="note" :label="__('farm_cases.fields.note')" maxlength="500" />
                        <button type="submit" class="btn-secondary">{{ __('farm_cases.admin.hand') }}</button>
                    </form>
                @endif
            @endallowed
            @if ($before->isNotEmpty())
                <section class="card"><h2 class="mb-1 font-semibold">{{ __('farm_cases.admin.before') }}</h2><ul class="space-y-1">@foreach ($before as $other)<li><a href="{{ route('admin.farm_cases.show', $other) }}" class="font-mono text-indigo-700 hover:underline">{{ $other->number }}</a> · {{ $time($other->sent_at) }} · {{ __('farm_cases.states.'.$other->state) }}</li>@endforeach</ul></section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
