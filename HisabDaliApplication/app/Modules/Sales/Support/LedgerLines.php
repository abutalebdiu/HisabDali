<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\StockAccounts;

/**
 * Builds the ledger lines of a sale, collection or return in the list form
 * Posting::post takes. Lines of the same account, side and dimensions are
 * added together; a debit and a credit on one account are never netted
 * (FR-M12.01-07); zero lines are left out (Posting drops them too). Every
 * line names all three dimensions, so the voucher's default party never
 * lands on a cash or stock line by accident.
 */
final class LedgerLines
{
    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    public function debit(string $account, int $paisa, ?string $party = null, ?string $operation = null, ?string $asset = null): self
    {
        return $this->add($account, 'debit', $paisa, $party, $operation, $asset);
    }

    public function credit(string $account, int $paisa, ?string $party = null, ?string $operation = null, ?string $asset = null): self
    {
        return $this->add($account, 'credit', $paisa, $party, $operation, $asset);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_values(array_filter($this->rows, fn ($r) => ($r['debit'] ?? 0) > 0 || ($r['credit'] ?? 0) > 0));
    }

    /** Σ debit − Σ credit (0 when balanced). */
    public function difference(): int
    {
        $d = 0;
        foreach ($this->rows as $r) {
            $d += ($r['debit'] ?? 0) - ($r['credit'] ?? 0);
        }

        return $d;
    }

    private function add(string $account, string $side, int $paisa, ?string $party, ?string $operation, ?string $asset): self
    {
        if ($paisa <= 0) {
            return $this;
        }

        $key = implode('|', [$account, $side, $party, $operation, $asset]);
        $this->rows[$key] ??= ['account' => $account, $side => 0, 'party_id' => $party, 'operation_id' => $operation, 'asset_id' => $asset];
        $this->rows[$key][$side] += $paisa;

        return $this;
    }

    /** produce, input, goods or service: the kind that picks the income and stock accounts. */
    public static function kindOf(Item $item): string
    {
        return $item->item_type === 'service' ? 'service' : StockAccounts::kindOf($item);
    }

    /** Income account code of an item (BR-M12.01-04). */
    public static function incomeAccount(Business $business, Item $item): string
    {
        // Batch 46 (M82.05): the service charge of a restaurant is no sale of food.
        if ($item->item_type === 'service' && \App\Modules\RestBills\Support\ServiceCharge::isItem($business, (string) $item->getKey())) {
            return \App\Modules\RestBills\Support\ServiceCharge::account($business);
        }

        // Batch 47 (M84.03): parts a garage brought from another shop are sold goods, no service.
        if ($item->item_type === 'service' && \App\Modules\GarageBills\Support\GarageItems::isOutside($business, (string) $item->getKey())) {
            return SalesSettings::incomeAccount($business, 'goods');
        }

        return SalesSettings::incomeAccount($business, self::kindOf($item));
    }
}
