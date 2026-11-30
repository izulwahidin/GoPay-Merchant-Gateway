CREATE TABLE IF NOT EXISTS rate_limits (
    bucket TEXT PRIMARY KEY,
    hits INTEGER NOT NULL DEFAULT 0,
    window_start TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
