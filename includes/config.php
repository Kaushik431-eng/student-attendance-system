<?php
/**
 * config.php - global settings.
 * Change the DB_* values if your MySQL username/password are different.
 * XAMPP defaults are: user "root" and an empty password.
 */

const DB_HOST = 'localhost';            // MySQL server address
const DB_NAME = 'student_attendance';   // database created by database/schema.sql
const DB_USER = 'root';                 // MySQL username
const DB_PASS = '';                     // MySQL password (empty in XAMPP)

const APP_NAME = 'Student Attendance Tracking System';

// Teachers may only mark/correct attendance for the last N days (admin has no limit).
const BACKDATE_DAYS_TEACHER = 7;

date_default_timezone_set('Asia/Kolkata');   // so "today" matches the college's local date
