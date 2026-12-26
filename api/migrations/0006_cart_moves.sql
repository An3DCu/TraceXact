-- This table holds the key of every guest cart that moved into an account's cart. A move sent again
-- finds its row here.
CREATE TABLE cart_moves (
    cart_id    BINARY(16)  NOT NULL,
    move_id    BINARY(16)  NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (cart_id, move_id),
    CONSTRAINT cart_moves_cart FOREIGN KEY (cart_id) REFERENCES carts (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Each cart's last key moves into the table.
INSERT INTO cart_moves (cart_id, move_id) SELECT id, last_move FROM carts WHERE last_move IS NOT NULL;

ALTER TABLE carts DROP COLUMN last_move;
