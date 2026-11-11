-- Attendance & workforce management: database schema (MySQL / MariaDB, utf8mb4).
-- One database per company installation. Applied by the installer (app/Services/Installer.php).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(80) NOT NULL PRIMARY KEY,
  v TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','hr','guard') NOT NULL DEFAULT 'hr',    -- guard: may only open the entrance page (/gate)
  lang CHAR(2) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  notif_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0,        -- the last notification this person has seen
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  attempted_at DATETIME NOT NULL,
  KEY ix_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shifts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  grace_late SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  grace_early SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  workdays VARCHAR(20) NOT NULL DEFAULT '0,1,2,3,4',   -- 0 = Sunday ... 6 = Saturday
  overtime_enabled TINYINT(1) NOT NULL DEFAULT 1,
  overtime_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  color VARCHAR(9) NOT NULL DEFAULT '#4f46e5',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employees (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL,                            -- also the user id typed on the fingerprint / face device
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  department_id INT UNSIGNED NULL,
  position VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(120) NULL,
  national_id VARCHAR(40) NULL,
  hire_date DATE NULL,
  end_date DATE NULL,
  shift_id INT UNSIGNED NULL,
  base_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
  pin_hash VARCHAR(255) NULL,                           -- PIN for the web clock page
  badge_ver INT UNSIGNED NOT NULL DEFAULT 1,            -- printed QR badge: raising it cancels every badge printed before
  badge_printed_at DATETIME NULL,                       -- last time this version of the badge was printed (NULL = not yet)
  pin_temp DATETIME NULL,                               -- set = the PIN was generated and sent in a message: it must be changed at the first sign-in and stops working after 7 days
  status ENUM('active','suspended','inactive') NOT NULL DEFAULT 'active',   -- suspended = stopped for a while, inactive = left / dismissed
  status_note VARCHAR(255) NULL,                        -- why (suspension or end of employment)
  status_until DATE NULL,                               -- suspension: last day; the employee is active again the day after
  notes TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_employees_code (code),
  KEY ix_employees_status (status),
  CONSTRAINT fk_emp_dep FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_emp_shift FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A different shift (or a day off when shift_id is NULL) for one employee on one date: rotating schedules.
CREATE TABLE IF NOT EXISTS employee_schedule (
  employee_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  shift_id INT UNSIGNED NULL,
  PRIMARY KEY (employee_id, work_date),
  CONSTRAINT fk_sched_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT fk_sched_shift FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS holidays (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  holiday_date DATE NOT NULL,
  name VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_holidays_date (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leaves (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'annual',           -- annual, sick, unpaid, maternity, other
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  reason VARCHAR(255) NULL,
  decided_by INT UNSIGNED NULL,                         -- the user who approved or rejected (or recorded it)
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,                      -- why it was rejected
  requested_by_employee TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = asked for on the employee portal, 0 = recorded by HR
  created_at DATETIME NOT NULL,
  KEY ix_leaves_emp (employee_id, start_date, end_date),
  KEY ix_leaves_status (status),
  CONSTRAINT fk_leaves_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  brand VARCHAR(40) NULL,
  protocol ENUM('adms','zk','csv','other') NOT NULL DEFAULT 'adms',
  serial VARCHAR(60) NULL,
  ip VARCHAR(45) NULL,
  port INT UNSIGNED NULL,
  model VARCHAR(80) NULL,
  location VARCHAR(120) NULL,
  approved TINYINT(1) NOT NULL DEFAULT 1,               -- a device that introduced itself waits here when auto-approval is off
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  att_stamp VARCHAR(40) NULL,                           -- ADMS: last record stamp the device told us
  last_seen DATETIME NULL,
  last_sync DATETIME NULL,
  last_error VARCHAR(255) NULL,
  punches_total INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_devices_serial (serial)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- People a device knows about (pushed by the device): used to create employees in one click.
CREATE TABLE IF NOT EXISTS device_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  device_id INT UNSIGNED NOT NULL,
  device_user_id VARCHAR(30) NOT NULL,
  name VARCHAR(120) NULL,
  card VARCHAR(30) NULL,
  privilege INT NULL,
  seen_at DATETIME NOT NULL,
  UNIQUE KEY uq_device_users (device_id, device_user_id),
  CONSTRAINT fk_du_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raw punches exactly as they arrived. Never edited: the daily result is calculated from them and can be recalculated.
CREATE TABLE IF NOT EXISTS punches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NULL,                        -- NULL: nobody has this device user id yet
  device_user_id VARCHAR(30) NOT NULL,
  punched_at DATETIME NOT NULL,
  device_id INT UNSIGNED NOT NULL DEFAULT 0,            -- 0 = web clock page or typed by hand
  direction ENUM('in','out','unknown') NOT NULL DEFAULT 'unknown',
  method VARCHAR(20) NOT NULL DEFAULT 'other',          -- finger, face, palm, card, pin, web, manual, import
  meta TEXT NULL,                                       -- JSON: ip, gps, selfie, reason...
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_punch (device_id, device_user_id, punched_at),
  KEY ix_punch_emp (employee_id, punched_at),
  KEY ix_punch_time (punched_at),
  CONSTRAINT fk_punch_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_days (
  employee_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  shift_id INT UNSIGNED NULL,
  status VARCHAR(12) NOT NULL,                          -- present, absent, leave, holiday, off, incomplete, pending
  first_in DATETIME NULL,
  last_out DATETIME NULL,
  punch_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  worked_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  late_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  early_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  overtime_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  anomalies VARCHAR(255) NULL,
  manual TINYINT(1) NOT NULL DEFAULT 0,                 -- set by hand: recalculation leaves it alone
  note VARCHAR(255) NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (employee_id, work_date),
  KEY ix_att_date (work_date, status),
  CONSTRAINT fk_att_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Salary payment tracking: one row per employee and month, created when the pay day arrives, marked paid by hand.
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,                              -- YYYY-MM
  due_date DATE NOT NULL,
  base_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  additions DECIMAL(12,2) NOT NULL DEFAULT 0,
  deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('due','paid') NOT NULL DEFAULT 'due',
  paid_at DATETIME NULL,
  paid_by INT UNSIGNED NULL,
  method VARCHAR(20) NULL,                              -- cash, bank, ccp, other
  statement_no VARCHAR(30) NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_payment (employee_id, period),
  KEY ix_pay_status (status, due_date),
  CONSTRAINT fk_pay_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NULL,
  entity_id VARCHAR(40) NULL,
  details TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Face and hand templates for the entrance camera: numbers only, never the photo. kind = face (128 numbers) or hand (finger proportions).
CREATE TABLE IF NOT EXISTS biometrics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  kind ENUM('face','hand') NOT NULL,
  side VARCHAR(5) NULL,                                 -- hand: left or right
  vec TEXT NOT NULL,                                    -- JSON list of numbers
  live TINYINT(1) NOT NULL DEFAULT 0,                   -- 1 = recorded while the person passed the proof-of-life challenge (turn the head / close the hand)
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  KEY ix_bio_emp (employee_id, kind),
  CONSTRAINT fk_bio_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every try at the entrance camera, recognised or not (the photo of a try is kept when the setting says so).
CREATE TABLE IF NOT EXISTS gate_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  method VARCHAR(10) NOT NULL,                          -- qr, face, hand
  result VARCHAR(12) NOT NULL,                          -- ok, unknown, duplicate, inactive, refused
  employee_id INT UNSIGNED NULL,
  score DECIMAL(6,4) NULL,                              -- distance to the best template (smaller = closer)
  photo VARCHAR(80) NULL,
  live TINYINT(1) NULL,                                 -- 1 = the proof-of-life challenge was passed for this try
  user_id INT UNSIGNED NULL,
  KEY ix_gate_time (at),
  KEY ix_gate_emp (employee_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Periods an employee was suspended: those days are not counted absent (they show as leave).
CREATE TABLE IF NOT EXISTS employee_suspensions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,                                   -- NULL = still suspended
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_susp_emp (employee_id, start_date),
  CONSTRAINT fk_susp_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Filters a person saved on a list (the address of the list with its filters), one set per person.
CREATE TABLE IF NOT EXISTS saved_views (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  page VARCHAR(30) NOT NULL,                            -- attendance, employees, punches, payroll, gatelog
  name VARCHAR(60) NOT NULL,
  query VARCHAR(500) NOT NULL,                          -- the query string without the page's own path
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_view_name (user_id, page, name),
  CONSTRAINT fk_view_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Things the managers should know about. The text is not stored: only the kind and its numbers, so each person reads it in their own language.
CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(30) NOT NULL,                            -- leave_request, unmatched, device_offline, suspension_end, payroll_due, gate_alert
  level VARCHAR(5) NOT NULL DEFAULT 'info',             -- info, warn, bad
  dedupe VARCHAR(80) NOT NULL,                          -- the same thing is told once (for example one per device per day)
  params VARCHAR(500) NULL,                             -- JSON with the numbers and names the sentence needs
  link VARCHAR(120) NULL,                               -- where the notification leads, relative to the site
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_notif_dedupe (dedupe),
  KEY ix_notif_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
