<?php

require_once __DIR__ . '/schedule_xlsx.php';
require_once __DIR__ . '/helpers.php';

function user_xlsx_headers(string $role): array
{
    if ($role === 'mahasiswa') {
        return ['nama', 'email', 'npm'];
    }
    if ($role === 'dosen') {
        return ['nama', 'email', 'nidn_nip'];
    }
    throw new InvalidArgumentException('Jenis akun tidak valid.');
}

function validate_user_import(PDO $pdo, array $rows, int $prodiId, string $role): array
{
    $errors = [];
    $fieldErrors = [];
    $validRows = [];
    $emailsInFile = [];
    $npmInFile = [];
    $nidnInFile = [];
    if (!in_array($role, ['mahasiswa', 'dosen'], true)) {
        return ['errors' => ['Jenis akun tidak valid.'], 'field_errors' => [], 'rows' => []];
    }

    $stmtProgram = $pdo->prepare("SELECT COUNT(*) FROM program_studi WHERE id = :id");
    $stmtProgram->execute([':id' => $prodiId]);
    if ((int)$stmtProgram->fetchColumn() !== 1) {
        return ['errors' => ['Program studi yang dipilih tidak valid.'], 'field_errors' => [], 'rows' => []];
    }

    $stmtEmail = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
    $stmtNpm = $pdo->prepare(
        "SELECT id FROM users WHERE npm = :user_npm
         UNION SELECT user_id FROM mahasiswa WHERE npm = :student_npm LIMIT 1"
    );
    $stmtNidn = $pdo->prepare("SELECT id FROM dosen WHERE nidn_nip = :nidn LIMIT 1");

    foreach ($rows as $row) {
        $rowNumber = (int)($row['_row_number'] ?? 0);
        $name = trim((string)($row['nama'] ?? ''));
        $email = trim((string)($row['email'] ?? ''));
        $npm = trim((string)($row['npm'] ?? ''));
        $nidn = trim((string)($row['nidn_nip'] ?? ''));
        $rowErrors = [];
        $rowFieldErrors = [];

        if ($name === '' || mb_strlen($name) > 100) {
            $rowErrors[] = 'nama wajib diisi (maksimal 100 karakter)';
            $rowFieldErrors['nama'][] = 'Nama wajib diisi dan maksimal 100 karakter.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $rowErrors[] = 'format email tidak valid';
            $rowFieldErrors['email'][] = 'Format email tidak valid. Contoh: nama@domain.com.';
        } elseif (mb_strlen($email) > 100) {
            $rowErrors[] = 'email melebihi 100 karakter';
            $rowFieldErrors['email'][] = 'Email maksimal 100 karakter.';
        }
        if ($role === 'mahasiswa' && ($npm === '' || !preg_match('/^[0-9]{1,8}$/', $npm))) {
            $rowErrors[] = 'NPM wajib diisi dengan angka (maksimal 8 digit)';
            $rowFieldErrors['npm'][] = 'NPM wajib diisi dengan angka dan maksimal 8 digit.';
        }
        if ($role === 'dosen') {
            if ($nidn !== '' && !preg_match('/^[0-9]{1,18}$/', $nidn)) {
                $rowErrors[] = 'NIDN/NIP hanya boleh berisi angka (maksimal 18 digit)';
                $rowFieldErrors['nidn_nip'][] = 'NIDN/NIP hanya boleh berisi angka dan maksimal 18 digit.';
            }
        }
        $emailKey = mb_strtolower($email);
        if ($email !== '' && isset($emailsInFile[$emailKey])) {
            $rowErrors[] = 'email duplikat di dalam file';
            $rowFieldErrors['email'][] = 'Email duplikat di dalam data yang dikirim.';
        } elseif ($email !== '') {
            $emailsInFile[$emailKey] = true;
            $stmtEmail->execute([':email' => $email]);
            if ($stmtEmail->fetchColumn()) {
                $rowErrors[] = 'email sudah digunakan';
                $rowFieldErrors['email'][] = 'Email sudah digunakan.';
            }
        }

        if ($role === 'mahasiswa' && $npm !== '') {
            $npmKey = mb_strtolower($npm);
            if (isset($npmInFile[$npmKey])) {
                $rowErrors[] = 'NPM duplikat di dalam file';
                $rowFieldErrors['npm'][] = 'NPM duplikat di dalam data yang dikirim.';
            } else {
                $npmInFile[$npmKey] = true;
                $stmtNpm->execute([':user_npm' => $npm, ':student_npm' => $npm]);
                if ($stmtNpm->fetchColumn()) {
                    $rowErrors[] = 'NPM sudah digunakan';
                    $rowFieldErrors['npm'][] = 'NPM sudah digunakan.';
                }
            }
        }

        if ($role === 'dosen' && $nidn !== '') {
            $nidnKey = mb_strtolower($nidn);
            if (isset($nidnInFile[$nidnKey])) {
                $rowErrors[] = 'NIDN/NIP duplikat di dalam file';
                $rowFieldErrors['nidn_nip'][] = 'NIDN/NIP duplikat di dalam data yang dikirim.';
            } else {
                $nidnInFile[$nidnKey] = true;
                $stmtNidn->execute([':nidn' => $nidn]);
                if ($stmtNidn->fetchColumn()) {
                    $rowErrors[] = 'NIDN/NIP sudah digunakan';
                    $rowFieldErrors['nidn_nip'][] = 'NIDN/NIP sudah digunakan.';
                }
            }
        }

        if ($rowErrors) {
            $errors[] = 'Baris ' . $rowNumber . ': ' . implode('; ', $rowErrors) . '.';
            $fieldErrors[$rowNumber] = $rowFieldErrors;
            continue;
        }

        $validRows[] = [
            'peran' => $role,
            'nama' => $name,
            'email' => $email,
            'npm' => $role === 'mahasiswa' ? $npm : null,
            'nidn_nip' => $role === 'dosen' && $nidn !== '' ? $nidn : null,
            'bidang_keahlian' => $role === 'dosen' ? '' : null,
        ];
    }

    if (!$validRows) {
        $errors[] = 'Tidak ada baris akun valid untuk diimpor.';
    }

    return ['errors' => $errors, 'field_errors' => $fieldErrors, 'rows' => $validRows];
}

function insert_user_import(PDO $pdo, array $rows, int $prodiId): array
{
    $credentials = [];
    $stmtUser = $pdo->prepare(
        "INSERT INTO users (nama, email, password_hash, role, npm, must_change_password)
         VALUES (:nama, :email, :password_hash, :role, :npm, 1)"
    );
    $stmtStudent = $pdo->prepare(
        "INSERT INTO mahasiswa (user_id, npm, id_kelas, id_prodi)
         VALUES (:user_id, :npm, NULL, :prodi_id)"
    );
    $stmtLecturer = $pdo->prepare(
        "INSERT INTO dosen (user_id, nidn_nip, id_prodi, bidang_keahlian)
         VALUES (:user_id, :nidn_nip, :prodi_id, :expertise)"
    );
    $stmtStatus = $pdo->prepare(
        "INSERT INTO status_ketersediaan (id_dosen, status, catatan)
         VALUES (:dosen_id, 'Tersedia', 'Siap menerima konsultasi')"
    );

    foreach ($rows as $row) {
        $temporaryPassword = initial_user_password();
        $stmtUser->execute([
            ':nama' => $row['nama'],
            ':email' => $row['email'],
            ':password_hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
            ':role' => $row['peran'],
            ':npm' => $row['npm'],
        ]);
        $userId = (int)$pdo->lastInsertId();

        if ($row['peran'] === 'mahasiswa') {
            $stmtStudent->execute([
                ':user_id' => $userId,
                ':npm' => $row['npm'],
                ':prodi_id' => $prodiId,
            ]);
        } else {
            $stmtLecturer->execute([
                ':user_id' => $userId,
                ':nidn_nip' => $row['nidn_nip'],
                ':prodi_id' => $prodiId,
                ':expertise' => $row['bidang_keahlian'],
            ]);
            $stmtStatus->execute([':dosen_id' => (int)$pdo->lastInsertId()]);
        }

        $credentials[] = [
            'nama' => $row['nama'],
            'email' => $row['email'],
            'peran' => $row['peran'],
            'password' => $temporaryPassword,
        ];
    }

    return $credentials;
}
