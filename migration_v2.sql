-- Hireswipe migration v2: candidate discovery (accept / reject)
-- Run this ONCE on your EXISTING database (the one named in db.php).
-- Fresh installs do not need it: schema_mysql.sql already includes these changes.

-- 1. Skills for candidates (shown on candidate cards)
ALTER TABLE employees ADD COLUMN skills JSON NULL AFTER industries;

-- 2. Stores each employer's accept / reject decision per candidate
CREATE TABLE IF NOT EXISTS employer_decisions (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    employee_id      BIGINT UNSIGNED NOT NULL,
    decision         ENUM('accepted', 'rejected') NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employer_candidate (employer_user_id, employee_id),
    KEY idx_decisions_employee (employee_id),
    CONSTRAINT fk_decisions_user     FOREIGN KEY (employer_user_id) REFERENCES users(id)     ON DELETE CASCADE,
    CONSTRAINT fk_decisions_employee FOREIGN KEY (employee_id)      REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Speeds up the experience filter
CREATE INDEX idx_employees_experience ON employees(experience_years);
