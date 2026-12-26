{{-- M57.03, M58.04 The tabs of the farm this business is: poultry or dairy. Needs $at. Added by hand (batch 35). --}}
@php $farmTabs = \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M58') ? 'dairy_cows::partials.nav' : 'poultry_flocks::partials.nav'; @endphp
@includeIf($farmTabs, ['at' => $at])
