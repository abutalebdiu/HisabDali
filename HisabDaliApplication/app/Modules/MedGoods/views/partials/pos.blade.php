{{-- M83.03 The counter of a pharmacy: found by generic and company, piece, strip and box on a line by one tap, other brands of the same generic. Nothing for every other business. Added by hand (batch 46). --}}
@includeWhen(\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M83'), 'med_goods::partials.js')
