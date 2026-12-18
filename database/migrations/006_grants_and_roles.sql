-- ============================================================================
-- Migration 006: Least-Privilege Database Accounts (Features 19, 58, 111)
-- ============================================================================

-- 1. Operational Application Account (Append-Only on Audit/Log Tables)
CREATE USER IF NOT EXISTS 'rentall_app'@'127.0.0.1' IDENTIFIED BY 'RentallApp#2026!';
CREATE USER IF NOT EXISTS 'rentall_app'@'localhost' IDENTIFIED BY 'RentallApp#2026!';

-- 2. Read-Only Reporting / AI Safe Account (Only Views)
CREATE USER IF NOT EXISTS 'rentall_readonly'@'127.0.0.1' IDENTIFIED BY 'RentallRead#2026!';
CREATE USER IF NOT EXISTS 'rentall_readonly'@'localhost' IDENTIFIED BY 'RentallRead#2026!';

-- Grant Execute on Stored Procedures & Functions + Select on Views
GRANT EXECUTE ON rentall_db.* TO 'rentall_app'@'127.0.0.1';
GRANT EXECUTE ON rentall_db.* TO 'rentall_app'@'localhost';

-- Append-only (SELECT, INSERT only - NO UPDATE/DELETE) on Audit, Activity & Error Logs
GRANT SELECT, INSERT ON rentall_db.audit_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT ON rentall_db.activity_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT ON rentall_db.error_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT ON rentall_db.audit_logs_archive TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';

-- Operational Tables for rentall_app
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.users TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.organizations TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.login_history TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.password_reset_tokens TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.magic_login_tokens TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.email_verification_tokens TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.two_factor_codes TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.user_sessions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.user_external_identities TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.account_status_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.roles TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.permissions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.role_permissions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.user_roles TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.role_change_requests TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.access_reviews TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.privacy_consents TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.privacy_deletion_requests TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.categories TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.locations TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.brands TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.rental_items TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.item_specifications TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.promos TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.bookings TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_items TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.payments TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.rental_returns TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.reviews TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.app_settings TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ref_statuses TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ref_currencies TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.currency_rates TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.master_versions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.merged_records_archive TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.document_sequences TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.inventory_mutations TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_status_history TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.approval_rules TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_approvals TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.idempotency_keys TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_attachments TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.file_versions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.accounting_periods TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.webhook_events TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_refund_items TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.recurring_bookings TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.stock_holds TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.booking_comments TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.security_alerts TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.daily_revenue_summary TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.saved_report_filters TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.scheduled_reports TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.slow_query_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.query_cache_store TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.telemetry_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_call_logs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_document_summaries TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_user_quotas TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_action_approvals TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_eval_cases TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ai_eval_runs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.item_embeddings TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.api_keys TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.api_rate_limits TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.webhook_subscriptions TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.webhook_deliveries TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.email_outbox TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.external_api_cache TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.background_jobs TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.notifications TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.notification_preferences TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rentall_db.ui_translations TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost';

-- Grant SELECT on Views to both rentall_app and rentall_readonly
GRANT SELECT ON rentall_db.v_public_catalog TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';
GRANT SELECT ON rentall_db.v_customer_safe_users TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';
GRANT SELECT ON rentall_db.v_dashboard_kpi TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';
GRANT SELECT ON rentall_db.v_category_revenue TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';
GRANT SELECT ON rentall_db.v_branch_performance TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';
GRANT SELECT ON rentall_db.v_customer_bookings TO 'rentall_app'@'127.0.0.1', 'rentall_app'@'localhost', 'rentall_readonly'@'127.0.0.1', 'rentall_readonly'@'localhost';

FLUSH PRIVILEGES;
