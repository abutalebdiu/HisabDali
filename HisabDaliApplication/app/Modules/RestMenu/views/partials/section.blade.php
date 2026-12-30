{{-- M82.01 Which part of the menu: one that is there, or a new word. Needs $sections (id => name), $value. Added by hand (batch 46). --}}
<div class="grid gap-4 sm:grid-cols-2">
    @if ($sections !== [])<x-form.select name="section_id" :label="__('rest_menu.fields.section_id')" :options="$sections" :value="$value ?? null" />@endif
    <x-form.text name="section_new" :label="__($sections === [] ? 'rest_menu.fields.section_id' : 'rest_menu.fields.section_new')" maxlength="60" :help="__('rest_menu.help.section')" />
</div>
