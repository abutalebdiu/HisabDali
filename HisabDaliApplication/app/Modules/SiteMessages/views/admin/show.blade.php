{{-- One message from the website. Needs $message, $mobile (the whole number, only after a press), $notes, $others. Added by hand (batch 20). --}}
@php use App\Modules\SiteMessages\Models\SiteMessage; use App\Support\Access\Access; use App\Support\Display; $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); $may = Access::allows('admin.site_message.update'); @endphp
<x-layouts.admin :title="$message->number">
    <a href="{{ route('admin.site_messages.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('site_messages.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $message->subject }}</h1>
    <p class="mt-1 text-sm text-gray-600"><span class="font-mono">{{ $message->number }}</span> · {{ __('site_messages.kinds.'.$message->kind) }} · {{ $time($message->created_at) }} · <span class="font-medium">{{ $message->stateLabel() }}</span>@if ($message->isLate()) · <span class="font-medium text-red-700">{{ __('site_messages.late') }}</span>@endif</p>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                @if (filled($message->body))<p class="whitespace-pre-line break-words">{{ $message->body }}</p>@endif
                @if ($message->facts() !== [])
                    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                        @foreach ($message->facts() as $label => $value)<dt class="text-gray-500">{{ $label }}</dt><dd class="break-words">{{ $value }}</dd>@endforeach
                    </dl>
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('site_messages.service_note') }}</p>
                @endif
            </section>
            <section class="card">
                <h2 class="font-semibold">{{ __('site_messages.done_so_far') }}</h2>
                @forelse ($notes as $note)
                    <div class="mt-3 border-t border-gray-100 pt-3 text-sm">
                        <p class="text-xs text-gray-500">{{ $time($note->created_at) }} · {{ $note->admin?->name ?? '—' }} · {{ __('site_messages.states.'.$note->state) }}</p>
                        @if ($note->note)<p class="mt-1 whitespace-pre-line break-words">{{ $note->note }}</p>@endif
                    </div>
                @empty
                    <p class="mt-2 text-sm text-gray-600">{{ __('site_messages.nothing_yet') }}</p>
                @endforelse
            </section>
        </div>
        <div class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ $message->name }}</h2>
                @if ($mobile !== null)
                    <p class="mt-1 text-lg font-bold tracking-wide"><a href="tel:{{ $message->mobile }}" class="hover:underline">{{ $mobile }}</a></p>
                @else
                    <p class="mt-1">{{ $message->maskedMobile() }}</p>
                    @if ($may)
                        <form method="POST" action="{{ route('admin.site_messages.number', $message->number) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('site_messages.show_number') }}</button></form>
                        <p class="help">{{ __('site_messages.number_help') }}</p>
                    @endif
                @endif
                <p class="mt-2 text-gray-600">{{ $message->user_id === null ? __('site_messages.guest') : __('site_messages.has_account') }} · {{ __('site_messages.unproved') }}</p>
                @if ($others->isNotEmpty())
                    <h3 class="mt-3 font-medium">{{ __('site_messages.others') }}</h3>
                    <ul class="mt-1 space-y-1">@foreach ($others as $other)<li><a href="{{ route('admin.site_messages.show', $other->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $other->number }}</a> · {{ $other->stateLabel() }}</li>@endforeach</ul>
                @endif
            </section>
            @if ($may)
                <form method="POST" action="{{ route('admin.site_messages.work', $message->number) }}" class="card space-y-3">
                    @csrf
                    <x-form.textarea name="note" :label="__('site_messages.note')" rows="4" maxlength="1000" :help="__('site_messages.note_help')" />
                    <div class="flex flex-wrap gap-2">
                        @if ($message->isOpen())
                            <button type="submit" name="state" value="done" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('site_messages.do.done') }}</button>
                            <button type="submit" name="state" value="working" class="btn-secondary">{{ $message->state === SiteMessage::NEW ? __('site_messages.do.take') : __('site_messages.do.note') }}</button>
                            <button type="submit" name="state" value="spam" class="btn-secondary">{{ __('site_messages.do.spam') }}</button>
                        @else
                            <button type="submit" name="state" value="working" class="btn-secondary">{{ __('site_messages.do.reopen') }}</button>
                        @endif
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-layouts.admin>
