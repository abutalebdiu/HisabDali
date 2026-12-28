{{-- M66.03 Names of goods to pick from, once on a page. Needs $names. Added by hand (batch 39). --}}
<datalist id="school_goods">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
