-- =====================================================================
--  Student Attendance Tracking System  -  DATABASE SCHEMA
--  Works on MySQL 5.7+ / 8.x and MariaDB 10.3+ (XAMPP).
--  Import this file first, then import seed.sql (optional demo data).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS student_attendance
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_attendance;

-- Drop in child-to-parent order so the file can be re-imported safely.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS attendance_sessions;
DROP TABLE IF EXISTS teaching_assignments;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS subjects;
DROP TABLE IF EXISTS classes;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. users : every person who can log in (admin, teacher or student)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,                 -- bcrypt hash, never plain text
  role          ENUM('admin','teacher','student') NOT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,       -- 0 = login disabled
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. classes : e.g. "MCA Sem 1" for academic year "2026-2027"
-- ---------------------------------------------------------------------
CREATE TABLE classes (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(80)  NOT NULL,
  academic_year VARCHAR(9)   NOT NULL,                 -- format YYYY-YYYY
  PRIMARY KEY (id),
  UNIQUE KEY uq_class_year (name, academic_year)       -- no duplicate class in same year
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. subjects
-- ---------------------------------------------------------------------
CREATE TABLE subjects (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code  VARCHAR(20)  NOT NULL,
  name  VARCHAR(100) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subject_code (code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. students : extra details for users whose role = 'student'
-- ---------------------------------------------------------------------
CREATE TABLE students (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  class_id      INT UNSIGNED NOT NULL,
  roll_no       SMALLINT UNSIGNED NOT NULL,
  enrollment_no VARCHAR(30)  NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_user (user_id),                -- one student row per user
  UNIQUE KEY uq_student_enrollment (enrollment_no),
  UNIQUE KEY uq_student_roll (class_id, roll_no),      -- roll number unique inside a class
  CONSTRAINT fk_students_user  FOREIGN KEY (user_id)  REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT,
  CONSTRAINT chk_roll_positive CHECK (roll_no > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. teaching_assignments : which teacher teaches which subject to which class
-- ---------------------------------------------------------------------
CREATE TABLE teaching_assignments (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,                    -- users.id (role = teacher)
  class_id   INT UNSIGNED NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assignment (class_id, subject_id),     -- one teacher per class+subject
  CONSTRAINT fk_ta_teacher FOREIGN KEY (teacher_id) REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_ta_class   FOREIGN KEY (class_id)   REFERENCES classes(id)  ON DELETE CASCADE,
  CONSTRAINT fk_ta_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. attendance_sessions : one lecture = class + subject + date
-- ---------------------------------------------------------------------
CREATE TABLE attendance_sessions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  class_id        INT UNSIGNED NOT NULL,
  subject_id      INT UNSIGNED NOT NULL,
  attendance_date DATE         NOT NULL,
  marked_by       INT UNSIGNED NOT NULL,               -- user who saved it
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_session (class_id, subject_id, attendance_date), -- no double marking
  KEY idx_session_date (attendance_date),
  CONSTRAINT fk_sess_class   FOREIGN KEY (class_id)   REFERENCES classes(id)  ON DELETE CASCADE,
  CONSTRAINT fk_sess_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_sess_marker  FOREIGN KEY (marked_by)  REFERENCES users(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. attendance : one row per student per session
--    'late' is counted as attended; 'absent' is not.
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status     ENUM('present','absent','late') NOT NULL,
  remark     VARCHAR(150) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_att (session_id, student_id),          -- a student appears once per session
  KEY idx_att_student (student_id),
  CONSTRAINT fk_att_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_student FOREIGN KEY (student_id) REFERENCES students(id)            ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. settings : key/value configuration (minimum attendance %)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  setting_key   VARCHAR(50)  NOT NULL,
  setting_value VARCHAR(100) NOT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES ('min_attendance_percent', '75');
