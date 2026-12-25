{{-- M54.02 The own page for a login that is no member of the mess (yet). Added by hand (batch 33). --}}
@php $w = fn (string $k, array $v = []) => __('my_mess.'.$k, $v); $may = \App\Support\Access\Access::allows('home.mess.member.manage') && \Illuminate\Support\Facades\Route::has('panel.mess_members.index'); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    <div class="card max-w-xl space-y-2"><p>{{ $w('nobody.text') }}</p>
        @if ($may)<p>{{ $w('nobody.owner') }}</p><p><a class="btn-primary" href="{{ route('panel.mess_members.index') }}">{{ $w('nobody.to_members') }}</a></p>
        @else<p>{{ $w('nobody.ask') }}</p>@if ($manager !== '')<p>{{ $w('manager', ['name' => $manager]) }}</p>@endif @endif</div>
</x-layouts.panel>
