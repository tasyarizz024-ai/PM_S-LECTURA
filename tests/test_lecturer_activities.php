<?php

require_once __DIR__ . '/../includes/lecturer_activities.php';

function assertLecturerActivity(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
}

$validActivity = [
    'kategori' => 'penelitian',
    'judul' => 'Rapat koordinasi penelitian',
    'tanggal' => '2026-12-10',
    'jam_mulai' => '09:00',
    'jam_selesai' => '10:30',
    'catatan_internal' => 'Catatan dosen',
];
assertLecturerActivity(validate_lecturer_activity($validActivity) === [], 'A valid one-date activity should pass validation.');

$invalidTime = $validActivity;
$invalidTime['jam_selesai'] = '09:00';
assertLecturerActivity(isset(validate_lecturer_activity($invalidTime)['jam_selesai']), 'An activity must have a positive time range.');

$invalidDate = $validActivity;
$invalidDate['tanggal'] = '2026-02-30';
assertLecturerActivity(isset(validate_lecturer_activity($invalidDate)['tanggal']), 'Impossible calendar dates must be rejected.');

$invalidCategory = $validActivity;
$invalidCategory['kategori'] = 'liburan';
assertLecturerActivity(isset(validate_lecturer_activity($invalidCategory)['kategori']), 'Unlisted activity categories must be rejected.');

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE kegiatan_dosen (id INTEGER PRIMARY KEY AUTOINCREMENT, id_dosen INTEGER, kategori TEXT, judul TEXT, tanggal TEXT, jam_mulai TEXT, jam_selesai TEXT, catatan_internal TEXT)');
$insert = $pdo->prepare('INSERT INTO kegiatan_dosen (id_dosen, kategori, judul, tanggal, jam_mulai, jam_selesai, catatan_internal) VALUES (?, ?, ?, ?, ?, ?, ?)');
$insert->execute([3, 'rapat', 'Rapat jurusan', '2026-12-10', '09:00', '10:00', 'Rahasia']);
$insert->execute([4, 'dinas', 'Dinas luar', '2026-12-11', '08:00', '12:00', 'Catatan lain']);

$ownerActivity = lecturer_activity_for_owner($pdo, 1, 3);
assertLecturerActivity($ownerActivity !== null, 'A lecturer should be able to retrieve their own activity.');
assertLecturerActivity(lecturer_activity_for_owner($pdo, 1, 4) === null, 'A lecturer must not retrieve another lecturer activity for editing.');
$publicActivities = lecturer_public_activities($pdo, 3);
assertLecturerActivity(count($publicActivities) === 1, 'Students should receive only the selected lecturer activities.');
assertLecturerActivity(!array_key_exists('catatan_internal', $publicActivities[0]), 'Internal activity notes must not be returned for student display.');

echo "[PASS] Lecturer activity validation, ownership, and public field filtering.\n";