-- NULL means "use the global qris_ttl_seconds" from config/app.php.
ALTER TABLE tenants ADD COLUMN qris_ttl_seconds INTEGER;
