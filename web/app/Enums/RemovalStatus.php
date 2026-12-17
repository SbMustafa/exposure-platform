<?php

namespace App\Enums;

/** Where a removal request is in its lifecycle. A broker's word is never the end: see confirmed_by_rescan. */
enum RemovalStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Acknowledged = 'acknowledged';
    case NeedsInfo = 'needs_info';
    case Completed = 'completed';
    case Refused = 'refused';
    case NoAnswer = 'no_answer';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Brouillon'),
            self::Sent => __('Envoyée'),
            self::Acknowledged => __('Accusé de réception'),
            self::NeedsInfo => __('Complément demandé'),
            self::Completed => __('Terminée'),
            self::Refused => __('Refusée'),
            self::NoAnswer => __('Sans réponse'),
        };
    }

    /** Still being worked (shows in "pending" counters and gets reminders). */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Completed, self::Refused], true);
    }

    public static function openValues(): array
    {
        return array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }
}
