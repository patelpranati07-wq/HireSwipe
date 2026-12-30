-- Hireswipe migration v3: Job posts, Interviews, Employer profile
-- Run this ONCE on your EXISTING database, AFTER migration_v2.sql.
-- Fresh installs do not need it: schema_mysql.sql already includes these changes.

-- 1. Employer profile fields
ALTER TABLE employers ADD COLUMN website VARCHAR(255) NULL AFTER company_logo_url;
ALTER TABLE employers ADD COLUMN about   TEXT         NULL AFTER website;

-- A job now lives in job_posts, so an employer profile no longer needs a position.
ALTER TABLE employers MODIFY position VARCHAR(150) NULL;
ALTER TABLE employers MODIFY employment_type ENUM('full_time','part_time','contract','internship','freelance','remote') NULL;

-- 2. Job posts (an employer can have many)
CREATE TABLE IF NOT EXISTS job_posts (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    title            VARCHAR(150) NOT NULL,
    location         VARCHAR(255) NOT NULL,
    industry         VARCHAR(100) NOT NULL,
    employment_type  ENUM('full_time','part_time','contract','internship','freelance','remote') NOT NULL,
    salary_min       DECIMAL(12,2) NULL,
    salary_max       DECIMAL(12,2) NULL,
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    description      TEXT NULL,
    skills           JSON NULL,
    status           ENUM('open','closed') NOT NULL DEFAULT 'open',
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_job_posts_employer (employer_user_id, status),
    CONSTRAINT fk_job_posts_user FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_job_salary CHECK (salary_max IS NULL OR salary_min IS NULL OR salary_max >= salary_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Interviews with accepted candidates
CREATE TABLE IF NOT EXISTS interviews (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    employee_id      BIGINT UNSIGNED NOT NULL,
    job_post_id      BIGINT UNSIGNED NULL,
    scheduled_at     DATETIME NOT NULL,
    mode             ENUM('video','phone','in_person') NOT NULL DEFAULT 'video',
    location_or_link VARCHAR(500) NULL,
    notes            TEXT NULL,
    status           ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_interviews_employer (employer_user_id, scheduled_at),
    KEY idx_interviews_employee (employee_id, scheduled_at),
    CONSTRAINT fk_interviews_user     FOREIGN KEY (employer_user_id) REFERENCES users(id)      ON DELETE CASCADE,
    CONSTRAINT fk_interviews_employee FOREIGN KEY (employee_id)      REFERENCES employees(id)  ON DELETE CASCADE,
    CONSTRAINT fk_interviews_job      FOREIGN KEY (job_post_id)      REFERENCES job_posts(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Turn each employer's existing position (from signup) into their first job post
INSERT INTO job_posts
    (employer_user_id, title, location, industry, employment_type, salary_min, salary_max, salary_currency, description, skills, status)
SELECT e.user_id, e.position, e.location, e.industry, e.employment_type, e.salary_min, e.salary_max, e.salary_currency,
       JSON_UNQUOTE(JSON_EXTRACT(e.job_details, '$.description')),
       JSON_EXTRACT(e.job_details, '$.required_skills'),
       IF(e.is_active, 'open', 'closed')
FROM employers e
WHERE e.position IS NOT NULL AND e.position <> '' AND e.employment_type IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM job_posts j WHERE j.employer_user_id = e.user_id);
