<?php

namespace App\Enums;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    /** Higher means more serious; used for sorting. */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 5,
            self::High => 4,
            self::Medium => 3,
            self::Low => 2,
            self::Info => 1,
        };
    }

    /** Points taken off the exposure score for one open finding. */
    public function penalty(): float
    {
        return match ($this) {
            self::Critical => 25,
            self::High => 10,
            self::Medium => 4,
            self::Low => 1,
            self::Info => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Critical => __('Critique'),
            self::High => __('Élevée'),
            self::Medium => __('Moyenne'),
            self::Low => __('Faible'),
            self::Info => __('Info'),
        };
    }

    public function raise(): self
    {
        return match ($this) {
            self::Info => self::Low,
            self::Low => self::Medium,
            self::Medium => self::High,
            default => self::Critical,
        };
    }

    public function lower(): self
    {
        return match ($this) {
            self::Critical => self::High,
            self::High => self::Medium,
            self::Medium => self::Low,
            default => self::Info,
        };
    }

    /** @return list<self> */
    public static function ordered(): array
    {
        return [self::Critical, self::High, self::Medium, self::Low, self::Info];
    }
}
