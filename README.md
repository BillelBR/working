# Attendance platform

Employee attendance, shifts, leaves and salary-payment tracking for companies of **10 to 50 people**.
Each company installs **its own copy on a computer of its own** (XAMPP on Windows). One database per company, nothing leaves the building.

* Languages: **Arabic (right to left), French, English**, switchable on every page.
* Light and dark theme, works on phones.
* Works **offline**: no CDN, no external font, no outside service.
* Stack: **PHP 8.2, MySQL / MariaDB, plain HTML, CSS and JavaScript**. No framework, no Composer, no build step.

> Status in one paragraph: everything that does not need a physical terminal is built and tested (see [Tests](#19-tests)). The terminal side (push protocol of ZKTeco-type devices) is built from the protocol and tested against a simulated terminal, **not yet against a physical one**. Reading a terminal over the network (ZK "pull") and other brands are not built yet. Details in [Device support](#7-connecting-attendance-devices).

---

## Table of contents

1. [What it does](#1-what-it-does)
2. [Requirements](#2-requirements)
3. [Installation](#3-installation)
   * [3.5 The desktop application (Attendance.exe)](#35-the-desktop-application-attendanceexe)
4. [Day-to-day use](#4-day-to-day-use)
   * [4.2 Status buttons and saved filters](#42-status-buttons-with-their-numbers-and-saved-filters), [4.3 Export](#43-export-real-excel-pdf-csv), [4.4 Notifications](#44-notifications)
5. [How it works: the big picture](#5-how-it-works-the-big-picture)
6. [How the daily result is calculated](#6-how-the-daily-result-is-calculated)
7. [Connecting attendance devices](#7-connecting-attendance-devices)
8. [The web clock page](#8-the-web-clock-page)
   * [8b. The entrance camera (guard's page)](#8b-the-entrance-camera-guards-page)
9. [Shifts, schedules, holidays, leaves](#9-shifts-schedules-holidays-leaves)
10. [Employee portal and leave requests](#10-employee-portal-and-leave-requests)
11. [Salary payment tracking](#11-salary-payment-tracking)
12. [Reports](#12-reports)
13. [Roles and permissions](#13-roles-and-permissions)
14. [Settings reference](#14-settings-reference)
15. [Data model](#15-data-model)
16. [Code tour](#16-code-tour)
17. [Security](#17-security)
18. [Background jobs and backups](#18-background-jobs-and-backups)
19. [Tests](#19-tests)
20. [Troubleshooting](#20-troubleshooting)
21. [Limits and roadmap](#21-limits-and-roadmap)
22. [Third-party code](#22-third-party-code)

---

## 1. What it does

| Area | Feature |
|---|---|
| **Punches** | From a fingerprint / face / palm / card terminal, from a web page (employee number + PIN), from a file exported by any device, or typed by hand (with a mandatory reason). Raw punches are kept exactly as received. |
| **Daily result** | Arrival, departure, hours worked, late, early leave, overtime, absence, missing punch; fixed breaks; night shifts; holidays; leaves; days worked on a day off. |
| **People** | Employees with department, job title, shift, salary, hire / end date, PIN for the web clock. Deactivate instead of delete: history is kept. |
| **Time rules** | Shifts (hours, working days, break, grace for late / early, overtime threshold), one-day exceptions and rotations, public holidays, leaves. |
| **Employee portal** | Employees sign in at `/me` with their number and PIN: today, their attendance of any month, annual leave balance, **leave requests** (HR approves or rejects), paid salary statements, change of PIN. |
| **Salary payments** | Not a payroll engine. A line per employee and month appears when the pay day arrives; mark it paid, print the statement. |
| **Reports** | Monthly sheet (employee x day), totals, Excel (.xlsx) and CSV export, print. |
| **Dashboard** | Who arrived, who is inside, late, absent, on leave; latest punches; 7-day chart; alerts (overdue salaries, silent devices, unknown device numbers, missing punches). Refreshes by itself. |
| **Safety** | Roles (administrator, HR), activity log of every change, sign-in lock, CSRF protection, nightly backup script. |

---

## 2. Requirements

* Windows computer that stays on during working hours (a normal office PC is enough).
* **XAMPP** with PHP 8.2 or newer and MariaDB / MySQL. Extensions needed: `pdo_mysql`, `mbstring`, `openssl` (all enabled in a default XAMPP). The installer checks them.
* A browser. Employees' phones only need a browser.
* For terminals: same local network as the computer.

---

## 3. Installation

### 3.1 Try it in two minutes (built-in server)

1. Open the XAMPP control panel and start **MySQL** (Apache is not needed).
2. Double-click **`start.bat`** and keep its window open. It starts PHP's built-in server on port **8080** and the background worker.
3. Open <http://localhost:8080>. The **setup wizard** asks for:
   * company name, default language, time zone;
   * administrator username and password (8 characters or more);
   * database access (the XAMPP defaults `127.0.0.1`, `3306`, `root`, empty password work; the database `attendance` is created if missing);
   * optionally "demonstration data": 12 fake employees and three weeks of punches, **PIN 1234** for everybody, to look around.
4. Sign in with the administrator account.

`start.bat` is fine for 10 to 50 people. For a permanent installation use Apache (3.2). **The simplest way for the person who runs the computer is the desktop application (3.5): one icon on the desktop, no folders, no black window.**

### 3.2 Permanent installation with Apache (XAMPP)

Add this to `C:\xampp\apache\conf\extra\httpd-vhosts.conf` (or the end of `httpd.conf`) and restart Apache:

```apache
Alias /attendance "C:/work/working/public"
<Directory "C:/work/working/public">
    AllowOverride All
    Require all granted
    DirectoryIndex index.php
</Directory>
```

The platform is then at `http://localhost/attendance`. `public/.htaccess` sends every address that is not a file to `index.php`. The platform detects the folder it is served from by itself (`/attendance`, or nothing at the root), so links, cookies and the QR code are right in both cases. This layout was tested.

Only the **`public`** folder is served. The database password (`config/config.php`), the code, the backups and the stored photos are outside it. Each private folder also has an `.htaccess` that denies access, in case someone points Apache at the project root.

On the company computer also do:

* give it a **fixed IP address** (router or Windows network settings) so that terminals and phones always find it;
* allow the port in the **Windows firewall** (80 for Apache, 8080 for `start.bat`);
* schedule the worker and the backup in the Windows Task Scheduler ([section 18](#18-background-jobs-and-backups)).

### 3.3 Command-line installation

Same as the wizard, handy for scripts:

```
php bin\install.php --company="My Company" --admin=admin --password=Secret12345 --db=attendance --lang=fr [--demo]
```

Options: `--db-host`, `--db-port`, `--db-user`, `--db-pass`, `--tz`, `--name`.

### 3.4 What the installer does

1. Refuses to run if `config/config.php` exists (so a second run cannot overwrite a live installation).
2. Connects to the server, creates the database (utf8mb4) if missing; refuses if that database already contains users.
3. Runs `database/schema.sql` (all `CREATE TABLE IF NOT EXISTS`).
4. Stores the settings, creates the administrator, a first shift (Sunday to Thursday, 08:00-16:00, 60 min break) and the fixed-date Algerian holidays for last year, this year and next year.
5. With demo data: departments, a day and a night shift, 12 employees, 21 days of generated punches (a few lates, absences, missing punches, a leave, an unknown device number), and the salary lines of the last two months.
6. Writes `config/config.php` (database access and a random 256-bit secret used to sign the QR codes). **Last**, so an installation that failed halfway can simply be retried after dropping the database.

### 3.5 The desktop application (Attendance.exe)

A small Windows program (60 KB) so that nobody has to open folders or a black window. **It does not change how the platform is used on the other devices**: phones, other computers and the fingerprint terminals still reach the server over the network exactly as before.

**What it does**

* Starts MySQL (XAMPP) if it is not running, the platform's web server (on every network card, port 8080 by default) and the background worker, all hidden. It keeps them alive: a server that stops is restarted (up to five times a minute, with a notice from the tray). It stops MySQL on exit only if it started it, and cleanly.
* Shows a window with the state (green dot = running), the address **on this computer** and the address **on the network** (the one to give to phones; **Copy** puts it in the clipboard), and buttons *Open the platform*, *Entrance camera (guard)*, *Restart*, *Log*, *Stop*.
* Opens the platform in **its own window** (Microsoft Edge or Chrome in "app" mode: no tabs, no address bar), with its own profile, so it feels like a program and does not touch the user's normal browsing. The guard's button opens `/gate` the same way; the camera permission is remembered.
* Puts an icon in the tray (double-click = open; right-click = menu). Closing the window with the X only hides it: **the platform keeps running for everybody**. *Stop* (after a confirmation) really stops it.
* Tells the platform the address of the computer on the network, so the links in the access messages (section 10.1) are correct without any setting.
* Languages: Arabic (right to left), French, English, chosen from the language of Windows (or `language=` in `launcher.ini`).
* If the program is killed, the web server dies with it (a Windows "job"), so no server is left running by mistake.

**Install (once, on the computer that serves the others)**

1. XAMPP installed (MySQL and PHP; Apache is not needed), the platform folder in place (for example `C:\attendance`).
2. Double-click **`desktop\install.bat`** (or `desktop\install.bat autostart` to also start with Windows). It builds `Attendance.exe` with the C# compiler that is part of Windows (nothing to download; built on your computer, so Windows does not show an "unknown publisher" warning) and creates **"Attendance platform"** on the desktop and in the Start menu.
3. Double-click the icon. The first time, the setup wizard of the platform opens (section 3.1, step 3).
4. In the window, if it shows the orange warning about the firewall, click **Allow other devices**: Windows asks for the administrator's consent once and a rule is added for this port, **private and domain networks only** (never public Wi-Fi). Without it phones cannot connect.
5. Give the computer a **fixed IP address** (router or Windows), otherwise the address in the messages already sent stops working when it changes.

**Every day**: switch the computer on; if *Start with Windows* is ticked (checkbox in the window) the platform is already running, otherwise double-click the icon. Sign in with your administrator account. The employees use the network address, the guard uses the *Entrance camera* button.

**Settings** (`launcher.ini` next to `Attendance.exe`, optional; copy `launcher.ini.example`): `port`, `xampp`, `php`, `mysqld`, `mysql_ini`, `mysqladmin`, `mysql_autostart=0`, `language`. By default XAMPP is searched in `C:\xampp`, `D:\xampp`, `E:\xampp`.

**Remove**: `desktop\uninstall.bat` (stops the program, removes the shortcuts and the start-with-Windows entry; the platform and its data are untouched). `Attendance.exe --stop` stops a running copy from a command line or a scheduled task; running `Attendance.exe` a second time only brings the first window to the front.

**Good to know**: a browser session ends when the application window is closed, so you sign in again (the browser can remember the password). The log is `storage\logs\launcher.log`. If the port is used by another program the window says so: change `port=` in `launcher.ini`. If you killed the launcher by force, MySQL (which it started) keeps running on purpose (killing a database abruptly can damage it); the next start simply reuses it. It is for **Windows only**; on another system use `php -S 0.0.0.0:8080 -t public public/index.php`.

**Checked** (on the real machine): MySQL, server and worker start by themselves from nothing; the page answers on `localhost` and on the network address; a second launch does not start a second copy; `--stop` closes everything including MySQL; killing the launcher takes the web server with it; the window in English and in Arabic (right to left) was looked at on screen; the link inside the access message uses the network address.

---

## 4. Day-to-day use

| You want to... | Go to |
|---|---|
| See what is happening now | **Dashboard** |
| See one day for everybody, fix a day | **Attendance** (pick a date, filter, pencil icon to correct a day) |
| See raw punches, add a forgotten punch | **Punches** |
| Add an employee | **Employees > New employee** (the number must equal the number typed on the terminal) |
| Define work hours | **Shifts** |
| Answer leave requests, record a leave / a holiday | **Leaves** (requests waiting are at the top, with a badge in the menu) / **Holidays** |
| Give employees their own space | Share `http://<computer>/me`; they sign in with number + PIN (**Settings > Employee portal** to limit it) |
| Pay salaries | **Salary payments** (pick the month, *Mark paid*, print) |
| Monthly sheet, Excel export | **Reports** |
| Connect a terminal, import a file | **Devices** |
| Show the QR code at the entrance | **Entrance screen** |
| Change rules, users, see who did what | **Settings**, **Users**, **Activity log** (administrator only) |

**Typical first week:** install, set the shift, create the employees (or let the terminal send them, section 7.4), give each a PIN if they will use the web clock, put the entrance screen on a tablet, check the dashboard each morning.

### 4.1 Lists and calendars

* **Every list** has a toolbar: *search in this list* as you type (accents and case ignored), the **count** ("3 of 12"), **sortable columns** (click a header; numbers, dates, times and text sort correctly, empty cells go last, a row and its hint line stay together), **Compact / Comfortable** density (remembered on this computer), a **sticky header** and its own scroll on long lists, and an **Export** menu (a real Excel file, a PDF, or CSV, see 4.3) of what is on screen. It reads the table that is already in the page: nothing to configure.
* **Every date and month field** is a real calendar: month grid, localised month and weekday names (Algerian month names in Arabic, Latin digits), the week starts on Sunday, **Friday and Saturday are shaded**, days outside the allowed range are disabled (for example the future on the attendance page), keyboard (arrows, PageUp / PageDown, Enter, Esc), *Today* and *Clear*, a **bottom sheet on phones**, and it works inside dialogs. The field underneath is still a normal date field, so forms, validation and "apply by itself" filters behave exactly as before. Filters with a *from* and a *to* (punches, ...) get **quick ranges**: today, yesterday, this week, this month, last 30 days, this year.
* **Holidays** show the **calendar of the whole year** (12 months, holidays marked with their name, weekends shaded, today ringed) above the list.

### 4.2 Status buttons with their numbers, and saved filters

* **Status buttons carry their number**: *Attendance* (All / Present / Late / Absent / On leave / Missing punch / In progress, for the chosen day and department; someone who punched in and is still at work counts as present, as the list shows), *Employees* (Active / Suspended / Inactive / All, for the current search and department), *Salary payments* (All / To pay / Paid for the month), *Punches* (All / Web page / By hand or file / No employee, and one button per terminal, for the chosen dates and employee), *Entrance log* (per result; *Refused* adds suspended and former employees). The number is the number of rows you get by pressing the button, and a button with 0 is dimmed. The numbers come from the database at each page load, not from the rows shown, so they stay right on long lists.
* **Saved filters**: on those five lists the **Saved filters** button keeps the filters now on screen under a name ("late in the workshop", "unmatched punches") so that one click brings them back. By default the date or period is *not* kept (the list opens on today / this month); tick the box to keep it. Each person has their own filters (20 per list at most, nobody sees or deletes somebody else's). A saved filter is only a query string stored under a name: applying it is a normal link to the list, the page it leads to is one of the five fixed ones, and the stored pairs are rebuilt from scratch (short names and values only), so it cannot send anyone elsewhere.

### 4.3 Export: real Excel, PDF, CSV

The **Export** menu of every list gives:

* **Excel file (.xlsx)**, a real workbook (written by the platform itself, no library): a violet header row that stays in view, a **filter on every column**, widths that fit, **real dates, real times (hh:mm) and real numbers** (so Excel can sort, filter and sum them; a salary is a number shown as `85 000.00 DZD`), codes with a leading zero kept as text, a sheet that **reads right to left in Arabic**, and a landscape A4 page that prints at the width of the paper. A text that starts with `=` is stored as text and can never run as a formula. The monthly report (*Reports*) has its own *Export* that writes the whole month with the totals as numbers.
* **PDF file**: the title, the company, the date and the number of rows, a violet header repeated on every page, striped rows, page numbers; A4 portrait, or landscape when the list has more than six columns. Arabic comes out joined and right to left. It is printed by **Microsoft Edge or Google Chrome installed on the computer that runs the platform** (headless, from a small page made on the spot, in a temporary folder that is deleted at once); on a computer without either, the PDF button says so and the Excel file still works. While it prints (2 to 5 seconds) the built-in `php -S` server does nothing else: with Apache this does not matter.
* **CSV (text)**: as before, UTF-8 with the mark Excel needs.

What is exported is **what is on screen**: after a search, only the matching rows. The page sends its headers and rows (with a type for the dates, times and numbers it recognised) and the server builds the file: nothing is read from the database there, so one can only export what one already sees; the request needs the signed-in session and its CSRF token, at most 5 000 rows and 40 columns, and the export is written to the activity log.

### 4.4 Notifications

The **bell** in the top bar shows how many things you have not seen; it opens **Notifications** (the newest first, new ones highlighted, an *Open* button leading to the right page). The platform looks at its own data (a sweep at most once a minute, when a page asks for the number) and tells, once each: a **leave request** waiting for an answer, **numbers punched on a terminal that are not employees yet** (one message for the whole set), a terminal **waiting for approval**, a terminal **silent for 30 minutes** during work hours (06:00 to 22:00), a **suspension that ended** (reactivate or extend), **salaries overdue** (one message per month), and **doubtful tries at the entrance camera** today (5 or more unknown or not-live, told again when the number doubles). Each person has their own "seen" marker; the entrance guard sees none of it. The text is not stored, only its kind and numbers, so each person reads it in their own language. Messages older than 60 days are removed.

While any page of the platform is open in the browser, new notifications appear as a small message at the corner, and if you press **Desktop notifications** on the Notifications page and allow it, also as a notification of the computer. This works **only while the platform is open in a browser tab** (there is no background service): it is not an SMS or WhatsApp message, and nothing reaches a phone that has the page closed.

---

## 5. How it works: the big picture

```
 terminal (ADMS push) --\
 web clock page ---------\
 exported file (CSV/DAT) --> PunchService --> punches  (raw, never edited)
 punch typed by hand ----/        |
                                  v
                         AttendanceService  (loads shift, exceptions, holidays, leaves, punches of the window)
                                  |
                                  v
                       AttendanceCalculator (pure rules, no database)
                                  |
                                  v
                         attendance_days  (one row per employee and day)
                                  |
              dashboard / attendance page / reports / payroll hints
```

The key idea: **raw punches and calculated days are separate.** Punches are the facts and are never modified. The daily result is derived and can be recalculated at any time (after changing a shift, a holiday or a rule) without losing anything. Only a day that an administrator edited by hand is protected from recalculation.

### Request lifecycle

1. The web server sends every request to `public/index.php` (the built-in server serves real files such as CSS directly).
2. It sets the security headers (strict Content-Security-Policy, no inline script), computes the path relative to the folder the site lives in, loads the routes.
3. Starts the session, picks the language (cookie, then the signed-in user's choice, then the company default; for the wizard, the browser language), initialises translations.
4. If the platform is not installed, every path except `/install` and `/lang` redirects to the wizard.
5. The **router** matches method + exact path, then checks in this order: CSRF token (POST), signed in (redirect to `/login?next=...`), role (403).
6. A controller reads input, calls services, and renders a view in `views/` inside `layout.php` (or `layout_plain.php` for sign-in, setup, clock page, statements).
7. Any uncaught error is logged to `storage/logs/php-error.log` and a friendly 500 page is shown (terminals get a plain `ERROR`).

### Time

All times are stored as local wall-clock `DATETIME` in the company time zone (setting, default `Africa/Algiers`, which has no daylight saving). The time zone is applied at start-up to PHP; PHP always supplies the timestamps (no `NOW()` in SQL), so database and web server can never disagree.

---

## 6. How the daily result is calculated

The calculator (`app/Services/AttendanceCalculator.php`) is a **pure function**: you give it the date, the shift, the punch times of that day and a few facts (current time, holiday name, on leave, forced day off) and it returns the result. Every rule below is covered by `tests/calc_test.php`.

### 6.1 Which punches belong to a day

A punch belongs to the day whose **window** contains it. With a shift, the window starts *window_before* minutes (default 180) before the shift start and ends *window_after* minutes (default 360) after the shift end. Without a shift the window is the calendar day.

A night shift 22:00-06:00 that starts on Monday has the window Monday 19:00 to Tuesday 12:00, so the 06:03 punch on Tuesday morning belongs to Monday's shift. The result is stored under the day the shift **starts**.

### 6.2 Rules, in order

1. **Double punches**: a punch closer than *dedupe_minutes* (default 5) to the previous kept punch counts once (a finger pressed twice).
2. **Arrival = first punch, departure = last punch.** The in / out flag sent by a terminal is deliberately not trusted (people press the wrong key).
3. **Worked time** = departure - arrival - the shift's fixed break (never negative). Lunch punches in the middle do not change the result; they are only used to flag an odd number of punches.
4. **Late**: if arrival is later than start + *grace for arrival*, late = minutes from the **start** (not from the end of the grace). Arriving exactly at start + grace is on time.
5. **Early leave**: if departure is earlier than end - *grace for departure*, early = minutes between departure and end.
6. **Overtime**: if the shift counts overtime and departure is at least *overtime threshold* minutes after the end, overtime = minutes from the **end**.
7. **One punch only**: status *in progress* while the day can still get its second punch, *missing punch* once the day's window is over. Lateness is still counted from that single punch.
8. **No punch on a working day**: *pending* until the window of the day is over, then *absent*.
9. **Holiday / leave / day off** with no punch: *holiday* (wins over leave), *leave*, *day off*.
10. **Punch on a holiday or day off**: the person worked: status *present*, the whole worked time counts as overtime, flagged "worked on a day off / holiday". A single punch there becomes *missing punch* after the day.
11. **Punch during an approved leave**: counted as present and flagged.
12. **No shift assigned**: the platform records punches and shows first / last / worked time, but cannot say late, early or absent (the dashboard warns about employees without a shift).

### 6.3 Worked examples (shift 08:00-16:00, break 60, grace 10, overtime from 30 min)

| Punches | Result |
|---|---|
| 07:55, 16:05 | present, worked 7h10, no late, no overtime |
| 08:10, 16:00 | present, **not late** (exactly at the grace) |
| 08:11, 16:00 | late **11** min |
| 08:00, 15:30 | early leave 30 min |
| 08:00, 16:29 | overtime 0 (under the 30-minute threshold) |
| 08:00, 16:30 | overtime 30 |
| 08:00, 08:02, 16:00, 16:01 | present (the extra punches are duplicates) |
| 08:00 only, day still open | in progress |
| 08:00 only, day over | missing punch |
| nothing, day over | absent |
| nothing on Friday | day off |

### 6.4 When it runs

* when a punch arrives (that employee, the day before and that day, for night shifts);
* when an employee, shift, schedule exception, leave or holiday changes (the affected days);
* every minute at most, for today and yesterday, when a page is opened or by the worker (this is what turns *pending* into *absent* when the time passes);
* on demand: **Attendance > Recalculate** for a period of up to 93 days. Only an administrator can tick "also replace days edited by hand".

A day edited by hand (status, minutes and a mandatory reason, kept in the activity log) keeps `manual = 1` and is skipped by every automatic recalculation.

---

## 7. Connecting attendance devices

### 7.1 Support status (honest)

| Way in | Status |
|---|---|
| **Push (ADMS / iClock)**: ZKTeco terminals and many clones with a *Cloud Server / ADMS* menu | Implemented. Tested against a **simulated** terminal that follows the protocol (`tests/adms_test.sh`). **Not yet tried on a physical terminal**: models differ, send the model if one does not connect. |
| **File import** (USB export, CSV, TXT, DAT) from any brand | Implemented and tested. |
| **Web clock page** | Implemented and tested in a real browser. |
| ZK over the network (the platform reads the terminal, UDP 4370) | **Not built**: it needs a real terminal to test against. |
| Hikvision, Dahua, Suprema, Anviz... | **Not built.** Use file import meanwhile. |

There is no single protocol shared by all terminals, so "any brand" is reached through adapters: the push protocol and the file import cover most of the market today, and each new brand is one more adapter class in `app/Devices/`.

### 7.2 The push protocol, step by step

You do not configure anything on the platform: the **terminal calls the platform**. On the terminal: *Menu > Communication > Cloud Server (ADMS)*, server = IP of the computer, port = 80 (Apache) or 8080 (`start.bat`).

1. **Hello** `GET /iclock/cdata?SN=<serial>&options=all&pushver=...`
   The platform looks the serial up; unknown serial = **automatic recognition**: a device row is created, approved at once only if it comes from a private network address **and the option *auto-approve* is on (it is off by default since the security review: any computer on the network could otherwise introduce itself and send forged punches)**; otherwise it waits in *Devices* for one click. The reply is the settings text the terminal expects (`GET OPTION FROM: <serial>`, `ATTLOGStamp=...`, send interval, `TransFlag=TransData AttLog OpLog EnrollUser ChgUser`, real-time on).
   First time `ATTLOGStamp=None` makes the terminal send its whole history; afterwards the platform answers with the last stamp it received, so only new records come.
2. **Punches** `POST /iclock/cdata?SN=...&table=ATTLOG&Stamp=...`
   Body: one line per punch, tab separated: `PIN  YYYY-MM-DD HH:MM:SS  status  verify  workcode ...`.
   * `verify` becomes the method: 1 fingerprint, 15 face, 25 palm, 2 / 4 card, 0 / 3 PIN, other = other.
   * `status` 0 / 4 = in, 1 / 5 = out, others unknown (stored, but the calculator uses first / last punch anyway).
   * Each line goes through `PunchService`: matched to the employee whose **number equals the PIN** (numeric match ignores leading zeros: `007` = `7`), stored, duplicates ignored thanks to a unique key `(device, user number, time)`. Reply `OK: <count>`.
   * Unknown numbers are stored with no employee and listed (dashboard alert, *Punches > No employee*); creating the employee later links them automatically and recalculates.
3. **People** `POST ...&table=OPERLOG` (or `USERINFO`): lines `USER PIN=7<TAB>Name=Ali<TAB>Card=...` are stored in `device_users`. *Devices* then offers **"Create N employees"**: the device number becomes the employee number.
4. **Heartbeat** `GET /iclock/getrequest?SN=...` updates "last seen". A device silent for 15 minutes shows as *silent* and raises a dashboard alert.

**Nothing is lost when a device is not approved:** the platform answers `403` to its punches, so the terminal keeps them and resends after approval. Calls with no serial get `400`; strange characters in the serial are stripped; at most 40 devices and 10 waiting ones can be registered, so a stranger on the network cannot fill the table.

### 7.3 File import

*Devices > Import a file.* Accepts what any device or software exports, up to 8 MB:

* delimiter detected: tab, `;`, `,`, `|` (space only as a last resort);
* with or without a header line; header names recognised in English and French (`ID`, `PIN`, `User ID`, `Matricule`, `Date`, `Time`, `Date/Heure`, `Check Time`, `Status`...);
* date and time in one column or two; formats `2026-11-09 07:55:12`, `09/11/2026 07:55`, `09-11-2026`, `09.11.2026`, `2026/11/09`, ISO with `T`; day-first for slashes; impossible dates (31/02) rejected;
* without a header (USB export `attlog.dat`): first column = number, first column that looks like a date and time = moment;
* UTF-8 with or without BOM, UTF-16 accepted.

Already known punches are skipped, unknown numbers are stored without employee, bad lines are counted. The summary says how many of each.

### 7.4 Matching people: the employee number

The **employee number is the device user number**. Create employees with the same numbers as on the terminal (or import them from the terminal, 7.2 step 3) and everything links up. The order does not matter: punches received first are linked when the employee appears.

---

## 8. The web clock page

Address `/clock`, public (no sign-in). For a company with no terminal, or as a second door.

The employee types their **number and PIN** (set on the employee's page, **6 to 8 digits** for a new one, stored hashed; older 4-digit PINs keep working until they are changed). The server decides in/out: it looks at the last punch of the previous 18 hours; if that was an "in" the new one is an "out", otherwise "in". A second punch within *dedupe_minutes* is refused with the time of the first.

Checks, all optional except the PIN, in *Settings > Web clock*, evaluated in this order:

1. **Clock enabled**.
2. **Allowed networks** (`192.168.1.0/24`, one per line; the computer running the platform is always allowed).
3. **Rotating QR code**: the *Entrance screen* page shows a QR code containing `.../clock?q=<token>`. The token is `HMAC-SHA256(secret, minute number)` shortened to 20 characters, accepted for 3 minutes (time to type the PIN), so a photo of the screen is useless later. Only someone who sees the screen can punch. **Best protection without internet; works over plain http.**
4. **GPS circle**: the phone sends its position, the server computes the distance to the workplace (haversine) and refuses beyond the radius.
5. **Selfie**: a JPEG taken at the moment (checked: real JPEG header, 1 KB to 400 KB), stored under `storage/selfies/YYYY-MM/` and shown to signed-in users only.
6. **PIN**: five wrong attempts lock that **employee** (all spellings of the number, "7", "07", "007", count together) for 15 minutes; twenty from one address lock the address. The attempt is written before the PIN is tested, so a burst of parallel requests cannot all slip through, and a successful punch of another employee never clears the guesses made from the same address. An unknown number and a wrong PIN give the **same message** (no way to discover which numbers exist).

> **GPS and camera need https.** Phones give location and camera only to pages opened with https (or on the same computer). A local `http://192.168...` address does not qualify, so those two checks always fail on phones. Leave them off unless the site has a certificate. The QR code and the allowed networks work over http.

The page shows the **server's** time (not the phone's) and uses fetch for a smooth result; without JavaScript the form still works (full page reload with the result).

The punch is stored with method `web` and, in its details, the address, the GPS distance and the selfie file.

---

## 8b. The entrance camera (guard's page)

Address `/gate`. A camera plugged into the guard's computer watches the door. An employee shows **a QR badge, a face or a hand**; the page works out which one it is, asks the server who it is, shows the answer and **says it aloud** (Arabic, French or English, the language chosen on the page).

**Set-up (once)**

1. *Users*: create an account with the role **Entrance guard**. This role opens `/gate` and nothing else: every other address sends it back to the gate, and every other action is refused (403).
2. *Settings > Entrance camera*: choose the methods (QR badge and face are on by default, hand is off), sound, and whether a photo of every try is kept.
3. *Employees > an employee > Face, hand and QR badge*: tick the consent box, press *Start the camera*, then *Record the face* (five samples, turning the head a little between them). Print the badge there, or all badges at once from the same page of any employee (`/employees/badges`).
4. At the door: sign in as the guard, open `/gate`, press **Start** once (the browser then allows camera and sound), and leave the page open. *Full screen* is the button at the top. The camera is chosen with the list at the top when the computer has several.

**What happens at the door**

* The camera does almost nothing while nobody is there: it compares small grey copies of the picture every 0.14 s. When about 1 % of the picture changes, the page **wakes up** (the frame turns green) and looks for a QR code, a hand or a face for ten seconds after the last sign of life, then goes back to waiting.
* **QR badge**: the card holds `WKB1.<number>.<version>.<12 characters>`, where the last part is `HMAC-SHA256(secret, id + version)`. A QR code that is not a badge is ignored (the page only says it is not a badge). *New badge* on the enrolment page raises the version: every printed badge of that employee stops working at once (lost card).
* **Face**: the browser finds the face (TinyFaceDetector), turns it into 128 numbers (face-api / TensorFlow.js, offline) and sends **the numbers, not the picture**. It only accepts a face that is big enough, steady for two looks and **looking straight at the camera**, and sends the average of three looks. The server compares with the stored templates (Euclidean distance, the closest of each person's samples). It names the person only if the distance is below *Face strictness* (default 0.50) **and** the next person is at least 0.04 farther: two look-alikes give "not recognised", never a guess. A new face is refused at enrolment when it already belongs to somebody else (the message names that person).
* **Hand** (off by default): MediaPipe finds the 21 points of the hand; the page keeps 8 steady looks at an open hand facing the camera and sends 24 finger proportions (each bone divided by the length wrist to middle-finger base, so the distance to the camera does not matter). **This is not reliable enough to identify people** (measured, see the limits below), so it is off by default and not recommended.
* The camera chooses between hand and face by itself: a big open hand wins, otherwise a face. A QR code wins over both.
* The server then does what the web clock does: in/out follows the last punch (or the **Auto / Entry / Exit** switch of the page), a second punch within *dedupe_minutes* answers "already recorded" (and writes no punch). The punch gets the method `face`, `palm` or `card` (badge), the device *Entrance camera* (created automatically) and, in its details, the distance and the photo.
* **Voice**: recorded sentences in `public/assets/audio/<ar|fr|en>/` (`ok_in`, `ok_out`, `unknown`, `duplicate`, `inactive`, `refused`, `test`): *"Thank you, welcome"*, *"Thank you, goodbye"*, *"You were not recognized, please try again"*, *"Already recorded"*… They are ordinary MP3 files: **replace them with your own recordings** (same names) if you prefer your voice. They need no voice installed on the computer. If a file is missing the page falls back to a voice of the browser for that language, and always plays a short tone first. The speaker button at the top tests the sound.
* Every try is written to *Entrance log* (recognised or not, with the distance and the photo). Photos of tries that did not make a punch are deleted after 30 days.

**Proof of life: a photo must not work** (*Settings > Entrance camera > Proof of life*, on by default)

* **At enrolment** the face is recorded *between head turns*: look straight (2 samples), turn the head to one side, look straight (1), turn to the other side, look straight (2); the order of the two sides is random. Nothing is saved if a step fails (a still picture, or frontal photos with nobody turning, are refused) and the templates are marked **verified live**. The hand: 3 samples, **close the fist, open it again**, 2 samples. A template recorded without the proof is shown as "record again"; the server also refuses to enrol anything that does not come with the proof (an old or tampered page cannot).
* **At the door**, after a face is recognised and before it is accepted, the person is asked to **turn the head to a random side** (level 1, about 3 seconds; level 2: a turn to each side, in random order), voice and an arrow on screen, then to look straight again; **the face that comes back must be the face that was recognised** (nobody can swap during the turn). A hand: close the fist and open it. If the proof fails: no punch, nobody is named, the sentence *"We could not confirm that you are a real person, please try again"* is played, and the try is kept with its photo in the entrance log (tab *Proof of life failed*). QR badges are not concerned.
* **Why it works**: it is measured on the 68 landmarks of the face (the position of the nose between the two edges of the jaw). A flat picture, printed or on a screen, tilted or moved, cannot shift the nose between the sides of the face; only a real head can.
* **Honest limits**: it stops a photo held up to the camera, which is the practical attack. It does **not** stop a person who prepares two or three photos of the victim (straight, turned right, turned left) and swaps them quickly, or a pre-recorded video of the victim turning the head both ways (level 2 and the random order make that harder, not impossible). The proof is checked in the browser of the door computer, which is a trusted machine: someone who steals the guard's session could send numbers without any camera, which is why the guard account is kept private and the answer carries no match distance. No ordinary camera gives more than this; for real protection against a determined attacker use a device with a depth or infrared sensor.
* Tested with a fake webcam in Chrome (pictures played as the camera): a still photo is refused at enrolment and at the door, frontal photos without a turn are refused, a person turning the head to each side is enrolled and recognised, level 2 refuses a turn to one side only and accepts both, a hand that never closes is refused and one that closes and opens is accepted.

**Registering a new employee** (the checklist): creating an employee opens *Registration of <name>*, a list of steps with their state and one button each: **access message** (the PIN is made at once, section 10.1), **face print** with the proof of life, **palm print** (only when the hand method is on in Settings, and it is not recommended, see below), **QR badge**. A progress bar shows how many are done; the list is reachable at any time from the employee's page (*Registration checklist*).

**Printing the badges** (*Employees > Print badges*, address `/employees/badges`)

* Choose the people (all, a department, or a hand-picked list), the shape and the way of printing, and check the preview: **ID card** 85.6 × 54 mm (landscape) or **lanyard badge** 54 × 86 mm (portrait, with a mark where the slot is punched); **A4 sheets** (10 cards or 9 badges per sheet, dotted cutting lines) or **one per page** at the exact size of the card (for a card printer).
* The front shows the logo and name of the company, the initials of the employee, name, position, department, number and the **QR code** (27 mm, with its quiet margin); the back shows the logo, a text (*Settings > Badges*, or the standard sentence "this badge belongs to ... if found please return it") and a line telling to show the QR code at the entrance. Logo (PNG, JPG or WebP up to 400 KB, never SVG) and main colour are set in *Settings > Badges*. Names in Arabic print right to left.
* **No paper wasted**: the page shows how many slots of the sheet are used ("3 badges on 1 sheet of 10 slots, 7 empty slots would be wasted") and, when some employees have no printed badge yet, a button **Add 7 to fill the sheet**. *Show: only badges not printed yet* lists who still needs one. After printing, *Mark as printed* remembers it (the "did it print?" bar appears when the print window closes); a lost card (*New badge*) becomes "not printed" again. To **reuse a sheet that is already partly printed**, choose *Start on this slot* (the slots already used stay blank, on the back side too).
* Back sides are laid out **mirrored** on the A4 sheets, so printing double-sided with "flip on long edge" puts every back behind its front. In the print window: A4 (or the card size), scale 100 %, margins none, background graphics on.
* Checked: the preview is 85.6 × 54 mm and 54 × 86 mm to the tenth of a millimetre; the PDF Chrome produces has the right page size and page count in each of the four modes; long names, positions and departments are cut with dots instead of overflowing; and a card printed that way, shown to the camera, is read when it fills only 44 % of the picture.

**Suspended and former employees**

* An employee has three states: *Active*, *Suspended* (for a while, with an optional reason and an optional last day: access comes back by itself the day after) and *Inactive* (left or dismissed, with a reason and a date). Buttons are on the employee's page; every change is in the activity log.
* A suspended or former person is **refused everywhere and told why**: at the entrance camera (by badge, face or hand: the page turns solid red, shows the name, plays *"You are suspended, please see the administration"* or *"You are no longer allowed to enter..."*, no punch is written, and the try is kept with its photo in the log), on the web clock page and on the employee portal (only after the right PIN is typed, so nobody can discover who exists). The dashboard shows "N entry attempts today by suspended or former employees", and the entrance log has a *Refused* tab.
* During a suspension the days are **not counted absent**: they show as leave (the periods are kept in `employee_suspensions`, so the history stays right after a reactivation). Suspended people are left out of the daily lists, new salary lines and the leave and shift pickers. A terminal (fingerprint device) cannot be told: remove the person from the terminal as well.

**Limits to know**

* A face template is as good as the camera and the light: a backlit door or a dirty lens gives "not recognised". Re-enrol with the real camera at the real door, not with another one.
* The proof of life above stops a **photo** but not a prepared video or a quick swap of several photos of the same person (see its limits). The guard standing there and every try keeping its photo are the rest of the protection.
* **Hand recognition is experimental and not recommended.** It compares only the proportions of the fingers seen by an ordinary camera. Measured on photos of 12 different hands (3 of them open and facing the camera) with MediaPipe: the 24 proportions of the SAME hand change by 6 to 12 % on average between two looks (small turns, scale and light changes), while two DIFFERENT hands differ by 5 % to 29 %. The two ranges overlap, so no threshold both accepts the right hand and refuses the others. The default limit (3.5 %) therefore refuses most real attempts rather than naming a wrong person, but it is not a security measure. The enrolment, the matching and the automatic choice between hand and face work (tested), the accuracy does not. Use the badge or the face.
* The camera works on the guard's computer itself (`http://localhost:8080`) or on a page opened with https. From another computer over plain http the browser refuses the camera.
* Face and hand templates are biometric personal data. The page asks for a consent tick, stores numbers only (never the picture used), and **Delete the templates** removes them. Check what the law of your country asks before using it.
* The models and the libraries are inside the project (about 25 MB, see section 22): nothing is downloaded and no picture leaves the computer.

---

## 9. Shifts, schedules, holidays, leaves

* **Shift**: name, start, end (an end earlier than the start means it ends the next day), fixed break, grace for arrival and for departure, working days (Sunday = 0 ... Saturday = 6; default Sunday-Thursday), overtime on/off and threshold, colour. A shift used by employees can be deactivated but not deleted.
* **Employee shift**: one default shift per employee.
* **Exceptions and rotations** (*Shifts > Exception for one employee*): another shift, or a day off, for one employee between two dates (up to 90 days), stored per date in `employee_schedule`. A rotation is simply a series of exceptions.
* **Holidays**: one row per date. A multi-day holiday creates one row per day. "Add the fixed national holidays" fills January 1, Yennayer (January 12), May 1, July 5 and November 1 for a year. **Religious holidays move every year: add them by hand once announced.**
* **Leaves**: types annual, sick, unpaid, maternity, other. An approved leave turns missing punches into *leave* instead of *absent*. HR records them directly, or employees ask for them on the portal (next section).

Saving any of these recalculates the affected days (the last 35-60 days for shifts and holidays).

---

## 10. Employee portal and leave requests

Employees get their own space at `/me` (for example `http://192.168.1.10:8080/me`). They sign in with **the employee number and the PIN they already use on the clock page**: nothing new to create or remember.

### 10.1 What an employee sees

| Page | Content |
|---|---|
| **Home** | Today (status, shift, punches), annual leave balance with a progress bar, the next approved leave, requests waiting for an answer, the month at a glance (present, absent, late, overtime), the last paid salary with its statement |
| **My attendance** | Any past month, day by day: status, arrival, departure, worked time, late, overtime, with the totals. A reminder that HR can correct a day |
| **My leaves** | Balance, a form to ask for a leave, and the list of all his requests with their status and the answer of HR; waiting requests can be withdrawn |
| **My payments** | Months recorded as paid (amount, date, method) with the printable statement of each; unpaid months show as due / overdue |
| **My PIN** | Change the PIN (the current PIN is required); the new one also applies to the clock page |

Only the signed-in employee's data is ever read: every query is filtered by the employee stored in the session. The few addresses that carry an id (a statement, withdrawing a request) check that the record belongs to the employee, so changing the number in the address shows nothing and changes nothing (tested).

### 10.2 Signing in

* Same lock rules as the clock page: five wrong PINs lock that employee number for 15 minutes, twenty from one address lock the address; an unknown number and a wrong PIN give the same message.
* The employee session is **separate from the back office**: being signed in as an administrator does not open the portal and the reverse. It ends after 30 minutes without a click.
* An employee without a PIN cannot sign in: HR sets one on the employee's page.
* In *Settings > Employee portal*: switch the portal on or off, and limit it to some networks (same format as for the clock page; empty = everywhere, the computer running the platform is always allowed). If employees should not reach their salary statements from outside the company, limit it to the company network.

### 10.3 Leave requests, step by step

```
employee asks            HR answers                 effect
-----------------        ------------------------   ----------------------------------------
status: waiting   --->   Approve  -> approved  --->  attendance recalculated: leave, not absence
                  --->   Reject   -> rejected  --->  nothing changes; the employee reads the reason
                  --->   (employee withdraws)  --->  the request disappears
```

1. The employee chooses a type, the first and last day and an optional note. The request is **waiting** and changes nothing yet.
2. Checks made by the server: type is one of the five; valid dates; end not before start; at most **120 days**; not more than **30 days in the past** (a sick leave can be declared afterwards; older ones go through HR); not more than 400 days ahead; **no overlap** with another waiting or approved leave of the same employee.
3. HR is told: a red chip on the dashboard, a numbered badge on *Leaves* in the menu, and a highlighted block at the top of the *Leaves* page.
4. For each request HR sees employee, type, dates, number of days and the note; for annual leave also the **balance left** and an **"Over the balance"** warning when the request is longer than what remains (HR may still approve).
5. **Approve** (one click) or **Reject** (a reason is required: the employee reads it). Approving re-checks that no other approved leave was recorded on those days in the meantime, then recalculates the attendance of those days.
6. The employee sees the answer on the same page. There is no e-mail or message: the dashboard and the portal are the notification.
7. HR can still **record a leave directly** (approved at once). It is refused if it overlaps a waiting or approved leave. HR can delete a leave in any state; deleting an approved one recalculates attendance again.

### 10.4 The annual leave balance

* Yearly allowance in *Settings* (default **30**, counted in **calendar days**).
* Used = approved leaves of type *annual* inside the calendar year. A leave that crosses New Year is split: each year counts only its own days (26 December to 5 January uses 6 days of one year and 5 of the next). Waiting requests are shown separately and are not subtracted until approved.
* Other types (sick, unpaid, maternity, other) do not use the annual allowance.
* The balance can become negative if HR approves more than the allowance; it is shown in red.

### 10.5 Upgrading an existing installation

New versions change the database structure when needed. `database/schema.sql` always describes the latest structure (fresh installs get it directly). An older database is brought up to date by `app/Services/Migrator.php` on the first request after the update (any page, a terminal call or a `bin/` script): it checks `schema_version`, applies each missing step under a database lock, and every step checks before changing, so it is safe to run twice. Existing data is kept (tested by downgrading a database and loading a page). **Make a backup before updating anyway** (`php bin\backup.php`).

---

### 10.1 Opening an employee's access: the message (WhatsApp / SMS)

*Employees > Access of employees* (or the button **Send access by WhatsApp / SMS** on an employee's page; a **new employee created without a PIN gets it automatically** and the message opens straight away):

1. The platform makes a **random 6-digit PIN** (never 111111, 123456...), stores it hashed and marks it temporary.
2. It writes the message in **the language you pick (Arabic, French or English)**: greeting, the **link** (`<network address>/me/login?c=<number>`: the employee number is already typed), the employee number and the PIN, and the warning not to share it.
3. **Send on WhatsApp** opens WhatsApp (`wa.me`) with the message already written for the employee's number: you only press send. **Send by SMS** opens the SMS application on a phone. **Copy** is always there. Local numbers are converted with the country code of *Settings* (`0550 12 34 56` becomes `+213 550 12 34 56`); a number that cannot be right is flagged in the list.
4. The PIN is shown **once**, only in the session of the person who made it (15 minutes), then forgotten; the platform cannot show it again (make a new one).
5. At the **first sign-in the employee must choose a PIN of their own** (6 to 8 digits, different from the temporary one) before anything else opens; a temporary PIN that is not used within **7 days stops working** (portal and web clock) and HR makes a new one. A PIN reset by HR also ends the sessions the employee already had open.
6. If the address in the message is `localhost` (a phone cannot open it) the page warns and tells where to set the address; the desktop application sets it by itself.

WhatsApp and SMS are sent from the HR person's own phone or WhatsApp Web (click-to-chat): no service, no cost, no key to protect. The platform never sends a message by itself.

---

## 11. Salary payment tracking

This is **tracking, not payroll**: no tax, no social-security calculation, no legal template. It answers "who has been paid this month, how much, when, by whom" and prints a statement.

**Lifecycle**

1. In *Settings* you choose the **pay day** (day of the month, `0` = last day) and the **first month to follow** (default: the month of installation, so history does not flood the list; choose an earlier month to add past months).
2. For every active employee with a salary above zero, the line `(employee, month)` is **created when the pay day of that month has arrived** (checked when the dashboard or the payroll page opens, and by the worker). The salary of the employee at that moment is copied into the line; later salary changes do not alter existing lines. An employee hired in a month starts at that month; an employee with an end date stops after that month.
3. Open the line, adjust **additions** (bonus, overtime...) and **deductions** (advance, absence...) if needed. The dialog also shows, for information only, the month's absences, lateness and overtime from attendance. *Save amounts only* keeps the line unpaid.
4. **Mark paid**: choose method (cash, bank transfer, CCP, other), date (not in the future) and note. The line is closed and gets a statement number `BP-YYYY-NNNN` (sequence kept in the database, assigned inside a transaction).
5. **Print the statement** (one, or all paid lines of the month): company name, number, employee details, amounts, method, date, user who paid, signature boxes. Print styles are built in.
6. Lines unpaid after the pay day show as *overdue* and on the dashboard. An administrator can **reopen** a paid line to correct it: its number is cancelled and a new one is issued on the next payment; both actions are in the activity log.

---

## 12. Reports

*Reports* shows one row per employee and one column per day of the month with codes: `P` present, `L` present but late, `A` absent, `V` leave, `H` holiday, `I` missing punch, `-` day off; weekends shaded. Totals per employee: days present, absent, days late, late minutes, overtime minutes, worked hours. Filter by department, move month by month, print.

**Export (Excel)** gives a real `.xlsx` workbook (day codes as text, totals as numbers, header frozen, filter on, right to left in Arabic); **CSV** is still offered next to it: UTF-8 with a byte-order mark and `;` as separator, which is what Excel expects in French and Arabic settings, with cells that start with `=`, `+`, `-`, `@` prefixed so a name can never run as a formula.

---

## 13. Roles and permissions

| | Administrator | HR |
|---|:-:|:-:|
| Dashboard, attendance, punches, employees, shifts, leaves (**approve / reject requests**, record, delete), holidays, devices (add / edit / approve / import), salary payments, reports, entrance screen, own account | yes | yes |
| Settings, users, activity log | yes | no (403) |
| Delete a punch, remove a device, reopen a paid line | yes | no |
| Recalculate replacing days edited by hand | yes | no |

A third role, **Entrance guard**, opens only `/gate` (the entrance camera page) and can sign out: every other address redirects it to the gate and every other action answers 403. The last active administrator cannot be deactivated or demoted. **Employees** are not users of the back office: they use the clock page and their own portal (`/me`), which only ever shows their own data.

---

## 14. Settings reference

Stored in the `settings` table (key / value). Changed in *Settings*; the defaults below apply when a key is missing.

| Key | Default | Meaning |
|---|---|---|
| `company_name` | My Company | Shown in the menu, titles, statements |
| `default_lang` | ar | Language for people with no choice yet |
| `timezone` | Africa/Algiers | Time zone of every time shown and stored |
| `currency` | DZD | Printed after amounts |
| `pay_day` | 28 | Day of the month salary lines appear; 0 = last day |
| `payroll_start` | month of install | First month that gets salary lines |
| `statement_seq` | 0 | Last statement number issued |
| `dedupe_minutes` | 5 | Punches closer than this count once |
| `window_before` / `window_after` | 180 / 360 | Minutes around a shift that still belong to its day |
| `clock_enabled` | 1 | Web clock page on/off |
| `clock_require_qr` | 0 | Require the rotating QR code |
| `clock_allowed_nets` | empty | Allowed networks, one per line; empty = everywhere |
| `public_url` | empty | Address phones use, put in the QR code (else the computer's network address is guessed) |
| `clock_geo_enabled`, `clock_lat`, `clock_lng`, `clock_radius` | 0, -, -, 150 | GPS circle (metres) |
| `clock_require_selfie` | 0 | Selfie at each punch |
| `portal_enabled` | 1 | Employee portal on/off |
| `portal_allowed_nets` | empty | Networks allowed for the portal, one per line; empty = everywhere |
| `annual_leave_days` | 30 | Yearly allowance of annual leave, in calendar days |
| `auto_approve_devices` | 0 | Approve terminals of the local network by themselves (off: you approve each new terminal in *Devices* with one click) |
| `phone_country` | 213 | Country code put in front of local phone numbers (0550 12 34 56 becomes +213 550 12 34 56) for WhatsApp and SMS |
| `gate_enabled`, `gate_qr`, `gate_face` | 1, 1, 1 | Entrance camera page; QR badge; face recognition |
| `gate_hand` | 0 | Hand recognition (experimental, not recommended) |
| `gate_liveness` | 1 | Proof of life: 0 none, 1 one head turn to a random side (hand: close and open), 2 a turn to each side |
| `gate_speak`, `gate_photo` | 1, 1 | Say the result aloud; keep the photo of every try |
| `gate_face_distance` | 0.50 | Largest face distance still accepted (0.30 strict, 0.60 permissive) |
| `gate_hand_distance` | 0.035 | Same for the hand (not shown in Settings) |
| `company_logo`, `badge_color`, `badge_note` | -, #5b45f0, - | Logo file (in `storage/logo/`), main colour and back-side text of the badges |
| `last_recalc` | 0 | Internal: throttles the automatic recalculation |
| `schema_version` | 1 | Internal |

---

## 15. Data model

`database/schema.sql`, InnoDB, utf8mb4. Foreign keys protect history: employees are deactivated, never deleted; salary lines cannot be orphaned.

| Table | Holds |
|---|---|
| `settings` | Key / value settings |
| `users`, `login_attempts` | Administrators and HR; failed sign-ins and failed web-clock PINs (for the locks) |
| `departments`, `shifts`, `employees` | The people and their time rules; `employees.code` is the device user number and is unique |
| `employee_schedule` | Per-date exception: another shift, or `NULL` = day off |
| `holidays`, `leaves` | Public holidays; leaves with type, period, status (`pending` / `approved` / `rejected`), who decided and when, the reason of a refusal, and whether the employee asked for it (`requested_by_employee`). Only `approved` rows affect attendance |
| `employee_suspensions` | Periods an employee was suspended (start, end or `NULL` = still), so those days count as leave, not absence. `employees.status` is `active` / `suspended` / `inactive`, with `status_note` and `status_until` |
| `biometrics`, `gate_log` | Face / hand templates (numbers only: 128 for a face, 24 proportions for a hand, deleted with the employee's consent withdrawal or with the employee; `live` = recorded with the proof of life); every try at the entrance camera with its result, distance, photo and whether the proof was passed |
| `devices`, `device_users` | Terminals (serial unique, approval, last seen, stamp) and the people each one reported |
| `punches` | **Raw facts**: employee (or `NULL`), device user number, time, device (`0` = web / manual / file), direction, method, JSON details, who created it. Unique key `(device_id, device_user_id, punched_at)` makes every import idempotent |
| `attendance_days` | **Derived**: one row per employee and day: status, first in, last out, punch count, scheduled / worked / late / early / overtime minutes, anomaly flags, `manual`, note. Primary key `(employee_id, work_date)` |
| `payments` | One row per employee and month: amounts, due date, status, paid at / by / method, statement number. Unique `(employee_id, period)` |
| `saved_views` | Filters a person saved on a list: page, name and query string (one set per person) |
| `notifications` | The inbox: kind, level, a `dedupe` key (each thing is told once), JSON numbers, link. `users.notif_seen_id` is the last one a person has seen |
| `audit_log` | Who did what, to which record, with details and address |

---

## 16. Code tour

```
public/                   the only folder the web server shows
  index.php               front controller (headers, language, routing, error page)
  assets/css/app.css      one stylesheet: light, dark, LTR, RTL (logical properties), phone, print
  assets/js/              app.js (dialogs, live dashboard), tables.js (list toolbar and export), extras.js (bell, menus), calendar.js, clock.js, kiosk.js, payroll.js, theme.js
  assets/vendor/qrcode.js QR generator (MIT), drawn in the browser, works offline
app/
  bootstrap.php           autoloader, helpers, time zone
  routes.php              every route with its role
  Core/                   Config, Db (PDO), Settings, I18n, Auth (staff), EmployeeAuth (portal), Csrf, Router, View, Audit, helpers, ui
  Controllers/            one class per area (Employee, Attendance, Leave, Payroll, Device, Clock, Portal, Iclock, ...), plus Views (saved filters), Export (xlsx / PDF), Notification
  Services/               AttendanceCalculator (pure), AttendanceService, PunchService, ClockService, PayrollService, LeaveService, NotificationService, XlsxWriter (Excel files by hand), Migrator, Installer
  Devices/                Adms (push protocol), CsvImporter
views/                    PHP templates (escaped with e()), layouts (back office, plain pages, employee portal), partials (icon sprite, language switch), portal/
lang/                     ar.php, fr.php, en.php (flat key => text)
database/schema.sql       whole schema
bin/                      install, worker, recalc, backup, check-lang
tests/                    calc_test.php, parse_test.php, leave_test.php, gate_test.php, xlsx_test.php, adms_test.sh
config/config.php         written by the installer (never committed)
storage/                  logs, backups, selfies (never served)
```

**Conventions**

* No inline JavaScript (the Content-Security-Policy forbids it): pages are driven by `data-` attributes read by `app.js`. A button with `data-dialog="id"` opens `<dialog id>` and fills its fields from `data-fill='{"name":"value"}'`.
* Every value shown goes through `e()`. Every query is prepared. Every POST form has `csrf_field()`.
* Redirect after POST; messages through `flash()`.

**Adding a language:** copy `lang/en.php` to `lang/xx.php`, translate the values, add the code to `I18n::LANGS`; `php bin\check-lang.php` verifies the keys and placeholders match.

**Adding a device brand:** a class in `app/Devices/` that turns the brand's data into rows `['code', 'ts', 'method', 'direction']` and hands them to `PunchService::recordMany($rows, $deviceId)`. Everything after that (matching, de-duplication, recalculation, alerts) already exists.

---

## 17. Security

* **Passwords and PINs** hashed with `password_hash`; rehashed when the algorithm improves; unknown user and wrong password take the same time. New PINs are 6 to 8 digits; PINs made by the platform are random and temporary.
* **Sessions**: HttpOnly, SameSite=Lax, `Secure` over https, strict session ids (`use_strict_mode`), id regenerated at sign-in, 8-hour idle timeout (30 minutes for employees). An employee session ends when the PIN changes. Terminals get no session at all.
* **Guessing limits** (`Throttle`): per account and per address, the attempt is recorded before it is tested, an attempt over the limit is refused without testing the password, the key is the person (employee id or user name, not the typed text), and a success clears only that person's tries, never the address's. Staff: 8 per account and 20 per address in 15 minutes; clock page and portal: 5 per employee and 20 per address.
* **CSRF**: a token in every form and in the fetch header of the clock and entrance pages; checked on every POST except the terminal endpoints (which have no browser).
* **SQL**: prepared statements everywhere (emulation off); the few interpolated values are integer casts, fixed columns or quoted whitelist values.
* **XSS**: all output escaped; strict Content-Security-Policy `script-src 'self' 'wasm-unsafe-eval'` (no inline scripts; the extra word is needed by the hand model), `frame-ancestors 'none'`, `X-Content-Type-Options`, `Referrer-Policy`, camera and geolocation allowed only for the site itself; `Cache-Control: no-store` on every page (nothing with names or salaries stays in the browser after sign-out); HSTS when served over https.
* **Open redirects** refused (`next` and `back` must be a path inside the site). The address used in links comes from a setting, from the desktop launcher or, failing both, from the address the signed-in staff member used; it is never shown to anonymous visitors.
* **Uploads**: the logo is checked with `getimagesize` (PNG, JPG or WebP only, never SVG), 400 KB, 2500 px, stored under a random name and served with its own fixed content type; selfies and entrance photos are validated as JPEG and served only through authenticated routes that read the file name from the database.
* **Files**: the web server shows `public/` only; private folders also deny access by `.htaccess`.
* **Setup page**: before the first run it creates the administrator, so it only opens from the computer itself (loopback or the computer's own address), not from the network.
* **Terminals** (`/iclock`): a new terminal is **not approved by itself** (option off by default); unapproved devices get `403`; registration is capped; at most 1 MB and 5000 lines per request; lines older than 62 days are dropped (no forged history, no huge recalculation); punches of suspended or former employees are not stored; the recalculation never goes back more than 800 days.
* **Entrance camera**: the guard account can only open `/gate`; the answer carries no match distance (nothing to climb on when guessing a face template) and no private HR note; a brake refuses a session after 40 failures in 5 minutes; every try is logged with its photo; templates are numbers only and can never be read back through the platform.
* **Secrets**: `config/config.php` holds a random 256-bit secret for QR codes and badges; a config without a proper secret gets one generated and kept in the settings (never an empty key). QR badges are HMAC-signed with the employee id and a version, so a printed badge can be cancelled.
* **Accountability**: the activity log records sign-ins, employee, status, access, badge, biometric, shift, leave, holiday, device, settings and user changes, manual punches and deletions, day edits, imports, payments, reopenings, exports.

**Independent review (11 Nov)**: the code was read from scratch by a reviewer with no knowledge of how it was built, looking for exploitable weaknesses (authorization of every route, SQL, XSS, files, sessions, redirects, terminals, punching logic, secrets, denial of service). It found **no SQL injection and no XSS** and confirmed the route and CSRF coverage. The real weaknesses it found were fixed: forging punches through `/iclock`, the giant recalculation a forged old date could trigger, lockouts that could be raced, alternated with a success or bypassed by writing the number "07", the entrance endpoint returning the match distance, the setup page open to the network, a possible empty signing key, punches of suspended employees from terminals, a private HR note on the entrance screen, a QR token valid too long, no session needed by terminals, an `innerHTML` use, no `no-store`. Almost all of it is covered by browser and script tests (`/clock`, `/login`, `/iclock`, `/gate`, headers, access messages); the setup-page restriction and the missing-key fallback were checked by running them.

**What stays true, and what to do about it**

* The platform is served over plain **http** on the company network: a person who can listen on that network (shared Wi-Fi) can read PINs and session cookies. Put the computer on a **private network or a separate Wi-Fi**, not the guests' one. For phones that need GPS or selfie, or for any network you do not trust, put https in front (Apache with a certificate).
* A terminal is recognised by its **serial number**, which is not secret (it is printed on the device). Keep automatic approval **off** and approve each terminal yourself; a stranger on the network who knows an approved serial could still send punches for people who are active. Isolating terminals on their own network (VLAN) solves it.
* The face has a **proof of life** (head turns, section 8b): a photo does not pass, but a prepared video or a quick swap of several photos of the victim could. The guard standing there and the photo kept with every try are the rest of the protection. The guard account is a trusted account: keep its password private.
* **Export, saved filters, notifications** (checked in section 19): `/export` is a POST with the CSRF token, for admin and HR only, reads nothing from the database (it only formats what the page sends), refuses more than 5 000 rows or 40 columns, stores text that looks like a formula as text, and prints PDFs by starting the installed Edge / Chrome with fixed arguments (nothing a person types ever becomes an argument; the title only appears, escaped, inside a page that has a CSP forbidding scripts and the network). Saved filters lead only to five fixed pages and are rebuilt from clean name=value pairs. Notifications are for admin and HR (403 for the guard) and show only counts and names the person could already see. The one weak spot: a person with HR rights can ask for many PDFs in a row, and each takes 2 to 5 seconds of the single-threaded built-in server (Apache has no such limit).
* A person who knows an employee number can make 5 wrong PIN tries and so lock that employee for 15 minutes (the price of lockouts); it is logged.
* `/lang` changes the language with a plain link (a harmless state change); there is no way to make it do anything else.
* Keep `config/config.php` private, back up (next section), give the computer a fixed address, and never expose the port to the Internet.

---

## 18. Background jobs and backups

The platform does the periodic work itself whenever someone opens the dashboard or the payroll page. A worker makes sure it also happens when nobody does.

| Command | What it does |
|---|---|
| `php bin\worker.php` | Runs forever: every minute creates salary lines that became due and recalculates today and yesterday. `start.bat` launches it. |
| `php bin\worker.php --once` | One pass, for the Windows Task Scheduler (every minute) when you use Apache instead of `start.bat`. |
| `php bin\recalc.php --from=2026-10-01 --to=2026-10-31 [--force]` | Recalculates a period from the punches. `--force` also replaces hand-edited days. |
| `php bin\backup.php [--keep=30]` | Dumps the whole database to `storage\backups\attendance-YYYYMMDD-HHMM.sql`, keeps the last 30. Uses `mysqldump` of XAMPP (or the `MYSQLDUMP` environment variable). The password is passed through the environment, never on the command line. |

**Task Scheduler** (program `C:\xampp\php\php.exe`, start in `C:\work\working`): `bin\worker.php --once` every minute; `bin\backup.php` every night. **Copy `storage\backups` to a USB key or another computer regularly:** a backup on the same disk does not survive a dead disk. Restoring was tested: create an empty database and import the `.sql` file.

---

## 19. Tests

```
php tests\calc_test.php        50 checks: every attendance rule (no database)
php tests\parse_test.php       34 checks: terminal lines, import files, networks, GPS distance
php tests\leave_test.php       11 checks: leave day counting and the split of a leave across two years
php tests\gate_test.php         23 checks: who the entrance camera names (faces, hands, look-alikes, strangers, what a browser may send)
php tests\xlsx_test.php         13 checks: the Excel writer (zip with CRC, XML, real dates / times / numbers, no formula from text, right to left)
php bin\check-lang.php         the three languages have the same keys and placeholders, and every key used in the code exists
bash tests/adms_test.sh        25 checks: a simulated terminal talks to a running copy of the platform
```

`adms_test.sh` needs a running copy (for example `php -S 127.0.0.1:8099 -t public public\index.php`) and a demo installation: `bash tests/adms_test.sh http://127.0.0.1:8099 <database>`.

Beyond these, the platform was exercised in a real browser (Chrome, Playwright) on a throw-away database: the setup wizard with its error cases, every page in three languages, roles and 403s, the clock rules (QR, GPS, selfie, lockouts), file import, leaves, holidays, manual punches, day edits, salary payment and statements, CSV export, CSRF, the activity log, Apache under a sub-folder, and no horizontal overflow on a 390 px phone for any page in any language. The employee portal got its own run (85 checks): sign-in and lockout, requesting / withdrawing / approving / rejecting leave and its effect on attendance, balance across two years, "cannot touch somebody else's statement or request", PIN change, switching the portal off, network limit, audit entries, and the three languages on a phone. The upgrade of an older database (`Migrator`) was tested by downgrading a database and loading a page, twice. Those browser scripts are not part of the repository.

The entrance camera was tested in Chrome with a **fake webcam** (Chrome plays a video file as the camera): photos of three people were enrolled through the real enrolment page (5 samples each, refusal without the consent tick, refusal of a face already enrolled under another name), then the guard's page was left running on a looped video showing people arriving: a new photo of each person (recognised), a stranger (not recognised), a printed-badge QR code (recorded), a QR code that is not a badge (ignored), the same person twice ("already recorded"). Checked: the page wakes up on movement, the right rows in the log and the right punches (method `face` / `card`), the right recorded sentence in Arabic and in English, the guard's limits (403 / redirect on every other page, 419 without the token), the upgrade of an older database, the layout on a tablet, a phone, in dark mode and in Arabic. On 37 photos of 13 people (celebrity photos at different ages and lights, a much harder case than one camera at one door) the face distances were: same person 0.24 to 0.57, two different people at least 0.68, so the default limit 0.50 accepted no wrong person in 597 different-person pairs. Suspensions and badges were checked the same way (34 checks): the three status buttons, a past end date refused, the automatic end of a suspension, the refusal on the web clock, the portal and the entrance camera (by badge and by face, with the red screen and the recorded sentence), a cancelled badge, the dashboard warning, the PDF page sizes, Arabic right-to-left cards. The proof of life was checked end to end with the fake webcam (about 25 checks), the registration checklist and the server side of the proof without a camera (19 checks), and the lists and calendars in Chrome (about 35 checks: search, sort, density, export, date and month pickers, dialogs, quick ranges, the year calendar, Arabic, phone). The security fixes, the access messages, the temporary PIN and the A4 sheets were checked in the same way (about 60 browser checks, plus the 25 checks of `adms_test.sh`, which now also proves that a stranger's terminal is refused by default). The status buttons, saved filters, Excel / PDF export and notifications were checked in Chrome on a throw-away database (about 70 checks): every number against the rows after pressing its button and against the database, saving / applying / deleting filters, a hostile query string, another person's filters, a missing token (419), the Excel file opened with an independent reader (header, freeze, filter, number formats, right to left, Arabic file name), the PDF opened and drawn with an independent reader (page size, text, several pages with the header repeated, Arabic), the export refusals (bad data, 5 001 rows, unknown format, signed-out), the bell and its toast on a new event, the desktop notification (with the permission granted, the browser's `Notification` replaced by a recorder), the guard refused, another manager's own unread number, the upgrade of a version 6 database, and the phone layout. What could **not** be checked: the spoken sentences were never listened to (only that the right file is played), a real webcam in a real doorway, and hand recognition on many real hands.

---

## 20. Troubleshooting

| Problem | Likely cause and fix |
|---|---|
| Wizard says it cannot connect | MySQL is not started in XAMPP, or the user / password is wrong. |
| Wizard says an extension is missing | Enable `pdo_mysql` / `mbstring` / `openssl` in `C:\xampp\php\php.ini`, restart. |
| A page says "Something went wrong" | See `storage\logs\php-error.log`. |
| Terminal does not appear in *Devices* | Same network? IP and port right? Firewall allows the port? Open `http://<computer>:<port>/iclock/getrequest?SN=TEST` in a browser from another machine: it must answer `OK`. |
| Terminal appears but "Waiting for approval" | Click *Approve* (or enable automatic approval in Settings). Its records are kept by the terminal until then. |
| Punches arrive but show "No employee" | The employee number differs from the terminal's number. Create the employee with that number: punches link automatically. |
| Everyone is "absent" or nothing is late | The employee has no shift, or the shift's working days do not include that day. |
| Wrong times | The terminal's own clock is wrong (it is trusted as is), or the platform's time zone setting is wrong. |
| Phones cannot open the clock page | Use the computer's network address (not `localhost`), allow the port in the firewall, same Wi-Fi. |
| GPS / selfie always fail | Phones require https for them. Turn them off, or install a certificate. |
| QR code leads to `localhost` | Fill *Address employees open* in Settings. |
| Locked out after wrong passwords | Wait 15 minutes. |
| An employee cannot sign in to the portal | No PIN set on his page, wrong number, locked for 15 minutes after five wrong PINs, portal switched off or limited to other networks in Settings. |
| Leave request refused | The message says why: overlapping another leave or request, more than 30 days in the past, longer than 120 days, or invalid dates. |
| Leave approved but the day still shows absent | Press *Recalculate* on the Attendance page for that period; check that the leave covers a working day of his shift. |
| A request does not appear for HR | HR sees waiting requests at the top of *Leaves* and as a badge in the menu; they disappear from there once answered. |
| Salary lines missing for a month | Check *First month to follow* and the pay day in Settings; lines appear only once the pay day has arrived. |
| A day is stuck with wrong values | It was edited by hand: *Attendance > Recalculate* with "replace days edited by hand" (administrator). |

---

## 21. Limits and roadmap

**Not built (by decision or for lack of a device to test with)**

* Real terminal validation of the push protocol; ZK network pull; Hikvision, Dahua, Suprema, Anviz adapters.
* Other employee requests through the portal (for example "I forgot to punch": today the employee tells HR, who adds the punch by hand), attaching a document (medical certificate) to a leave request.
* Designed PDF reports with charts (the lists export to PDF and the monthly sheet to Excel, but there is no pay slip or summary report with graphs).
* Payroll calculation (tax, social security): by design the salary part only tracks payments.
* Multi-company in one installation (by design each company has its own copy).
* Notifications by e-mail / WhatsApp / push to a closed phone (the bell and the desktop notification only work while the platform is open in a browser). A PDF cannot be made on a computer with neither Edge nor Chrome.

**Known behaviours to be aware of**

* A day's window can overlap the next one if two consecutive shifts are very close; a punch may then count for both days.
* Lunch punches are not used to compute the break: the shift's fixed break is deducted.
* The terminal's clock is trusted.
* The built-in server of `start.bat` handles one request at a time: fine for 10-50 people, use Apache beyond that.
* Leave days are calendar days (as is usual for the annual allowance in Algeria); the platform does not subtract weekends or holidays from a leave's length.
* The portal uses the same PIN as the clock page, so a PIN that is easy to guess is a risk for both: the lockouts limit guessing, but ask employees to choose their own PIN (*My PIN*).

---

## 22. Third-party code

* **qrcode-generator** by Kazuhiko Arase, MIT licence, in `public/assets/vendor/qrcode.js`. See [THIRD_PARTY.md](THIRD_PARTY.md).
* **jsQR** (Apache-2.0), **face-api / TensorFlow.js with three small models** (MIT / Apache-2.0) and **MediaPipe Tasks Vision with its hand model** (Apache-2.0) for the entrance camera, about 25 MB under `public/assets/vendor/`. The spoken sentences in `public/assets/audio/` were generated with neural text-to-speech voices (Algerian Arabic, French, English) from an online service; replace them with your own recordings if you want your own voice or need to be sure about the licence of the sound files.

Everything else is written for this project. No licence has been chosen for the project's own code yet.
