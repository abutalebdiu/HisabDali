<?php

namespace App\Support\Security;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * M26.01 Eloquent cast for one sensitive field (SRS R1 Part 2b M26.01 §10):
 * the model reads and writes "mobile" as plain text, the table stores
 * mobile_enc (encrypted), mobile_hash (HMAC for lookups) and mobile_last4.
 *
 *     protected function casts(): array
 *     {
 *         return ['mobile' => EncryptedWithHash::class.':mobile'];
 *     }
 *
 * The parameter is the kind (mobile, nid, bank_account, secret, text). Which
 * of the hash and last-4 columns exist comes from the table's entry in
 * SensitiveFields (config); without an entry, only "<field>_enc" is written.
 * Models usually get this cast through the EncryptsSensitive trait.
 * Empty value: all columns NULL (SRS edge case "Empty data").
 */
class EncryptedWithHash implements CastsAttributes
{
    public function __construct(private readonly string $kind = 'text')
    {
    }

    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        $cipher = $attributes[$this->spec($model, $key)['enc_column']] ?? null;

        return $cipher === null || $cipher === '' ? null : SensitiveData::decrypt((string) $cipher);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string|null> the stored columns
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $spec = $this->spec($model, $key);
        $plain = $value === null ? null : trim((string) $value);

        if ($plain !== null && $this->kind === 'mobile') {
            $plain = SensitiveFields::normalize('mobile', $plain);
        }

        $empty = $plain === null || $plain === '';

        $columns = [$spec['enc_column'] => $empty ? null : SensitiveData::encrypt($plain)];

        if ($spec['hash']) {
            $columns[$spec['hash_column']] = $empty ? null : SensitiveData::lookupHash($this->kind, $plain);
        }

        if ($spec['last4']) {
            $columns[$spec['last4_column']] = $empty ? null : SensitiveFields::last4($this->kind, $plain);
        }

        return $columns;
    }

    /** @return array<string, mixed> */
    private function spec(Model $model, string $key): array
    {
        return SensitiveFields::field($model->getTable(), $key) ?? [
            'kind' => $this->kind,
            'hash' => false,
            'last4' => false,
            'export' => 'mask',
            'enc_column' => "{$key}_enc",
            'hash_column' => "{$key}_hash",
            'last4_column' => "{$key}_last4",
        ];
    }
}
