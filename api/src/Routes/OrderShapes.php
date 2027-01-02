<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use TraceXact\Services\Address;
use TraceXact\Services\Order;
use TraceXact\Services\TimelineStep;

/**
 * This class writes the parts that a customer's order and the staff's order share.
 */
final class OrderShapes
{
    public static function moment(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }

    /**
     * @return list<array{name: string, text: string, quantity: int, price_cents: int}>
     */
    public static function lines(Order $order): array
    {
        return array_map(static fn(array $line): array => [
            'name' => $line['name'],
            'text' => $line['text'],
            'quantity' => $line['quantity'],
            'price_cents' => $line['price_cents'],
        ], $order->lines);
    }

    /**
     * @return array<string, string>
     */
    public static function address(Address $address): array
    {
        return [
            'name' => $address->name,
            'street' => $address->street,
            'postal_code' => $address->postalCode,
            'city' => $address->city,
            'country' => $address->country,
            'phone' => $address->phone,
        ];
    }

    /**
     * This method writes a timeline without names. A customer never learns who made a step.
     *
     * @param list<array{step: TimelineStep, at: DateTimeImmutable, by: ?string}> $steps
     * @return list<array{step: string, at: string}>
     */
    public static function steps(array $steps): array
    {
        return array_map(static fn(array $step): array => [
            'step' => $step['step']->value,
            'at' => self::moment($step['at']),
        ], $steps);
    }

    /**
     * This method writes a timeline for the staff. A payment, an order's end and a deleted
     * person have no name.
     *
     * @param list<array{step: TimelineStep, at: DateTimeImmutable, by: ?string}> $steps
     * @return list<array{step: string, at: string, by: ?string}>
     */
    public static function stepsWithNames(array $steps): array
    {
        return array_map(static fn(array $step): array => [
            'step' => $step['step']->value,
            'at' => self::moment($step['at']),
            'by' => $step['by'],
        ], $steps);
    }
}
