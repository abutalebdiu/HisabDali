{{-- M15.14 Who wants to come and see the seller's vehicles and machines (/panel/viewings). Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\ListingViewing;
    use App\Modules\BigListings\Support\Viewings;
    use App\Modules\BigListings\Support\ViewingTimes;
    use App\Support\Display;
@endphp
<x-layouts.panel :title="__('listing_viewings.title')">
    <h1 class="text-xl font-semibold">{{ __('listing_viewings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('listing_viewings.intro') }}</p>
    @error('step')<p class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

    <nav class="mb-4 flex flex-wrap gap-2">
        @foreach ($counts as $key => $n)
            <a href="{{ route('panel.viewings.index', ['show' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('listing_viewings.tabs.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>

    @if ($viewings->isEmpty())
        <p class="card text-gray-600">{{ __('listing_viewings.empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($viewings as $viewing)
                @php
                    $steps = Viewings::sellerSteps($viewing);
                    // What was typed belongs to the row it was typed in.
                    $here = old('viewing') === (string) $viewing->id;
                    $go = route('panel.viewings.step', $viewing);
                    $id = 'v'.$loop->iteration;
                @endphp
                <li class="card text-sm" id="v-{{ $viewing->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900">{{ __($viewing->meets_at ? 'listing_viewings.agreed_at' : ($viewing->state === ListingViewing::OFFERED ? 'listing_viewings.offered' : 'listing_viewings.wanted'), ['time' => ListingViewing::timeText($viewing->at())]) }}</p>
                            <p><a href="{{ route('panel.big_listings.show', $viewing->online_listing_id) }}" class="text-emerald-700 hover:underline">{{ $viewing->listing->title() }}</a></p>
                            <p class="text-gray-700">{{ $viewing->person_name }}@if ($viewing->person_mobile !== '') · <a href="tel:{{ $viewing->person_mobile }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits((string) preg_replace('/^\+88/', '', $viewing->person_mobile)) }}</a>@endif</p>
                            @if ($viewing->note)<p class="mt-1 break-words text-gray-600"><span class="text-gray-500">{{ __('listing_viewings.wrote') }}:</span> {{ $viewing->note }}</p>@endif
                            @if ($viewing->answer)<p class="mt-1 break-words text-gray-600"><span class="text-gray-500">{{ __('listing_viewings.fields.answer') }}:</span> {{ $viewing->answer }}</p>@endif
                        </div>
                        @include('big_listings::viewings._state')
                    </div>
                    @allowed('commerce.seller.order.update')
                    @if ($steps !== [])
                        <div class="mt-3 flex flex-wrap items-start gap-2">
                            @foreach (array_intersect(['accept', 'done', 'missed'], $steps) as $step)
                                <form method="POST" action="{{ $go }}">@csrf<input type="hidden" name="step" value="{{ $step }}"><button type="submit" class="{{ $step === 'missed' ? 'btn-secondary' : 'btn-primary' }}">{{ __('listing_viewings.steps.'.$step) }}</button></form>
                            @endforeach
                        </div>
                        @if (in_array('offer', $steps, true) && ($days = ViewingTimes::days($viewing->listing->big)) !== [])
                            <details class="mt-3" @if ($here && old('step') === 'offer') open @endif>
                                <summary class="cursor-pointer font-medium text-emerald-700">{{ __('listing_viewings.steps.offer') }}</summary>
                                <form method="POST" action="{{ $go }}" class="mt-2 grid gap-3 sm:grid-cols-3" novalidate>
                                    @csrf
                                    <input type="hidden" name="step" value="offer">
                                    @foreach (['day' => $days, 'time' => ViewingTimes::times($viewing->listing->big)] as $field => $options)
                                        <div>
                                            <label for="{{ $id.$field }}" class="label">{{ __('listing_viewings.fields.'.$field) }}</label>
                                            <select id="{{ $id.$field }}" name="{{ $field }}" class="input"><option value="">{{ __('ui.select_one') }}</option>
                                                @foreach ($options as $value => $label)<option value="{{ $value }}" @selected($here && old($field) === (string) $value)>{{ $label }}</option>@endforeach
                                            </select>
                                            @if ($here)@error($field)<p class="error">{{ $message }}</p>@enderror @endif
                                        </div>
                                    @endforeach
                                    <div><label for="{{ $id }}w1" class="label">{{ __('listing_viewings.fields.answer') }}</label><input id="{{ $id }}w1" name="answer" maxlength="300" class="input" value="{{ $here ? old('answer') : '' }}"></div>
                                    <div class="sm:col-span-3"><button type="submit" class="btn-secondary">{{ __('listing_viewings.steps.offer') }}</button></div>
                                </form>
                            </details>
                        @endif
                        @foreach (array_intersect(['refuse', 'call_off'], $steps) as $step)
                            <details class="mt-3" @if ($here && old('step') === $step) open @endif>
                                <summary class="cursor-pointer font-medium text-red-700">{{ __('listing_viewings.steps.'.$step) }}</summary>
                                <form method="POST" action="{{ $go }}" class="mt-2 max-w-lg" novalidate>
                                    @csrf
                                    <input type="hidden" name="step" value="{{ $step }}">
                                    <label for="{{ $id.$step }}" class="label">{{ __('listing_viewings.fields.answer') }}</label>
                                    <input id="{{ $id.$step }}" name="answer" maxlength="300" class="input" value="{{ $here ? old('answer') : '' }}">
                                    <p class="help">{{ __('listing_viewings.answer_help') }}</p>
                                    @if ($here)@error('answer')<p class="error">{{ $message }}</p>@enderror @endif
                                    <button type="submit" class="btn-secondary mt-2">{{ __('listing_viewings.steps.'.$step) }}</button>
                                </form>
                            </details>
                        @endforeach
                    @endif
                    @endallowed
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $viewings->links() }}</div>
    @endif
</x-layouts.panel>
