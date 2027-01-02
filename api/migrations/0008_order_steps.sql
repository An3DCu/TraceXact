-- A paid order moves through three steps. Its status stays paid. An expired order says why it ended.
-- An order that ended before this migration has no reason.
ALTER TABLE orders
    ADD COLUMN step     ENUM('making', 'sent', 'delivered')     NULL AFTER status,
    ADD COLUMN ended_by ENUM('time', 'newer_order', 'no_page')  NULL AFTER step,
    ADD CONSTRAINT orders_step CHECK (step IS NULL OR status = 'paid'),
    ADD CONSTRAINT orders_ended_by CHECK (ended_by IS NULL OR status = 'expired'),
    ADD KEY orders_to_do (status, step, paid_at),
    ADD KEY orders_newest (created_at, id);

-- This table holds an order's timeline. A payment and an order's end have no person. A deleted person
-- leaves the field empty too. Two steps can share one millisecond. The id keeps them in order.
CREATE TABLE order_steps (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id    BINARY(16)      NOT NULL,
    step        ENUM('ordered', 'paid', 'declined', 'timed_out', 'replaced', 'no_page',
                     'making', 'sent', 'delivered') NOT NULL,
    person_id   BINARY(16)      NULL,
    happened_at DATETIME(3)     NOT NULL,
    PRIMARY KEY (id),
    KEY order_steps_order (order_id, id),
    CONSTRAINT order_steps_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT order_steps_person_fk FOREIGN KEY (person_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- An older order shows its start and its payment. The orders table has no time for a decline or
-- an end.
INSERT INTO order_steps (order_id, step, person_id, happened_at)
SELECT id, 'ordered', user_id, created_at FROM orders ORDER BY created_at, id;

INSERT INTO order_steps (order_id, step, person_id, happened_at)
SELECT id, 'paid', NULL, paid_at FROM orders WHERE paid_at IS NOT NULL ORDER BY paid_at, id;
