{{-- M57.03, M58.04 The tabs of the farm this business is: poultry, dairy or (batch 36) cattle fattening. Needs $at. Added by hand (batch 35). --}}
@php $here = \App\Support\Access\CurrentBusiness::get(); $farmTabs = \App\Modules\Reports\Support\ModuleSwitch::on($here, 'M58') ? 'dairy_cows::partials.nav' : (\App\Modules\Reports\Support\ModuleSwitch::on($here, 'M59') ? 'fat_cattle::partials.nav' : 'poultry_flocks::partials.nav'); @endphp
@includeIf($farmTabs, ['at' => $at])
