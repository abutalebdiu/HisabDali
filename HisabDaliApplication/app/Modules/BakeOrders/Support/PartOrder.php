<?php

namespace App\Modules\BakeOrders\Support;

use App\Modules\Quotations\Models\Quotation;
use Carbon\CarbonInterface;

/**
 * M67.03, M70.05 An order that hangs on an ordinary sales order and is handed
 * over in parts: BakeOrder of a bakery, FactoryBuyerOrder of a factory.
 * OrderBook reads what was given, paid and is left of any of them, OrderMoney
 * takes, gives back and keeps their money. Beside these methods a model of it
 * has the columns quotation_id, needed_on, ended_on and discount_by and the
 * relation quotation. Added by hand (batch 42).
 *
 * @property string $quotation_id
 * @property CarbonInterface $needed_on
 * @property CarbonInterface|null $ended_on
 * @property string|null $discount_by
 * @property Quotation $quotation
 */
interface PartOrder
{
    public function getKey();

    public function number(): string;

    /** Nothing more is to be handed over, whatever was. */
    public function isOff(): bool;

    /** Lang file with papers.back, papers.kept, papers.kept_line, audit.back and audit.kept. */
    public function words(): string;

    /** Start of its lines in the audit log, "commerce.bakery.order". */
    public function auditKey(): string;

    public function auditType(): string;
}
