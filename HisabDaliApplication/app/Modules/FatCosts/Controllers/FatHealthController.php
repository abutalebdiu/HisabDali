<?php

namespace App\Modules\FatCosts\Controllers;

use App\Modules\DairyCosts\Controllers\DairyHealthController;

/** M59.02 Treatment, vaccines and worming of the fattening farm: the page of M58.04 with its own routes and words (meat, not milk). Added by hand (batch 36). */
class FatHealthController extends DairyHealthController
{
    protected const PAGE = 'panel.fat_costs.health';

    protected const VIEWS = 'fat_costs::health';
}
