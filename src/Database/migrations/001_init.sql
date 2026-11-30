CREATE TABLE IF NOT EXISTS schema_migrations (
    version TEXT PRIMARY KEY,
    applied_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS tenants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    phone_number TEXT NOT NULL UNIQUE,
    api_key_hash TEXT NOT NULL UNIQUE,
    api_key_prefix TEXT NOT NULL,
    qris_static TEXT NOT NULL,
    merchant_id TEXT NOT NULL DEFAULT '',
    outlet_name TEXT NOT NULL DEFAULT '',
    webhook_url TEXT,
    webhook_secret TEXT,
    webhook_enabled INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active',
    is_admin INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS gopay_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL UNIQUE REFERENCES tenants(id) ON DELETE CASCADE,
    phone_number TEXT NOT NULL,
    merchant_id TEXT,
    outlet_name TEXT,
    access_token TEXT NOT NULL,
    refresh_token TEXT NOT NULL,
    cookie TEXT NOT NULL DEFAULT '',
    expires_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS otp_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    otp_token TEXT NOT NULL,
    phone_number TEXT NOT NULL,
    otp_length INTEGER NOT NULL DEFAULT 4,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    qris_id TEXT NOT NULL UNIQUE,
    trx_id TEXT NOT NULL UNIQUE,
    amount INTEGER NOT NULL,
    qris_code TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'PENDING',
    transaction_json TEXT,
    created_at TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    paid_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_payments_tenant_status ON payments(tenant_id, status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_payments_expires ON payments(status, expires_at);

CREATE TABLE IF NOT EXISTS payment_claims (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    gopay_tx_id TEXT NOT NULL,
    scope_id TEXT NOT NULL,
    payment_id INTEGER,
    transaction_json TEXT,
    created_at TEXT NOT NULL,
    UNIQUE (tenant_id, gopay_tx_id)
);

CREATE TABLE IF NOT EXISTS webhook_deliveries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    event TEXT NOT NULL,
    payload TEXT NOT NULL,
    url TEXT NOT NULL,
    webhook_secret TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'PENDING',
    attempts INTEGER NOT NULL DEFAULT 0,
    next_attempt_at TEXT NOT NULL,
    last_error TEXT,
    response_code INTEGER,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_webhooks_due ON webhook_deliveries(status, next_attempt_at);

CREATE TABLE IF NOT EXISTS activity_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER,
    level TEXT NOT NULL,
    message TEXT NOT NULL,
    context TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_logs_tenant ON activity_logs(tenant_id, id DESC);
