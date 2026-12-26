{{-- M63.01 The counter: lines of goods with an IMEI or serial get a field for it, and a scanned number puts that piece on the bill. The goods and their numbers come with the items (PosForms). Empty for a business without them. Written by hand (batch 38). --}}
@includeWhen(\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M63'), 'serials::partials.js')
