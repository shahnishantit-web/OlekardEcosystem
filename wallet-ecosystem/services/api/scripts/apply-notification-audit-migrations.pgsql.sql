-- OleKard production SQL equivalent of:
--   2026_12_02_100000_add_safe_identity_delivery_audit
--   2026_12_02_100100_seed_identity_security_templates
--
-- Run in pgAdmin Query Tool against the OleKard application database.
-- This script is transactional and safe to re-run.

BEGIN;

DO $preflight$
BEGIN
    IF to_regclass('notification.notifications') IS NULL THEN
        RAISE EXCEPTION 'Required table notification.notifications does not exist. Apply the earlier notification migrations first.';
    END IF;
    IF to_regclass('notification.notification_templates') IS NULL THEN
        RAISE EXCEPTION 'Required table notification.notification_templates does not exist. Apply the earlier notification migrations first.';
    END IF;
    IF to_regclass('platform.migrations') IS NULL THEN
        RAISE EXCEPTION 'Required Laravel migration table platform.migrations does not exist. Check the selected database.';
    END IF;
END
$preflight$;

-- Migration 2026_12_02_100000_add_safe_identity_delivery_audit
ALTER TABLE notification.notifications
    ALTER COLUMN recipient_id DROP NOT NULL,
    ADD COLUMN IF NOT EXISTS recipient_label varchar(255),
    ADD COLUMN IF NOT EXISTS audit_only boolean NOT NULL DEFAULT false;

-- Migration 2026_12_02_100100_seed_identity_security_templates
-- Stable UUIDs make repeated execution safe without requiring an extension.
INSERT INTO notification.notification_templates
    (id, key, category, subject_template, body_template,
     supported_channels, variables, active, created_at, updated_at)
VALUES
    (
        'c23609fa-47d3-4c85-9365-194107400001',
        'security.pin_created',
        'security',
        'PIN set up',
        'A new PIN was set for your OleKard account on {{occurred_at}}. If this was not you, contact support.',
        '["in_app","push","sms","email"]'::json,
        '{"occurred_at":"PIN lifecycle event timestamp"}'::json,
        true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
    ),
    (
        'c23609fa-47d3-4c85-9365-194107400002',
        'security.pin_reset',
        'security',
        'PIN reset',
        'Your OleKard account PIN was reset on {{occurred_at}}. If this was not you, contact support.',
        '["in_app","push","sms","email"]'::json,
        '{"occurred_at":"PIN lifecycle event timestamp"}'::json,
        true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
    )
ON CONFLICT (key) DO NOTHING;

-- Record the two migrations in the default Laravel migration repository.
-- The configured default connection is the platform schema in this deployment.
DO $migration_history$
DECLARE
    next_batch integer;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('olekard:notification-audit-migrations'));
    SELECT COALESCE(MAX(batch), 0) + 1 INTO next_batch
      FROM platform.migrations;

    IF NOT EXISTS (
        SELECT 1 FROM platform.migrations
         WHERE migration = '2026_12_02_100000_add_safe_identity_delivery_audit'
    ) THEN
        INSERT INTO platform.migrations (migration, batch)
        VALUES ('2026_12_02_100000_add_safe_identity_delivery_audit', next_batch);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM platform.migrations
         WHERE migration = '2026_12_02_100100_seed_identity_security_templates'
    ) THEN
        INSERT INTO platform.migrations (migration, batch)
        VALUES ('2026_12_02_100100_seed_identity_security_templates', next_batch);
    END IF;
END
$migration_history$;

COMMIT;

-- Verify the resulting columns, seeded templates, and migration records.
SELECT column_name, is_nullable, data_type
  FROM information_schema.columns
 WHERE table_schema = 'notification'
   AND table_name = 'notifications'
   AND column_name IN ('recipient_id', 'recipient_label', 'audit_only')
 ORDER BY column_name;

SELECT key, category, active, supported_channels
  FROM notification.notification_templates
 WHERE key IN ('security.pin_created', 'security.pin_reset')
 ORDER BY key;

SELECT migration, batch
  FROM platform.migrations
 WHERE migration IN (
     '2026_12_02_100000_add_safe_identity_delivery_audit',
     '2026_12_02_100100_seed_identity_security_templates'
 )
 ORDER BY migration;
