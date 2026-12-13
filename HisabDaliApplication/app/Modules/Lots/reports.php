<?php

/*
 * M09.03 Registry declarations of the Lots module (module key core.inventory: lots belong to
 * stock, M09). Added by hand (batch 7). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php.
 *
 * One dashboard card, "মেয়াদ শেষের পথে" (FR-M09.03-13). Its permission is the stock view key
 * (core.inventory.stock.view) so the registry check passes before core.inventory.lot.view is in
 * Permissions::rows(); each row opens the lot only for holders of core.inventory.lot.view.
 * The low-stock card is core.report.low_stock of the Reports module (M23.03), not repeated here.
 */

use App\Modules\Lots\Support\Cards\ExpiringLotsCard;

return [
    'module' => 'core.inventory',
    'reports' => [],
    'cards' => [
        [
            'key' => 'core.inventory.lot_expiry', 'label_bn' => 'মেয়াদ শেষের পথে', 'label_en' => 'Lots near expiry',
            'permission' => 'core.inventory.stock.view', 'money_permission' => null,
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'local',
            'route_web' => 'panel.lots.alerts', 'requires_modules' => ['core.inventory'], 'sort' => 65, 'provider' => ExpiringLotsCard::class,
        ],
    ],
];
