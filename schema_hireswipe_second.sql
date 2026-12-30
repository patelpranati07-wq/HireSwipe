-- ========================================================
-- HireSwipe Complete Database Schema & Test Data
-- Import this single file in phpMyAdmin. It creates/selects the app database.
-- ========================================================

CREATE DATABASE IF NOT EXISTS hireswipe_second CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hireswipe_second;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS interviews;
DROP TABLE IF EXISTS job_posts;
DROP TABLE IF EXISTS employer_decisions;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS employers;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USERS TABLE
CREATE TABLE users (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(255) NOT NULL UNIQUE,
    password_hash  TEXT NOT NULL,
    role           ENUM('employer', 'employee') NOT NULL,
    is_verified    BOOLEAN NOT NULL DEFAULT TRUE,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. EMPLOYERS TABLE
CREATE TABLE employers (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL,
    company_name     VARCHAR(255) NOT NULL,
    company_logo_url TEXT,
    website          VARCHAR(255) NULL,
    about            TEXT NULL,
    location         VARCHAR(255) NOT NULL,
    industry         VARCHAR(100) NOT NULL,
    position         VARCHAR(150) NULL,
    employment_type  ENUM('full_time', 'part_time', 'contract', 'internship', 'freelance', 'remote') NULL,
    salary_min       DECIMAL(12,2),
    salary_max       DECIMAL(12,2),
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    job_details      JSON NOT NULL,
    is_active        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_employers_user (user_id),
    KEY idx_employers_industry (industry),
    CONSTRAINT fk_employers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. EMPLOYEES TABLE (Job Seekers)
CREATE TABLE employees (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL UNIQUE,
    full_name        VARCHAR(255) NOT NULL,
    picture_url      TEXT,
    date_of_birth    DATE NOT NULL,
    location         VARCHAR(255) NOT NULL,
    qualification    VARCHAR(255) NOT NULL,
    experience_years DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    expected_salary  DECIMAL(12,2),
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    resume_url       TEXT,
    industries       JSON NOT NULL,
    skills           JSON NULL,
    is_actively_looking BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_employees_experience (experience_years),
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. EMPLOYER DECISIONS (Swipe Accept / Reject)
CREATE TABLE employer_decisions (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    employee_id      BIGINT UNSIGNED NOT NULL,
    decision         ENUM('accepted', 'rejected') NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_emp_cand (employer_user_id, employee_id),
    KEY idx_decisions_employee (employee_id),
    CONSTRAINT fk_decisions_user FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_decisions_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. JOB POSTS
CREATE TABLE job_posts (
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
    CONSTRAINT fk_job_posts_user FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. INTERVIEWS
CREATE TABLE interviews (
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
    CONSTRAINT fk_interviews_user FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_interviews_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_interviews_job FOREIGN KEY (job_post_id) REFERENCES job_posts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Clean installation: no demo users, candidates, jobs, decisions, or interviews are inserted.

-- 7. PASSWORD RESET TOKENS (single-use, expire after 30 minutes)
CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_password_resets_user (user_id),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
