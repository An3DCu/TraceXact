-- An access token from this moment or earlier doesn't hold any more.
ALTER TABLE users ADD COLUMN password_changed_at DATETIME(3) NULL AFTER password_hash;

-- This table holds each account's newest reset link. Only the SHA-256 hash of its token is stored. A
-- used link leaves the table.
CREATE TABLE password_resets (
    user_id    BINARY(16)  NOT NULL,
    token_hash BINARY(32)  NOT NULL,
    expires_at DATETIME(3) NOT NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY password_resets_hash (token_hash),
    CONSTRAINT password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;
