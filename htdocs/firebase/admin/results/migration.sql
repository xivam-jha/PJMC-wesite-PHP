ALTER TABLE results
  ADD COLUMN result_name VARCHAR(255) NULL AFTER student_id,
  ADD COLUMN is_live TINYINT(1) NOT NULL DEFAULT 0 AFTER result_name;

CREATE INDEX idx_results_result_name ON results (result_name);
CREATE INDEX idx_results_live ON results (is_live);
