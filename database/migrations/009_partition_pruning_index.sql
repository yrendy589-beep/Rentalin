-- ============================================================================
-- Migration 009: Partition Pruning Optimization & Performance Index
-- Features: 73 (EXPLAIN & Index Optimization), 114 (Partition Pruning)
-- ============================================================================

ALTER TABLE `telemetry_logs`
    ADD INDEX IF NOT EXISTS `idx_tel_item_dur` (`item_id`, `duration_ms`);

ALTER TABLE `telemetry_logs`
    PARTITION BY RANGE COLUMNS (`created_at`) (
        PARTITION p202606 VALUES LESS THAN ('2026-07-01 00:00:00'),
        PARTITION p202612 VALUES LESS THAN ('2027-01-01 00:00:00'),
        PARTITION p202706 VALUES LESS THAN ('2027-07-01 00:00:00'),
        PARTITION pmax VALUES LESS THAN (MAXVALUE)
    );
