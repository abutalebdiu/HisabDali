<?php

namespace App\Modules\Forms\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * M31.07 min_field / max_field (BR-M31.07-04): this value may not be before
 * (min) or after (max) another field of the same type, for example lease_to
 * with min_field "lease_from". Added by hand (batch 8).
 *
 * Checked only when both values are filled; dates compare as YYYY-MM-DD,
 * numbers as numbers. Messages MSG-M31.07-08 / -09 (dates) and their number
 * twins, naming the other field by its label.
 */
final class FieldCompareRule implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  string  $otherPath  the other field in the request data, e.g. "attributes.lease_from"
     * @param  string  $direction  "min" (not before / not less) or "max" (not after / not more)
     * @param  string  $kind  "date" or "number"
     */
    public function __construct(
        public readonly string $otherPath,
        public readonly string $otherLabel,
        public readonly string $direction,
        public readonly string $kind,
    ) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $other = data_get($this->data, $this->otherPath);

        if ($value === null || $value === '' || $other === null || $other === '' || is_array($value) || is_array($other)) {
            return;
        }

        if ($this->kind === 'date') {
            if (! self::isDate($value) || ! self::isDate($other)) {
                return;
            }

            $cmp = strcmp((string) $value, (string) $other);
        } else {
            if (! is_numeric($value) || ! is_numeric($other)) {
                return;
            }

            $cmp = (float) $value <=> (float) $other;
        }

        if ($this->direction === 'min' && $cmp < 0) {
            $fail(__($this->kind === 'date' ? 'forms.validation.not_before_field' : 'forms.validation.not_less_than_field', ['field' => $this->otherLabel]));
        }

        if ($this->direction === 'max' && $cmp > 0) {
            $fail(__($this->kind === 'date' ? 'forms.validation.not_after_field' : 'forms.validation.not_more_than_field', ['field' => $this->otherLabel]));
        }
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }
}
