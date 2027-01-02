<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * Each case is a step a paid order takes on its way to the customer. They come in one order. None can
 * be skipped or taken back.
 */
enum OrderStep: string
{
    case Making = 'making';
    case Sent = 'sent';
    case Delivered = 'delivered';

    /**
     * @param ?self $step Null stands for a paid order that hasn't moved yet.
     * @return ?self Null means the order has arrived.
     */
    public static function after(?self $step): ?self
    {
        return match ($step) {
            null => self::Making,
            self::Making => self::Sent,
            self::Sent => self::Delivered,
            self::Delivered => null,
        };
    }

    /**
     * @return ?self Null means the step is the first one after the payment.
     */
    public function before(): ?self
    {
        return match ($this) {
            self::Making => null,
            self::Sent => self::Making,
            self::Delivered => self::Sent,
        };
    }
}
