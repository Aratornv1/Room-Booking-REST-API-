CREATE TABLE login_throttles (
    key_hash          CHAR(64)    PRIMARY KEY,
    attempts          INTEGER     NOT NULL CHECK (attempts > 0),
    window_started_at TIMESTAMPTZ NOT NULL
);
