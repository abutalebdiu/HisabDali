<?php

namespace App\Modules\Home\Support;

/**
 * For the models of HomeWords::COLUMNS: their words are encrypted when the
 * row belongs to a home, and read back like any other text. Added by hand
 * (batch 32).
 */
trait KeepsHomeWords
{
    public static function bootKeepsHomeWords(): void
    {
        static::saving(function (self $row) {
            foreach (HomeWords::COLUMNS[$row->getTable()] ?? [] as $column) {
                $raw = $row->getAttributes()[$column] ?? null;

                if (is_string($raw) && $raw !== '' && $row->isDirty($column) && Home::isPrivate((string) $row->business_id) && ! HomeWords::isHidden($raw)) {
                    // The same words again: keep what stands there.
                    $before = $row->getRawOriginal($column);
                    $row->setRawAttributes([$column => is_string($before) && HomeWords::show($before) === $raw && HomeWords::isHidden($before) ? $before : HomeWords::hide($raw)] + $row->getAttributes());
                }
            }
        });
    }

    public function initializeKeepsHomeWords(): void
    {
        $this->mergeCasts(array_fill_keys(HomeWords::COLUMNS[$this->getTable()] ?? [], HiddenWords::class));
    }
}
