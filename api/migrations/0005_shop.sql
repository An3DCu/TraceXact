-- These tables hold the customers' carts, orders and payments.
-- Every text column counts characters.

-- This table holds one cart per account. last_move is the key of the last guest cart that moved in.
CREATE TABLE carts (
    id         BINARY(16)  NOT NULL,
    user_id    BINARY(16)  NOT NULL,
    last_move  BINARY(16)  NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY carts_user (user_id),
    CONSTRAINT carts_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds a cart's lines. It stores no price.
-- The text compares exactly. "Happy" and "HAPPY" are two engravings.
CREATE TABLE cart_lines (
    id         BINARY(16)       NOT NULL,
    cart_id    BINARY(16)       NOT NULL,
    item_id    BINARY(16)       NOT NULL,
    text       VARCHAR(30)      CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    quantity   TINYINT UNSIGNED NOT NULL,
    created_at DATETIME(3)      NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY cart_lines_line (cart_id, item_id, text),
    CONSTRAINT cart_lines_cart FOREIGN KEY (cart_id) REFERENCES carts (id) ON DELETE CASCADE,
    CONSTRAINT cart_lines_item FOREIGN KEY (item_id) REFERENCES catalog_items (id),
    CONSTRAINT cart_lines_text CHECK (CHAR_LENGTH(text) >= 1),
    CONSTRAINT cart_lines_quantity CHECK (quantity BETWEEN 1 AND 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds an order with its address and its amounts.
CREATE TABLE orders (
    id             BINARY(16)                                    NOT NULL,
    user_id        BINARY(16)                                    NOT NULL,
    status         ENUM('pending', 'paid', 'failed', 'expired')  NOT NULL DEFAULT 'pending',
    provider       ENUM('mock', 'stripe')                        NOT NULL,
    session_id     VARCHAR(255)                                  CHARACTER SET ascii COLLATE ascii_bin NULL,
    delivery_cents INT UNSIGNED                                  NOT NULL,
    total_cents    INT UNSIGNED                                  NOT NULL,
    name           VARCHAR(80)                                   NOT NULL,
    street         VARCHAR(100)                                  NOT NULL,
    postal_code    VARCHAR(12)                                   NOT NULL,
    city           VARCHAR(60)                                   NOT NULL,
    country        VARCHAR(60)                                   NOT NULL,
    phone          VARCHAR(20)                                   NOT NULL,
    created_at     DATETIME(3)                                   NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    expires_at     DATETIME(3)                                   NOT NULL,
    paid_at        DATETIME(3)                                   NULL,
    PRIMARY KEY (id),
    UNIQUE KEY orders_session (provider, session_id),
    KEY orders_user (user_id, created_at),
    CONSTRAINT orders_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT orders_total CHECK (total_cents > delivery_cents)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds an order's own copy of each line. A later price change never touches it.
CREATE TABLE order_lines (
    id          BINARY(16)       NOT NULL,
    order_id    BINARY(16)       NOT NULL,
    item_id     BINARY(16)       NOT NULL,
    item_name   VARCHAR(40)      NOT NULL,
    text        VARCHAR(30)      CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    quantity    TINYINT UNSIGNED NOT NULL,
    price_cents INT UNSIGNED     NOT NULL,
    PRIMARY KEY (id),
    KEY order_lines_order (order_id),
    CONSTRAINT order_lines_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT order_lines_item FOREIGN KEY (item_id) REFERENCES catalog_items (id),
    CONSTRAINT order_lines_text CHECK (CHAR_LENGTH(text) >= 1),
    CONSTRAINT order_lines_quantity CHECK (quantity BETWEEN 1 AND 10),
    CONSTRAINT order_lines_price CHECK (price_cents BETWEEN 1 AND 100000)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds the mock provider's payment sessions. An order has one at most.
CREATE TABLE mock_sessions (
    id         BINARY(16)  NOT NULL,
    order_id   BINARY(16)  NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    expires_at DATETIME(3) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY mock_sessions_order (order_id),
    CONSTRAINT mock_sessions_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- This table holds the payment events already handled. A repeat finds its row here.
CREATE TABLE handled_events (
    provider   ENUM('mock', 'stripe') NOT NULL,
    event_id   VARCHAR(255)           CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    handled_at DATETIME(3)            NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (provider, event_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;
