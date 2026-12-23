{{-- M27.03 One version of an entry for the admin: as the farmer sees it, the next step, pictures, versions. Needs $entry, $versions, $changed, $missing, $last. Added by hand (batch 25). --}}
@php
    use App\Modules\FarmKnowledge\Models\KnowledgePhoto; use App\Modules\FarmKnowledge\Support\Entries; use App\Modules\FarmKnowledge\Support\KnowledgeSettings; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.farm_knowledge.update'); $check = Access::allows('admin.farm_knowledge.approve');
    $wrote = $entry->wroteIt((string) auth('admin')->id()); $draft = $entry->isWriting(); $waits = $entry->state === 'in_check';
    $fields = fn (array $keys) => collect($keys)->map(fn ($k) => __('farm_knowledge.fields.'.$k))->join(', ');
@endphp
<x-layouts.admin :title="$entry->name()">
    @include('farm_knowledge::admin.nav', ['active' => 'list'])
    <h1 class="flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $entry->name() }} @include('farm_knowledge::admin.state', ['state' => $entry->stateNow()])</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ $entry->otherName() }} · {{ $entry->kindLabel() }} · {{ $entry->forWhat() }} · {{ __('farm_knowledge.admin.version', ['version' => Display::number($entry->version)]) }} · <span class="font-mono">{{ $entry->key }}</span></p>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror
    @if ($entry->state === 'withdrawn')<p class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ __('farm_knowledge.admin.withdrawn', ['name' => $entry->withdrawer?->name, 'date' => Display::date($entry->withdrawn_at?->timezone('Asia/Dhaka')), 'reason' => $entry->withdraw_reason]) }}</p>@endif
    @if ($draft && $entry->back_note)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('farm_knowledge.admin.back_note', ['note' => $entry->back_note]) }}</p>@endif
    @foreach ($entry->reports as $report)<p class="mb-2 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $report->business?->name }}: {{ $report->text }} <a href="{{ route('admin.farm_knowledge.reports') }}" class="underline">{{ __('farm_knowledge.admin.nav_reports') }}</a></p>@endforeach

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <h2 class="mb-3 border-b border-gray-200 pb-2 text-sm font-medium text-gray-600">{{ __('farm_knowledge.admin.as_farmer') }}</h2>
                @include('farm_knowledge::partials.entry', ['entry' => $entry, 'dose' => $entry->mayShowDose()])
                {{-- The admins also see doses that farmers do not see: a draft, one to be checked, an old one. --}}
                @if (! $entry->mayShowDose() && $entry->treatments->isNotEmpty())
                    <h3 class="mt-4 mb-2 font-semibold">{{ __('farm_knowledge.treatments') }}</h3>
                    <div class="space-y-3">
                        @foreach ($entry->treatments as $treatment)
                            @include('farm_knowledge::partials.treatment', ['treatment' => $treatment, 'entry' => $entry])
                            @if (($gaps = Entries::missingIn($treatment, $entry)) !== [])<p class="text-sm text-rose-700">{{ __('farm_knowledge.admin.treatment_missing', ['fields' => collect($gaps)->map(fn ($g) => __('farm_knowledge.treatment.'.$g))->join(', ')]) }}</p>@endif
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($draft && $may)
                <section class="card" id="photos">
                    <h2 class="font-semibold">{{ __('farm_knowledge.fields.photos') }}</h2>
                    <p class="help mb-3">{{ __('farm_knowledge.admin.photos_help') }}</p>
                    @foreach ($entry->photos as $photo)
                        <form method="POST" action="{{ route('admin.farm_knowledge.photos.destroy', [$entry, $photo->getKey()]) }}" class="mb-2 flex flex-wrap items-center gap-3 text-sm">
                            @csrf
                            @method('DELETE')
                            <img src="{{ $photo->url(small: true) }}" alt="" loading="lazy" class="h-12 w-12 rounded bg-gray-100 object-cover"><span>{{ $photo->caption }} · {{ $photo->taken_by }} · {{ __('farm_knowledge.rights.'.$photo->right) }}@if ($photo->right_note): {{ $photo->right_note }}@endif</span><button type="submit" class="btn-link text-rose-700">{{ __('farm_knowledge.admin.photo_remove') }}</button>
                        </form>
                    @endforeach
                    @if ($entry->photos->count() < (int) KnowledgeSettings::get('photos_max'))
                        <form method="POST" action="{{ route('admin.farm_knowledge.photos.store', $entry) }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                            @csrf
                            <div><label class="label" for="photo">{{ __('farm_knowledge.photo.photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
                            <x-form.text name="caption" :label="__('farm_knowledge.photo.caption')" maxlength="160" />
                            <x-form.text name="taken_by" :label="__('farm_knowledge.photo.taken_by')" maxlength="120" required />
                            <x-form.select name="right" :label="__('farm_knowledge.photo.right')" :options="collect(KnowledgePhoto::RIGHTS)->mapWithKeys(fn ($r) => [$r => __('farm_knowledge.rights.'.$r)])->all()" required />
                            <x-form.text name="right_note" :label="__('farm_knowledge.photo.right_note')" maxlength="200" />
                            <div class="self-end"><button type="submit" class="btn-secondary">{{ __('farm_knowledge.admin.photo_add') }}</button></div>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <div class="space-y-4">
            @if (! $may && ! $check)<p class="card text-sm text-gray-600">{{ __('farm_knowledge.admin.view_only') }}</p>@endif
            @if ($draft && $may)
                <section class="card space-y-3">
                    @if ($missing !== [])<div class="text-sm"><p class="font-medium">{{ __('farm_knowledge.admin.missing') }}</p><ul class="list-disc pl-5 text-rose-700">@foreach ($missing as $key)<li>{{ __('farm_knowledge.missing.'.$key) }}</li>@endforeach</ul></div>@endif
                    <a href="{{ route('admin.farm_knowledge.edit', $entry) }}" class="btn-secondary w-full text-center">{{ __('farm_knowledge.admin.edit_button') }}</a>
                    @if ($missing === [])<form method="POST" action="{{ route('admin.farm_knowledge.send', $entry) }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 w-full">{{ __('farm_knowledge.admin.send') }}</button></form>@endif
                    <form method="POST" action="{{ route('admin.farm_knowledge.destroy', $entry) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('farm_knowledge.admin.delete') }}</button></form>
                </section>
            @endif
            @if ($waits || $entry->isShown())
                @if ($check && ! $wrote)
                    <form method="POST" action="{{ route('admin.farm_knowledge.'.($waits ? 'publish' : 'recheck'), $entry) }}" class="card space-y-3" novalidate>
                        @csrf
                        <h2 class="font-semibold">{{ __('farm_knowledge.admin.'.($waits ? 'check_title' : 'recheck_title')) }}</h2>
                        <p class="text-sm text-gray-600">{{ __('farm_knowledge.admin.'.($waits ? 'check_help' : 'recheck_help')) }}@if (! $waits && $entry->check_again_on) {{ __('farm_knowledge.admin.check_on', ['date' => Display::date($entry->check_again_on)]) }}@endif</p>
                        <x-form.text name="checker_name" :label="__('farm_knowledge.step.checker_name')" :value="$last['name']" maxlength="100" required />
                        <x-form.text name="checker_post" :label="__('farm_knowledge.step.checker_post')" :value="$last['post']" maxlength="160" required />
                        <x-form.checkbox name="sure" :label="__('farm_knowledge.admin.sure')" />
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('farm_knowledge.admin.'.($waits ? 'publish' : 'recheck')) }}</button>
                    </form>
                @elseif ($wrote && ($waits || $check))
                    <p class="card text-sm text-gray-700">{{ __('farm_knowledge.admin.own') }}</p>
                @endif
            @endif
            @if ($waits && $may && ($wrote || $check))
                <form method="POST" action="{{ route('admin.farm_knowledge.back', $entry) }}" class="card space-y-3" novalidate>
                    @csrf
                    <x-form.textarea name="back_note" :label="__('farm_knowledge.step.back_note')" maxlength="500" required />
                    <button type="submit" class="btn-secondary">{{ __('farm_knowledge.admin.'.($wrote ? 'take_back' : 'back')) }}</button>
                </form>
            @endif
            @if (($entry->isShown() || $entry->state === 'withdrawn') && $may)<form method="POST" action="{{ route('admin.farm_knowledge.version', $entry) }}" class="card">@csrf<button type="submit" class="btn-secondary w-full">{{ __('farm_knowledge.admin.new_version') }}</button></form>@endif
            @if ($entry->isShown() && $check)
                <form method="POST" action="{{ route('admin.farm_knowledge.withdraw', $entry) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('farm_knowledge.admin.withdraw_title') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('farm_knowledge.admin.withdraw_help') }}</p>
                    <x-form.textarea name="reason" :label="__('farm_knowledge.step.reason')" maxlength="500" required />
                    <button type="submit" class="btn-danger">{{ __('farm_knowledge.admin.withdraw') }}</button>
                </form>
            @endif
            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('farm_knowledge.admin.versions') }}</h2>
                <ol class="space-y-3 text-sm">
                    @foreach ($versions as $v)
                        <li>
                            <a href="{{ route('admin.farm_knowledge.show', $v) }}" @if ($v->is($entry)) aria-current="true" @endif class="font-medium text-indigo-700 hover:underline">{{ __('farm_knowledge.admin.version', ['version' => Display::number($v->version)]) }}</a> @include('farm_knowledge::admin.state', ['state' => $v->stateNow()])
                            <span class="block text-gray-600">{{ __('farm_knowledge.admin.written_by', ['name' => $v->creator?->name]) }}, {{ Display::date($v->created_at->timezone('Asia/Dhaka')) }}</span>
                            @if ($v->checked_at)<span class="block text-gray-600">{{ __('farm_knowledge.checked_by', ['name' => $v->checker_name, 'post' => $v->checker_post, 'date' => Display::date($v->checked_at->timezone('Asia/Dhaka'))]) }}</span>@endif
                            @if ($v->change_note)<span class="block">{{ $v->change_note }}</span>@endif
                            @if ($changed[$v->getKey()] !== [])<span class="block text-gray-600">{{ __('farm_knowledge.admin.changed', ['fields' => $fields($changed[$v->getKey()])]) }}</span>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</x-layouts.admin>
