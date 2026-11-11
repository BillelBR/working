<?php
declare(strict_types=1);

use App\Controllers\AccessController;
use App\Controllers\AttendanceController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\ClockController;
use App\Controllers\DashboardController;
use App\Controllers\DeviceController;
use App\Controllers\EmployeeController;
use App\Controllers\GateController;
use App\Controllers\HolidayController;
use App\Controllers\IclockController;
use App\Controllers\InstallController;
use App\Controllers\LeaveController;
use App\Controllers\PayrollController;
use App\Controllers\PortalController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\ViewsController;
use App\Controllers\NotificationController;
use App\Controllers\ExportController;
use App\Controllers\ShiftController;
use App\Core\Router;

return static function (Router $r): void {
    $any = ['auth' => false];
    $admin = ['roles' => ['admin']];

    // setup, sign-in, language
    $r->get('/install', [InstallController::class, 'form'], $any);
    $r->post('/install', [InstallController::class, 'run'], $any);
    $r->get('/login', [AuthController::class, 'loginForm'], $any);
    $r->post('/login', [AuthController::class, 'login'], $any);
    $r->post('/logout', [AuthController::class, 'logout'], ['guard' => true]);
    $r->get('/lang', [AuthController::class, 'lang'], $any);

    // dashboard
    $r->get('/', [DashboardController::class, 'index']);
    $r->get('/api/live', [DashboardController::class, 'live']);

    // employees
    $r->get('/employees', [EmployeeController::class, 'index']);
    $r->get('/employees/edit', [EmployeeController::class, 'form']);
    $r->get('/employees/view', [EmployeeController::class, 'show']);
    $r->post('/employees/save', [EmployeeController::class, 'save']);
    $r->post('/employees/pin', [EmployeeController::class, 'pin']);
    $r->get('/employees/access', [AccessController::class, 'index']);
    $r->post('/employees/access/send', [AccessController::class, 'send']);
    $r->get('/employees/access/message', [AccessController::class, 'message']);
    $r->post('/employees/status', [EmployeeController::class, 'status']);
    $r->post('/employees/department', [EmployeeController::class, 'department']);

    // entrance camera: the guard's page, enrolment of faces and hands, QR badges
    $gate = ['guard' => true, 'roles' => ['admin', 'hr', 'guard']];
    $r->get('/gate', [GateController::class, 'page'], $gate);
    $r->post('/gate/punch', [GateController::class, 'punch'], $gate);
    $r->get('/gate/log', [GateController::class, 'log'], ['roles' => ['admin', 'hr']]);
    $r->get('/gate/photo', [GateController::class, 'photo'], ['roles' => ['admin', 'hr']]);
    $r->get('/employees/welcome', [GateController::class, 'welcome'], ['roles' => ['admin', 'hr']]);
    $r->get('/employees/biometrics', [GateController::class, 'enrollPage'], ['roles' => ['admin', 'hr']]);
    $r->post('/employees/biometrics/save', [GateController::class, 'enrollSave'], ['roles' => ['admin', 'hr']]);
    $r->post('/employees/biometrics/delete', [GateController::class, 'enrollDelete'], ['roles' => ['admin', 'hr']]);
    $r->get('/employees/badges', [GateController::class, 'badges'], ['roles' => ['admin', 'hr']]);
    $r->post('/employees/badges/printed', [GateController::class, 'badgesPrinted'], ['roles' => ['admin', 'hr']]);
    $r->post('/employees/badge/reissue', [GateController::class, 'reissue'], ['roles' => ['admin', 'hr']]);

    // shifts
    $r->get('/shifts', [ShiftController::class, 'index']);
    $r->post('/shifts/save', [ShiftController::class, 'save']);
    $r->post('/shifts/delete', [ShiftController::class, 'delete']);
    $r->post('/shifts/schedule', [ShiftController::class, 'schedule']);

    // attendance and punches
    $r->get('/attendance', [AttendanceController::class, 'daily']);
    $r->post('/attendance/edit', [AttendanceController::class, 'edit']);
    $r->post('/attendance/recalc', [AttendanceController::class, 'recalc']);
    $r->get('/punches', [AttendanceController::class, 'punches']);
    $r->post('/punches/add', [AttendanceController::class, 'addPunch']);
    $r->post('/punches/delete', [AttendanceController::class, 'deletePunch'], $admin);
    $r->get('/selfie', [AttendanceController::class, 'selfie']);

    // leaves and holidays
    $r->get('/leaves', [LeaveController::class, 'index']);
    $r->post('/leaves/save', [LeaveController::class, 'save']);
    $r->post('/leaves/decide', [LeaveController::class, 'decide']);
    $r->post('/leaves/delete', [LeaveController::class, 'delete']);
    $r->get('/holidays', [HolidayController::class, 'index']);
    $r->post('/holidays/save', [HolidayController::class, 'save']);
    $r->post('/holidays/delete', [HolidayController::class, 'delete']);

    // devices
    $r->get('/devices', [DeviceController::class, 'index']);
    $r->post('/devices/save', [DeviceController::class, 'save']);
    $r->post('/devices/delete', [DeviceController::class, 'delete'], $admin);
    $r->post('/devices/approve', [DeviceController::class, 'approve']);
    $r->post('/devices/import-users', [DeviceController::class, 'importUsers']);
    $r->post('/devices/import-file', [DeviceController::class, 'importFile']);

    // salary payment tracking
    $r->get('/payroll', [PayrollController::class, 'index']);
    $r->post('/payroll/update', [PayrollController::class, 'update']);
    $r->post('/payroll/pay', [PayrollController::class, 'pay']);
    $r->post('/payroll/reopen', [PayrollController::class, 'reopen'], $admin);
    $r->get('/payroll/statement', [PayrollController::class, 'statement']);

    // saved filters, export to Excel / PDF, notifications
    $staff = ['roles' => ['admin', 'hr']];
    $r->post('/views/save', [ViewsController::class, 'save'], $staff);
    $r->post('/views/delete', [ViewsController::class, 'delete'], $staff);
    $r->post('/export', [ExportController::class, 'table'], $staff);
    $r->get('/notifications', [NotificationController::class, 'index'], $staff);
    $r->get('/notifications/poll', [NotificationController::class, 'poll'], $staff);
    $r->post('/notifications/seen', [NotificationController::class, 'seen'], $staff);

    // reports
    $r->get('/reports', [ReportController::class, 'monthly']);
    $r->get('/reports/export', [ReportController::class, 'export']);

    // web clock (public) and the screen with the rotating QR code
    $r->get('/clock', [ClockController::class, 'page'], $any);
    $r->post('/clock', [ClockController::class, 'submit'], $any);
    $r->get('/kiosk', [ClockController::class, 'kiosk']);
    $r->get('/kiosk/token', [ClockController::class, 'token']);

    $r->get('/logo', [SettingsController::class, 'logo'], $any);

    // settings, users, audit
    $r->get('/settings', [SettingsController::class, 'index'], $admin);
    $r->post('/settings/save', [SettingsController::class, 'save'], $admin);
    $r->get('/users', [SettingsController::class, 'users'], $admin);
    $r->post('/users/save', [SettingsController::class, 'saveUser'], $admin);
    $r->get('/account', [SettingsController::class, 'account']);
    $r->post('/account/save', [SettingsController::class, 'saveAccount']);
    $r->get('/audit', [AuditController::class, 'index'], $admin);

    // employee portal: the employee signs in with number + PIN and sees only his own data
    $me = ['portal' => true];
    $r->get('/me/login', [PortalController::class, 'loginForm'], $any);
    $r->post('/me/login', [PortalController::class, 'login'], $any);
    $r->post('/me/logout', [PortalController::class, 'logout'], $me);
    $r->get('/me', [PortalController::class, 'home'], $me);
    $r->get('/me/attendance', [PortalController::class, 'attendance'], $me);
    $r->get('/me/leaves', [PortalController::class, 'leaves'], $me);
    $r->post('/me/leaves/request', [PortalController::class, 'requestLeave'], $me);
    $r->post('/me/leaves/cancel', [PortalController::class, 'cancelLeave'], $me);
    $r->get('/me/payments', [PortalController::class, 'payments'], $me);
    $r->get('/me/statement', [PortalController::class, 'statement'], $me);
    $r->get('/me/pin', [PortalController::class, 'pin'], $me);
    $r->post('/me/pin', [PortalController::class, 'savePin'], $me);

    // terminals that push their punches (ADMS / iClock): no browser, no session, no CSRF
    $dev = ['auth' => false, 'csrf' => false];
    $r->get('/iclock/cdata', [IclockController::class, 'cdata'], $dev);
    $r->post('/iclock/cdata', [IclockController::class, 'cdata'], $dev);
    $r->get('/iclock/getrequest', [IclockController::class, 'getrequest'], $dev);
    $r->post('/iclock/devicecmd', [IclockController::class, 'devicecmd'], $dev);
    $r->get('/iclock/ping', [IclockController::class, 'getrequest'], $dev);
};
