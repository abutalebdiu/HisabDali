{{-- M54.06 Handing over: what the books say, boxes for what is counted, and what is still open. Needs $sheet (Handover::now), $to, $toKey, $toName, $from, $login, $key. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MessPeople\Support\Handover; $w = fn (string $k, array $v = []) => __('mess_people.handover.'.$k, $v); @endphp
<x-layouts.panel :title="$w('hand_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_manager.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold">{{ $w('hand_title') }}</h1>
    <p class="mb-4 text-lg">{{ $w('from_to', ['from' => $from, 'to' => $toName]) }}</p>
    @unless ($login)<p class="card mb-4 max-w-2xl text-sm text-amber-900">{{ $w('no_login', ['name' => $toName]) }}</p>@endunless
    <form method="POST" action="{{ route('panel.mess_manager.store') }}" class="space-y-4" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}"><input type="hidden" name="to" value="{{ $toKey }}">
        @error('to')<p class="error">{{ $message }}</p>@enderror
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('money') }}</h2><p class="help">{{ $w('money_help') }}</p>@error('count')<p class="error">{{ $message }}</p>@enderror
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($sheet['money'] as $row)
                    <li class="grid items-center gap-2 py-3 sm:grid-cols-2"><p><span class="font-medium">{{ $row['name'] }}</span><span class="block text-sm text-gray-600">{{ $w('book') }}: {{ Money::signed($row['book']) }}</span></p>
                        <div><input type="hidden" name="seen[{{ $row['id'] }}]" value="{{ $row['book'] }}"><input type="text" inputmode="decimal" name="counted[{{ $row['id'] }}]" value="{{ old('counted.'.$row['id']) }}" class="input" placeholder="{{ $w('counted') }}" aria-label="{{ $row['name'] }}: {{ $w('counted') }}">@error('counted.'.$row['id'])<p class="error">{{ $message }}</p>@enderror</div></li>
                @endforeach
            </ul>
            <label class="mt-2 flex items-start gap-2"><input type="checkbox" name="post" value="1" class="mt-1" @checked(old('post'))> <span>{{ $w('post') }}<span class="help block">{{ $w('post_help') }}</span></span></label>
        </section>
        @include('mess_people::manager.open')
        <section class="card max-w-2xl"><x-form.textarea name="words" :label="__('mess_people.fields.words')" rows="2" maxlength="500" /><p class="help mt-2">{{ $w('rights') }}</p><button type="submit" class="btn-primary mt-3">{{ $w('save') }}</button></section>
    </form>
</x-layouts.panel>
