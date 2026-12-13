<?php

namespace App\Support\Security;

use Illuminate\Database\Eloquent\Builder;

/**
 * M26.01 Trait a model adopts to encrypt the fields that the one list
 * (SensitiveFields, config hisabdali.security.sensitive_fields) names for
 * its table. Nothing else in the model changes:
 *
 *     class Party extends Model
 *     {
 *         use EncryptsSensitive;      // parties.mobile → mobile_enc, mobile_hash, mobile_last4
 *     }
 *
 *     $party->mobile = '০১৭১১-০০০০০১';         // stored encrypted, hashed, last 4 kept
 *     $party->mobile;                           // "+8801711000001" (decrypted on read)
 *     Party::whereSensitive('mobile', '01711000001')->first();   // lookup through mobile_hash
 *     $party->maskedSensitive('mobile');        // "•••••••0001"
 *
 * What it does:
 *  - adds the cast EncryptedWithHash for every listed field;
 *  - hides the "_enc" and "_hash" columns, so they never reach JSON, and the
 *    audit log's diff leaves them out (Audit::diff skips hidden fields);
 *  - lets the plain field be filled like any other.
 *
 * Adopting it on an existing table needs a migration (add the columns, copy
 * and encrypt the old values, drop the plain column); see the module README.
 */
trait EncryptsSensitive
{
    public function initializeEncryptsSensitive(): void
    {
        $casts = [];
        $hidden = [];

        foreach (SensitiveFields::for($this->getTable()) as $field => $spec) {
            $casts[$field] = EncryptedWithHash::class.':'.$spec['kind'];
            $hidden[] = $spec['enc_column'];

            if ($spec['hash']) {
                $hidden[] = $spec['hash_column'];
            }
        }

        if ($casts !== []) {
            $this->mergeCasts($casts);
            $this->makeHidden($hidden);
        }
    }

    /** @return list<string> the sensitive fields of this model */
    public function sensitiveFields(): array
    {
        return array_keys(SensitiveFields::for($this->getTable()));
    }

    /** Find by a sensitive field's value through its hash column (FR-M26.01-02). */
    public function scopeWhereSensitive(Builder $query, string $field, ?string $value): Builder
    {
        $spec = SensitiveFields::field($this->getTable(), $field);

        if ($spec === null || ! $spec['hash']) {
            throw new \InvalidArgumentException("{$this->getTable()}.{$field} has no lookup hash.");
        }

        $hash = SensitiveData::lookupHash($spec['kind'], $value);

        return $hash === null
            ? $query->whereNull($spec['hash_column'])
            : $query->where($this->qualifyColumn($spec['hash_column']), $hash);
    }

    /** The field as screens may show it ("•••••••0001"), from the last-4 column when there is one. */
    public function maskedSensitive(string $field): ?string
    {
        $spec = SensitiveFields::field($this->getTable(), $field);

        if ($spec === null) {
            return null;
        }

        if ($spec['last4'] && ($last4 = $this->getAttributes()[$spec['last4_column']] ?? null) !== null) {
            return $spec['kind'] === 'mobile' ? str_repeat('•', 7).$last4 : '••••'.$last4;
        }

        return SensitiveFields::mask($spec['kind'], $this->getAttribute($field));
    }
}
