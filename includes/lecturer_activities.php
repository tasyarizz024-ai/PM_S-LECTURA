<?php

function lecturer_activity_categories(): array
{
    return [
        'rapat' => 'Rapat',
        'dinas' => 'Dinas',
        'penelitian' => 'Penelitian',
        'lainnya' => 'Lainnya',
    ];
}

function validate_lecturer_activity(array $input): array
{
    $errors = [];
    $category = trim((string)($input['kategori'] ?? ''));
    $title = trim((string)($input['judul'] ?? ''));
    $date = trim((string)($input['tanggal'] ?? ''));
    $start = trim((string)($input['jam_mulai'] ?? ''));
    $end = trim((string)($input['jam_selesai'] ?? ''));
    $notes = trim((string)($input['catatan_internal'] ?? ''));

    if (!array_key_exists($category, lecturer_activity_categories())) {
        $errors['kategori'][] = 'Pilih kategori kegiatan yang valid.';
    }
    if ($title === '' || mb_strlen($title) > 150) {
        $errors['judul'][] = 'Judul wajib diisi dan maksimal 150 karakter.';
    }
    $dateParts = explode('-', $date);
    if (count($dateParts) !== 3
        || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date)
        || !checkdate((int)($dateParts[1] ?? 0), (int)($dateParts[2] ?? 0), (int)($dateParts[0] ?? 0))) {
        $errors['tanggal'][] = 'Tanggal kegiatan tidak valid.';
    }
    $validStart = preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $start) === 1;
    $validEnd = preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $end) === 1;
    if (!$validStart) {
        $errors['jam_mulai'][] = 'Jam mulai tidak valid.';
    }
    if (!$validEnd) {
        $errors['jam_selesai'][] = 'Jam selesai tidak valid.';
    } elseif ($validStart && $end <= $start) {
        $errors['jam_selesai'][] = 'Jam selesai harus lebih akhir dari jam mulai.';
    }
    if (mb_strlen($notes) > 1000) {
        $errors['catatan_internal'][] = 'Catatan maksimal 1000 karakter.';
    }

    return $errors;
}

function lecturer_activity_for_owner(PDO $pdo, int $activityId, int $lecturerId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, id_dosen, kategori, judul, tanggal, jam_mulai, jam_selesai, catatan_internal
         FROM kegiatan_dosen WHERE id = :id AND id_dosen = :id_dosen LIMIT 1'
    );
    $stmt->execute([':id' => $activityId, ':id_dosen' => $lecturerId]);
    $activity = $stmt->fetch(PDO::FETCH_ASSOC);

    return $activity ?: null;
}

function lecturer_public_activities(PDO $pdo, int $lecturerId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, kategori, judul, tanggal, jam_mulai, jam_selesai
         FROM kegiatan_dosen
         WHERE id_dosen = :id_dosen
         ORDER BY tanggal ASC, jam_mulai ASC'
    );
    $stmt->execute([':id_dosen' => $lecturerId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}