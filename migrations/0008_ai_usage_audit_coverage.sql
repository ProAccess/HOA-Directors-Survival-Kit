CREATE TABLE ai_usage_audit_coverage (
    coverage_started_at DATETIME(6) NOT NULL
) ENGINE=InnoDB AS SELECT UTC_TIMESTAMP(6) AS coverage_started_at;
