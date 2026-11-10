<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Db;
use App\Core\View;
use App\Devices\CsvImporter;
use App\Services\PunchService;

final class DeviceController
{
    public static function index(): void
    {
        $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
        $ip = gethostbyname((string) gethostname());
        View::render('devices/index', [
            'title' => t('nav.devices'), 'active' => 'devices',
            'devices' => Db::all('SELECT d.*, (SELECT COUNT(*) FROM device_users u WHERE u.device_id = d.id) AS people FROM devices d ORDER BY d.approved ASC, d.name'),
            'serverAddress' => (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : t('devices.your_ip')),
            'serverPort' => $port,
            'newPeople' => Db::all(
                "SELECT u.device_user_id, u.name, d.name AS device FROM device_users u JOIN devices d ON d.id = u.device_id
                  WHERE NOT EXISTS (SELECT 1 FROM employees e WHERE e.code = u.device_user_id) ORDER BY u.device_user_id+0, u.device_user_id LIMIT 200"
            ),
        ]);
    }

    public static function save(): void
    {
        $id = (int) post('id');
        $name = mb_substr(post('name'), 0, 100);
        $ip = post('ip');
        if ($name === '' || ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP))) {
            flash('err', t('devices.err'));
            redirect('devices');
        }
        $protocol = in_array(post('protocol'), ['adms', 'zk', 'csv', 'other'], true) ? post('protocol') : 'other';
        $vals = [$name, mb_substr(post('brand'), 0, 40) ?: null, $protocol, $ip ?: null, ((int) post('port')) ?: null, mb_substr(post('location'), 0, 120) ?: null, post('enabled', '1') === '0' ? 0 : 1];
        if ($id) {
            Db::exec('UPDATE devices SET name=?, brand=?, protocol=?, ip=?, port=?, location=?, enabled=? WHERE id=?', array_merge($vals, [$id]));
        } else {
            $id = Db::insert("INSERT INTO devices (name, brand, protocol, ip, port, location, enabled, approved, created_at) VALUES (?,?,?,?,?,?,?,1,?)", array_merge($vals, [date('Y-m-d H:i:s')]));
        }
        Audit::log('device.save', 'device', $id, ['name' => $name]);
        flash('ok', t('devices.saved'));
        redirect('devices');
    }

    public static function delete(): void
    {
        $id = (int) post('id');
        Db::exec('UPDATE punches SET device_id = 0 WHERE device_id = ?', [$id]);   // the punches stay, they just lose their device name
        Db::exec('DELETE FROM devices WHERE id = ?', [$id]);
        Audit::log('device.delete', 'device', $id);
        flash('ok', t('devices.deleted'));
        redirect('devices');
    }

    public static function approve(): void
    {
        $id = (int) post('id');
        if (post('decision') === 'reject') {
            Db::exec('DELETE FROM devices WHERE id = ? AND approved = 0', [$id]);
            Audit::log('device.reject', 'device', $id);
        } else {
            Db::exec('UPDATE devices SET approved = 1 WHERE id = ?', [$id]);
            Audit::log('device.approve', 'device', $id);
        }
        flash('ok', t('devices.saved'));
        redirect('devices');
    }

    /** Creates employees for the people a device knows about (the device user id becomes the employee code). */
    public static function importUsers(): void
    {
        $shift = (int) Db::val('SELECT id FROM shifts WHERE active = 1 ORDER BY id LIMIT 1') ?: null;
        $now = date('Y-m-d H:i:s');
        $n = 0;
        $rows = Db::all("SELECT DISTINCT u.device_user_id, u.name FROM device_users u WHERE NOT EXISTS (SELECT 1 FROM employees e WHERE e.code = u.device_user_id)");
        foreach ($rows as $u) {
            $parts = preg_split('/\s+/', trim((string) $u['name']), 2) ?: [];
            $first = mb_substr($parts[0] ?? '', 0, 80) ?: '#' . $u['device_user_id'];
            $last = mb_substr($parts[1] ?? '', 0, 80) ?: '-';
            $n += Db::exec(
                "INSERT IGNORE INTO employees (code, first_name, last_name, shift_id, hire_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'active', ?, ?)",
                [$u['device_user_id'], $first, $last, $shift, date('Y-m-d'), $now, $now]
            );
        }
        $linked = PunchService::relink();
        Audit::log('device.import_users', null, null, ['created' => $n, 'punches_linked' => $linked]);
        flash('ok', t('devices.imported_users', ['n' => $n, 'p' => $linked]));
        redirect('devices');
    }

    /** Punches from a file exported by any device or software. */
    public static function importFile(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 8 * 1024 * 1024 || !is_uploaded_file($f['tmp_name'])) {
            flash('err', t('import.err_upload'));
            redirect('devices');
        }
        $res = CsvImporter::parse((string) file_get_contents($f['tmp_name']));
        if ($res['error'] !== '') {
            flash('err', t($res['error']));
            redirect('devices');
        }
        $sum = PunchService::recordMany($res['rows'], 0, 'import');
        Audit::log('punch.import', null, null, ['file' => mb_substr((string) $f['name'], 0, 100)] + $sum);
        flash('ok', t('import.done', ['n' => $sum['inserted'], 'd' => $sum['duplicates'], 'u' => $sum['unmatched'], 's' => $res['skipped'] + $sum['invalid']]));
        redirect('devices');
    }
}
