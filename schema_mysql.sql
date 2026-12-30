-- Hireswipe database schema (MySQL)
-- Tables: users (login), employers, employees (job seekers)

CREATE TABLE users (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(255) NOT NULL UNIQUE,
    password_hash  TEXT NOT NULL,
    role           ENUM('employer', 'employee') NOT NULL,
    is_verified    BOOLEAN NOT NULL DEFAULT FALSE,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. EMPLOYER (company + job details)
CREATE TABLE employers (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL,
    company_name     VARCHAR(255) NOT NULL,
    company_logo_url TEXT,
    location         VARCHAR(255) NOT NULL,
    industry         VARCHAR(100) NOT NULL,
    position         VARCHAR(150) NOT NULL,
    employment_type  ENUM('full_time', 'part_time', 'contract', 'internship', 'freelance', 'remote') NOT NULL,
    salary_min       DECIMAL(12,2),
    salary_max       DECIMAL(12,2),
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    job_details      JSON NOT NULL,
    is_active        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_employers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_salary_range CHECK (salary_max IS NULL OR salary_min IS NULL OR salary_max >= salary_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. EMPLOYEE (job seeker)
CREATE TABLE employees (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL UNIQUE,
    full_name        VARCHAR(150) NOT NULL,
    date_of_birth    DATE NOT NULL,
    location         VARCHAR(255) NOT NULL,
    nationality      VARCHAR(100),
    qualification    VARCHAR(150),
    experience_years DECIMAL(4,1) NOT NULL DEFAULT 0,
    expected_salary  DECIMAL(12,2),
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    employment_type  ENUM('full_time', 'part_time', 'contract', 'internship', 'freelance', 'remote'),
    industries       JSON NOT NULL,
    skills           JSON NULL,                      -- e.g. ["PHP","MySQL"]
    picture_url      TEXT,
    cv_url           TEXT,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. EMPLOYER DECISIONS (accept / reject on candidate cards)
CREATE TABLE employer_decisions (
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

-- INDEXES
CREATE INDEX idx_employers_user     ON employers(user_id);
CREATE INDEX idx_employers_industry ON employers(industry);
CREATE INDEX idx_employees_experience ON employees(experience_years);

-- Example: get age from date of birth
-- SELECT full_name, TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) AS age FROM employees;

-- Example job_details JSON:
-- {
--   "description": "Build REST APIs for our hiring platform",
--   "required_skills": ["Node.js", "MySQL"],
--   "min_experience_years": 2,
--   "qualification": "B.Tech",
--   "benefits": ["Health insurance", "Remote Fridays"]
-- }

-- Example industries JSON (employees.industries):
-- ["Software", "Fintech"]
