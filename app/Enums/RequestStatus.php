<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Returned = 'returned';
    case ForPayment = 'for_payment';
    case Ready = 'ready';
    case Completed = 'completed';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::InReview => 'In review',
            self::Returned => 'Returned',
            self::ForPayment => 'For payment',
            self::Ready => 'Ready for pickup',
            self::Completed => 'Completed',
            self::Declined => 'Declined',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Returned, self::ForPayment => 'a',
            self::Ready, self::Completed => 'g',
            self::Declined => 'r',
            default => '',
        };
    }

    /** @return list<self> */
    public function next(bool $isReport): array
    {
        if ($isReport) {
            return match ($this) {
                self::Submitted => [self::InReview],
                self::InReview => [self::Completed, self::Declined],
                default => [],
            };
        }

        return match ($this) {
            self::Submitted => [self::InReview],
            self::InReview => [self::ForPayment, self::Ready, self::Returned, self::Declined],
            self::Returned => [self::Submitted],
            self::ForPayment => [self::Ready, self::Declined],
            self::Ready => [self::Completed],
            default => [],
        };
    }

    public function needsNote(): bool
    {
        return $this === self::Returned || $this === self::Declined;
    }

    public function isClosed(): bool
    {
        return $this === self::Completed || $this === self::Declined;
    }
}
