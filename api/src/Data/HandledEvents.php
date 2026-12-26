<?php

declare(strict_types=1);

namespace TraceXact\Data;

/**
 * This class writes the handled_events table.
 */
final readonly class HandledEvents
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * @return bool It says whether the event is new. A repeat changes nothing.
     */
    public function add(string $provider, string $eventId): bool
    {
        $statement = $this->db->pdo()->prepare(
            'INSERT INTO handled_events (provider, event_id) VALUES (?, ?)'
            . ' ON DUPLICATE KEY UPDATE event_id = handled_events.event_id',
        );
        $statement->execute([$provider, $eventId]);

        return $statement->rowCount() === 1;
    }
}
