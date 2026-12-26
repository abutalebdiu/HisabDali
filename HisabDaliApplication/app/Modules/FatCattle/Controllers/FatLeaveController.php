<?php

namespace App\Modules\FatCattle\Controllers;

use App\Modules\DairyCows\Controllers\DairyCowLeaveController;

/** M59.01 An animal died, was given away or eaten at home, and comes back when that was written wrongly: the page of the dairy farm. Selling has a page of its own (M59.04). Added by hand (batch 36). */
class FatLeaveController extends DairyCowLeaveController
{
    protected const HOME = 'panel.fat_cattle';

    protected const HOWS = ['died', 'given', 'eaten'];
}
