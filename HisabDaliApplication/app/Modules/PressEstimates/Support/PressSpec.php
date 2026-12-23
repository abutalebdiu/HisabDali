<?php

namespace App\Modules\PressEstimates\Support;

use App\Modules\PressRates\Support\PressWords;
use App\Support\Display;

/** M46 What is printed, in words for lists, quotations and job cards: size, paper, colours, work after the printing. Never a rate or a cost. Added by hand (batch 28). */
final class PressSpec
{
    /** @param array<string, mixed> $data @param array<string, mixed> $rates as PressEstimate keeps them */
    public function __construct(private readonly string $kind, private readonly array $data, private readonly array $rates) {}

    /** "৫.৫ × ৮.৫ ইঞ্চি, ৯৬ পৃষ্ঠা" */
    public function size(): string
    {
        $size = PressWords::sheet($this->data['width'] ?? null, $this->data['height'] ?? null, (string) ($this->data['unit'] ?? 'in'));

        return $size.match ($this->kind) {
            'book' => ', '.__('press_estimates.spec.pages', ['n' => Display::number($this->data['pages'] ?? 0)]),
            'memo' => ', '.__('press_estimates.spec.leaves', ['n' => Display::number($this->data['leaves'] ?? 0), 'c' => Display::number($this->data['copies'] ?? 1)]),
            default => '',
        };
    }

    /** "অফসেট ৮০ জিএসএম", with a cover both. */
    public function paper(): string
    {
        return $this->each(fn (array $part) => ($part['own_paper'] ?? false) ? $this->paperName($part).' '.__('press_estimates.spec.own_paper') : $this->paperName($part));
    }

    /** "৪+০" */
    public function colours(): string
    {
        return $this->each(fn (array $part) => PressWords::colours((int) $part['front'], (int) $part['back']));
    }

    public function finishing(): string
    {
        return implode(', ', array_filter(array_map(fn (array $f) => (string) ($this->rates['finishes'][$f['id']]['name'] ?? ''), (array) ($this->data['finishes'] ?? []))));
    }

    /** One line without the name and the quantity. */
    public function line(): string
    {
        return implode(', ', array_filter([$this->size(), $this->paper(), __('press_estimates.spec.colours', ['c' => $this->colours()]), $this->finishing()]));
    }

    private function paperName(array $part): string
    {
        return (string) ($this->rates['papers'][$part['paper_id'] ?? '']['short'] ?? '');
    }

    /** @param callable(array<string, mixed>): string $say */
    private function each(callable $say): string
    {
        $parts = (array) ($this->data['parts'] ?? []);

        return isset($parts['cover'])
            ? __('press_estimates.parts.main').' '.$say($parts['main']).', '.__('press_estimates.parts.cover').' '.$say($parts['cover'])
            : (isset($parts['main']) ? $say($parts['main']) : '');
    }
}
