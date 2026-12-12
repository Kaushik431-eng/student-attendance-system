# Student Attendance Tracking System

Frontend: HTML, CSS, JavaScript, Bootstrap 5 | Backend: PHP 8 (PDO) | Database: MySQL / MariaDB

Teachers mark daily attendance per class and subject. Students see their own attendance percentage.
The administrator monitors students who fall below the required minimum (default 75%).

---------------------------------------------------------------------
## 1. How to run (XAMPP)

1. Copy the folder `student-attendance-system` into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open http://localhost/phpmyadmin -> **Import** -> choose `database/schema.sql` -> Go.
4. Import `database/seed.sql` the same way (demo data: classes, students, 4 weeks of attendance).
5. If your MySQL has a password, edit `includes/config.php` (DB_USER / DB_PASS).
6. Open http://localhost/student-attendance-system/

| Role    | Email                  | Password    |
|---------|------------------------|-------------|
| Admin   | admin@college.edu      | Admin@123   |
| Teacher | teacher1@college.edu   | Teacher@123 |
| Teacher | teacher2@college.edu   | Teacher@123 |
| Student | student1@college.edu   | Student@123 |

Students are `student1` ... `student14` (class 1 = student1-8, class 2 = student9-14).
Change these passwords before using the system for real.

---------------------------------------------------------------------
## 2. The five features

| # | Feature | File | Who |
|---|---------|------|-----|
| 1 | Class Register | `class_register.php` | Admin (add/edit/disable students), Teacher (view own classes) |
| 2 | Mark Attendance | `mark_attendance.php` | Teacher, Admin |
| 3 | Attendance Report | `report.php` | Teacher (own subjects), Admin |
| 4 | Student - My Attendance | `my_attendance.php` | Student (only own data) |
| 5 | Admin - Attendance Dashboard | `dashboard.php` | Admin |
| + | Setup (classes, subjects, teachers, assignments, minimum %) | `admin_setup.php` | Admin |

---------------------------------------------------------------------
## 3. Database design (`database/schema.sql`)

| Table | Purpose | Important constraints |
|-------|---------|-----------------------|
| `users` | Everyone who logs in | `email` UNIQUE, `role` ENUM(admin, teacher, student), password stored as bcrypt hash |
| `classes` | Class + academic year | UNIQUE(name, academic_year) |
| `subjects` | Subject code + name | `code` UNIQUE |
| `students` | Student details | `user_id` UNIQUE FK, UNIQUE(class_id, roll_no), `enrollment_no` UNIQUE, CHECK roll_no > 0 |
| `teaching_assignments` | Teacher <-> class + subject | UNIQUE(class_id, subject_id), FKs with CASCADE |
| `attendance_sessions` | One lecture = class + subject + date | UNIQUE(class_id, subject_id, attendance_date) so a lecture cannot be duplicated |
| `attendance` | One row per student per lecture | UNIQUE(session_id, student_id), `status` ENUM(present, absent, late), `remark` VARCHAR(150) |
| `settings` | Minimum attendance % | primary key = setting name |

Rule used everywhere: **attendance % = (present + late) / total lectures x 100**.

---------------------------------------------------------------------
## 4. Validations implemented

* **Every form:** CSRF token (server), Bootstrap/HTML5 validation (browser), PDO prepared statements (SQL injection), `htmlspecialchars` on all output (XSS).
* **Login:** valid email, password required, disabled accounts blocked, 60-second lock after 5 wrong attempts, session id regenerated.
* **Roles:** each page calls `require_login([...roles])`; a student can never open teacher/admin pages, and the student id is read from the session (never from the URL).
* **Mark attendance:** teacher may use only his assigned class+subject, date must be valid and not in the future, teachers can go back only 7 days (`BACKDATE_DAYS_TEACHER`), every active student must have a status from {present, absent, late}, remark max 150 characters, saved in one transaction, saving again edits the same lecture (no duplicates).
* **Class register (add/edit student):** name pattern, valid email, unique email, roll 1-9999 and unique inside the class, enrollment number pattern and unique, password 6-72 characters.
* **Report / My Attendance:** dates must be real dates and "from" cannot be after "to".
* **Setup:** minimum % between 1 and 100, academic year must be consecutive (2026-2027), subject code pattern, an assignment cannot be removed once attendance exists for it.

---------------------------------------------------------------------
## 5. Folder structure

```
student-attendance-system/
|-- index.php            redirects to the right home page
|-- login.php / logout.php
|-- class_register.php   Feature 1
|-- mark_attendance.php  Feature 2
|-- report.php           Feature 3 (+ CSV export)
|-- my_attendance.php    Feature 4
|-- dashboard.php        Feature 5 (+ CSV export of defaulters)
|-- admin_setup.php      classes, subjects, teachers, assignments, minimum %
|-- includes/            config.php, db.php, auth.php, helpers.php, header.php, footer.php
|-- assets/css/style.css, assets/js/app.js
`-- database/schema.sql, seed.sql
```

---------------------------------------------------------------------
## 6. Code explanation (what every part does)

The code files also contain a comment on almost every block. This is the summary.

### includes/config.php
* `const DB_HOST, DB_NAME, DB_USER, DB_PASS` - connection details in one place.
* `BACKDATE_DAYS_TEACHER` - how many days back a teacher may mark attendance.
* `date_default_timezone_set('Asia/Kolkata')` - makes "today" follow Indian time.

### includes/db.php
* `db()` creates the PDO connection once (`static $pdo`) and returns the same object afterwards.
* Options: errors become exceptions, rows come back as associative arrays, real prepared statements.
* If the connection fails, a friendly message is shown instead of a stack trace.

### includes/auth.php
* Starts the session with `httponly` and `samesite` cookie flags.
* `current_user()` returns the logged-in user from `$_SESSION['user']`.
* `home_for_role()` decides the landing page (admin -> dashboard, teacher -> mark attendance, student -> my attendance).
* `require_login($roles)` sends guests to login and shows a 403 page for a wrong role.

### includes/helpers.php
* `e()` escapes HTML. `redirect()` sends a Location header and stops.
* `csrf_token()`, `csrf_field()`, `csrf_verify()` - create, print and check the anti-CSRF token.
* `flash()` / `take_flash()` - one-time messages that survive a redirect.
* `min_percent()` reads the minimum % from `settings`. `pct()` calculates a percentage safely (no divide-by-zero).
* `pct_color()` returns green / yellow / red. `attendance_advice()` solves `(attended+x)/(total+x) >= min` to tell a student how many lectures to attend (or can still miss).
* `valid_date()` checks a real YYYY-MM-DD date. `assignments_for_user()` / `classes_for_user()` apply the "teacher sees only his own" rule.

### includes/header.php and footer.php
* Header prints the HTML head (Bootstrap + icons), the role-based navbar and flash alerts.
* Footer loads Bootstrap JS, `app.js`, optionally Chart.js (`$useChart`) and a page script (`$pageScript`).

### assets/js/app.js
1. Bootstrap validation for forms with `.needs-validation`.
2. Live table search for inputs with `data-filter-table`.
3. Success alerts disappear after 5 seconds.
4. Buttons with `data-confirm` ask "Are you sure?".

### login.php
Validate input -> look up user by email -> `password_verify()` -> check `is_active` -> `session_regenerate_id()` -> store user in session -> redirect by role. Wrong passwords are counted; after 5 the form is locked for 60 seconds.

### class_register.php (Feature 1)
* Builds the list of classes the user may open and ignores any other `class_id`.
* `validate_student()` checks all fields and uniqueness (email, roll in class, enrollment).
* POST actions (admin only): `add_student` (inserts into `users` and `students` in one transaction), `edit_student`, `toggle_student` (disable instead of delete so history stays).
* The student query uses `LEFT JOIN attendance` so students with no lectures still appear; each row shows an overall % progress bar.
* One Bootstrap modal is reused for Add and Edit; a small script copies `data-*` values into it.

### mark_attendance.php (Feature 2)
1. Dropdown lists only allowed class+subject pairs (`classId-subjectId`).
2. "Load students" (GET) validates the date and loads active students; existing marks are pre-filled when editing.
3. Save (POST) re-validates everything on the server, then in a transaction runs `INSERT ... ON DUPLICATE KEY UPDATE` for the lecture and for every student row.
4. JavaScript gives "All present / All absent" buttons and live Present / Late / Absent counters.

### report.php (Feature 3)
* Filters: class, subject, from/to date, "below minimum only".
* One grouped SQL query gives attended/total per student per subject; PHP pivots it into subject columns and calculates overall %.
* Rows below the minimum are highlighted; summary cards show students, class average and defaulters.
* `?export=1` streams a UTF-8 CSV (opens correctly in Excel). Print button uses the browser print dialog.

### my_attendance.php (Feature 4)
* Student id comes from the session, so nobody can view another student by changing the URL.
* Subject table uses `LEFT JOIN` so subjects with no lectures are still listed.
* Red warning with "attend the next N lectures" when below the minimum, otherwise "you can miss N more".
* Recent records table with a subject filter; optional date range.

### dashboard.php (Feature 5)
* Counters (students, teachers, overall %, below minimum, lectures marked today).
* Two Chart.js charts: subject-wise average (red bars below minimum) and daily trend for the last 14 days.
* Defaulter list (worst first) with the subjects that are below the minimum, class filter and CSV export.
* "Not marked yet today" list so the admin can remind teachers.

### admin_setup.php
Forms to set the minimum %, add class / subject / teacher and assign teachers. Every action is validated, duplicates are reported nicely (SQL error 23000), and an assignment that already has attendance cannot be deleted.

---------------------------------------------------------------------
## 7. Ideas for later
Holiday calendar, email/SMS alerts for low attendance, student leave requests, period/time-slot support, PDF reports.
