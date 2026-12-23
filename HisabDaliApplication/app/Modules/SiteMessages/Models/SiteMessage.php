<?php

namespace App\Modules\SiteMessages\Models;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Support\Audit\Mask;
use App\Support\BanglaInput;
use App\Support\Casts\JsonObject;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One message or service request from the website. Written only by App\Modules\SiteMessages\Support\SiteMessages. Added by hand (batch 20). */
class SiteMessage extends Model
{
    use HasUuids;

    public const CONTACT = 'contact';

    public const SERVICE = 'service';

    public const KINDS = [self::CONTACT, self::SERVICE];

    public const NEW = 'new';

    public const WORKING = 'working';

    public const DONE = 'done';

    public const SPAM = 'spam';

    public const OPEN = [self::NEW, self::WORKING];

    public const CLOSED = [self::DONE, self::SPAM];

    protected $table = 'site_messages';

    protected $guarded = ['*'];

    protected $hidden = ['mobile'];

    protected $attributes = ['state' => self::NEW, 'details' => '{}'];

    protected function casts(): array
    {
        return ['details' => JsonObject::class, 'due_by' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(SiteMessageNote::class)->orderBy('created_at')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->due_by->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('state', self::OPEN);
    }

    /** By number, name, subject, or the whole mobile number. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) BanglaInput::digits((string) $term));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $mobile = Mobile::normalize($term);

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(subject) like ?', [$like])
            ->when($mobile !== null, fn (Builder $w) => $w->orWhere('mobile', $mobile)));
    }

    public function maskedMobile(): string
    {
        return Display::digits(Mask::mobile($this->mobile));
    }

    public function localMobile(): string
    {
        return Display::digits((string) preg_replace('/^\+88/', '', $this->mobile));
    }

    public function stateLabel(): string
    {
        return (string) __('site_messages.states.'.$this->state);
    }

    /** What was asked for with a service, ready to show. @return array<string, string> label => value */
    public function facts(): array
    {
        $d = (array) $this->details;
        $named = fn (mixed $v): ?string => is_array($v) ? (string) ($v[app()->getLocale()] ?? $v['bn'] ?? '') : (is_scalar($v) ? (string) $v : null);
        $district = Locations::district(is_string($d['district'] ?? null) ? $d['district'] : null);
        $out = [
            'service' => $named($d['service'] ?? null),
            'option' => $named($d['option'] ?? null),
            'quantity' => isset($d['quantity']) ? Display::number((int) $d['quantity']) : null,
            'provider' => isset($d['provider']) ? $named($d['provider']).' ('.__('site_messages.sample').')' : null,
            'district' => $district ? SampleCatalog::t($district) : null,
            'area' => $named($d['area'] ?? null),
            'address' => $named($d['address'] ?? null),
            'date' => isset($d['date']) ? Display::digits((string) $d['date']) : null,
            'slot' => isset($d['slot']) ? \App\Modules\ServiceCatalog\Support\Slots::label((string) $d['slot']) : null,
            'payment' => isset($d['payment']) ? (string) __('market.book.payments.'.$d['payment']) : null,
        ];
        $labels = [];

        foreach (array_filter($out, filled(...)) as $key => $value) {
            $labels[(string) __('site_messages.facts.'.$key)] = $value;
        }

        return $labels;
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
