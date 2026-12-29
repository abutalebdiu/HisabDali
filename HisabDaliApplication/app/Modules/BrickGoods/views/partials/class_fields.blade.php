{{-- M72.04 How many of each class: a number field for each. Needs $classes (BrickGood by id), $broken (are broken ones asked too). Added by hand (batch 43). --}}
<div class="grid grid-cols-2 gap-4" data-classes>
    @foreach ($classes as $id => $class)@if ($broken || ! $class->isBroken())<x-form.number :name="'classes['.$id.']'" :label="$class->label()" :decimals="0" class="!py-3 text-lg font-semibold" />@endif @endforeach
</div>
@error('classes')<p class="error" role="alert">{{ $message }}</p>@enderror
