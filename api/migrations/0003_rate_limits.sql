-- Each row counts the tries in one window of a limit for one address or email.
-- Its key is a keyed hash. No address or email is stored in plain text.
CREATE TABLE rate_limits (
    bucket       BINARY(32)   NOT NULL,
    window_start DATETIME(3)  NOT NULL,
    tries        INT UNSIGNED NOT NULL,
    PRIMARY KEY (bucket),
    KEY rate_limits_window (window_start)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;
