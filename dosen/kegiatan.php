<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/lecturer_activities.php';

require_role('dosen');

$pdo = get_db_connection();
$user = current_user();
$stmtDosen = $pdo->prepare('SELECT id FROM dosen WHERE user_id = :user_id LIMIT 1');
$stmtDosen->execute([':user_id' => $user['id']]);
$idDosen = (int)$stmtDosen->fetchColumn();
if ($idDosen <= 0) {
    set_flash('danger', 'Profil dosen tidak ditemukan. Hubungi administrator.');
    redirect(BASE_URL . '/dosen/index.php');
}
$_SESSION['dosen_id'] = $idDosen;

$categories = lecturer_activity_categories();
$errors = [];
$fieldErrors = [];
$formValues = [
    'kategori' => 'rapat',
    'judul' => '',
    'tanggal' => '',
    'jam_mulai' => '',
    'jam_selesai' => '',
    'catatan_internal' => '',
];
$editingId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif ($action === 'delete') {
        $activityId = (int)($_POST['id'] ?? 0);
        $stmtDelete = $pdo->prepare('DELETE FROM kegiatan_dosen WHERE id = :id AND id_dosen = :id_dosen');
        $stmtDelete->execute([':id' => $activityId, ':id_dosen' => $idDosen]);
        if ($stmtDelete->rowCount() === 1) {
            set_flash('success', 'Kegiatan berhasil dihapus.');
        } else {
            set_flash('danger', 'Kegiatan tidak ditemukan atau bukan milik Anda.');
        }
        redirect(BASE_URL . '/dosen/kegiatan.php');
    } elseif (in_array($action, ['create', 'update'], true)) {
        $editingId = $action === 'update' ? (int)($_POST['id'] ?? 0) : 0;
        foreach ($formValues as $field => $defaultValue) {
            $formValues[$field] = trim((string)($_POST[$field] ?? $defaultValue));
        }

        if ($action === 'update' && !lecturer_activity_for_owner($pdo, $editingId, $idDosen)) {
            $errors[] = 'Kegiatan tidak ditemukan atau bukan milik Anda.';
        }
        $fieldErrors = validate_lecturer_activity($formValues);
        if (!$errors && !$fieldErrors) {
            if ($action === 'create') {
                $stmtSave = $pdo->prepare(
                    'INSERT INTO kegiatan_dosen
                        (id_dosen, kategori, judul, tanggal, jam_mulai, jam_selesai, catatan_internal)
                     VALUES
                        (:id_dosen, :kategori, :judul, :tanggal, :jam_mulai, :jam_selesai, :catatan_internal)'
                );
                $stmtSave->execute([
                    ':id_dosen' => $idDosen,
                    ':kategori' => $formValues['kategori'],
                    ':judul' => $formValues['judul'],
                    ':tanggal' => $formValues['tanggal'],
                    ':jam_mulai' => $formValues['jam_mulai'],
                    ':jam_selesai' => $formValues['jam_selesai'],
                    ':catatan_internal' => $formValues['catatan_internal'] !== '' ? $formValues['catatan_internal'] : null,
                ]);
                set_flash('success', 'Kegiatan berhasil ditambahkan. Mahasiswa dapat melihat judul dan waktunya.');
            } else {
                $stmtSave = $pdo->prepare(
                    'UPDATE kegiatan_dosen
                     SET kategori = :kategori, judul = :judul, tanggal = :tanggal,
                         jam_mulai = :jam_mulai, jam_selesai = :jam_selesai, catatan_internal = :catatan_internal
                     WHERE id = :id AND id_dosen = :id_dosen'
                );
                $stmtSave->execute([
                    ':kategori' => $formValues['kategori'],
                    ':judul' => $formValues['judul'],
                    ':tanggal' => $formValues['tanggal'],
                    ':jam_mulai' => $formValues['jam_mulai'],
                    ':jam_selesai' => $formValues['jam_selesai'],
                    ':catatan_internal' => $formValues['catatan_internal'] !== '' ? $formValues['catatan_internal'] : null,
                    ':id' => $editingId,
                    ':id_dosen' => $idDosen,
                ]);
                set_flash('success', 'Kegiatan berhasil diperbarui.');
            }
            redirect(BASE_URL . '/dosen/kegiatan.php');
        }
    } else {
        $errors[] = 'Aksi kegiatan tidak valid.';
    }
} elseif (isset($_GET['edit'])) {
    $editingId = (int)$_GET['edit'];
    $activity = lecturer_activity_for_owner($pdo, $editingId, $idDosen);
    if (!$activity) {
        set_flash('danger', 'Kegiatan tidak ditemukan atau bukan milik Anda.');
        redirect(BASE_URL . '/dosen/kegiatan.php');
    }
    foreach ($formValues as $field => $defaultValue) {
        $formValues[$field] = (string)($activity[$field] ?? $defaultValue);
    }
}

$stmtActivities = $pdo->prepare(
    'SELECT id, kategori, judul, tanggal, jam_mulai, jam_selesai, catatan_internal
     FROM kegiatan_dosen WHERE id_dosen = :id_dosen
     ORDER BY tanggal ASC, jam_mulai ASC'
);
$stmtActivities->execute([':id_dosen' => $idDosen]);
$activities = $stmtActivities->fetchAll(PDO::FETCH_ASSOC);
$fieldError = static fn(string $field): string => implode(' ', $fieldErrors[$field] ?? []);

$page_title = 'Kegiatan Dosen';
$active_page = 'kegiatan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col-md-8">
        <h3 class="fw-bold mb-1"><i class="bi bi-calendar2-event me-2 text-success"></i>Kegiatan Non-Mengajar</h3>
        <p class="text-secondary mb-0">Catat rapat, dinas, penelitian, dan kegiatan lain. Mahasiswa melihat judul, kategori, tanggal, dan jam.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert">
        <strong>Permintaan belum berhasil:</strong>
        <ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="card card-custom border-0 shadow-sm mb-4">
    <div class="card-header card-header-polinela py-3">
        <span class="fw-bold"><?= $editingId > 0 ? 'Ubah Kegiatan' : 'Tambah Kegiatan' ?></span>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= BASE_URL ?>/dosen/kegiatan.php" id="lecturerActivityForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editingId > 0 ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= $editingId ?>">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="activityCategory">Kategori</label>
                    <select class="form-select <?= $fieldError('kategori') !== '' ? 'is-invalid' : '' ?>" id="activityCategory" name="kategori" required <?= $fieldError('kategori') !== '' ? 'aria-invalid="true" aria-describedby="activityCategoryFeedback" data-server-invalid="true"' : '' ?>>
                        <?php foreach ($categories as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $formValues['kategori'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($fieldError('kategori') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityCategory" id="activityCategoryFeedback"><?= e($fieldError('kategori')) ?></div><?php endif; ?>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold" for="activityTitle">Judul kegiatan</label>
                    <input class="form-control <?= $fieldError('judul') !== '' ? 'is-invalid' : '' ?>" id="activityTitle" name="judul" maxlength="150" required value="<?= e($formValues['judul']) ?>" <?= $fieldError('judul') !== '' ? 'aria-invalid="true" aria-describedby="activityTitleFeedback" data-server-invalid="true"' : '' ?>>
                    <?php if ($fieldError('judul') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityTitle" id="activityTitleFeedback"><?= e($fieldError('judul')) ?></div><?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="activityDate">Tanggal</label>
                    <input class="form-control <?= $fieldError('tanggal') !== '' ? 'is-invalid' : '' ?>" type="date" id="activityDate" name="tanggal" required value="<?= e($formValues['tanggal']) ?>" <?= $fieldError('tanggal') !== '' ? 'aria-invalid="true" aria-describedby="activityDateFeedback" data-server-invalid="true"' : '' ?>>
                    <?php if ($fieldError('tanggal') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityDate" id="activityDateFeedback"><?= e($fieldError('tanggal')) ?></div><?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="activityStart">Jam mulai</label>
                    <input class="form-control <?= $fieldError('jam_mulai') !== '' ? 'is-invalid' : '' ?>" type="time" id="activityStart" name="jam_mulai" required value="<?= e($formValues['jam_mulai']) ?>" <?= $fieldError('jam_mulai') !== '' ? 'aria-invalid="true" aria-describedby="activityStartFeedback" data-server-invalid="true"' : '' ?>>
                    <?php if ($fieldError('jam_mulai') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityStart" id="activityStartFeedback"><?= e($fieldError('jam_mulai')) ?></div><?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="activityEnd">Jam selesai</label>
                    <input class="form-control <?= $fieldError('jam_selesai') !== '' ? 'is-invalid' : '' ?>" type="time" id="activityEnd" name="jam_selesai" required value="<?= e($formValues['jam_selesai']) ?>" <?= $fieldError('jam_selesai') !== '' ? 'aria-invalid="true" aria-describedby="activityEndFeedback" data-server-invalid="true"' : '' ?>>
                    <?php if ($fieldError('jam_selesai') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityEnd" id="activityEndFeedback"><?= e($fieldError('jam_selesai')) ?></div><?php endif; ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold" for="activityNotes">Catatan internal <span class="fw-normal text-muted">(opsional, tidak ditampilkan ke mahasiswa)</span></label>
                    <textarea class="form-control <?= $fieldError('catatan_internal') !== '' ? 'is-invalid' : '' ?>" id="activityNotes" name="catatan_internal" rows="2" maxlength="1000" <?= $fieldError('catatan_internal') !== '' ? 'aria-invalid="true" aria-describedby="activityNotesFeedback" data-server-invalid="true"' : '' ?>><?= e($formValues['catatan_internal']) ?></textarea>
                    <?php if ($fieldError('catatan_internal') !== ''): ?><div class="invalid-feedback d-block" data-inline-feedback data-owner="activityNotes" id="activityNotesFeedback"><?= e($fieldError('catatan_internal')) ?></div><?php endif; ?>
                </div>
                <div class="col-12 d-flex gap-2">
                    <button class="btn btn-polinela" type="submit"><i class="bi bi-check2-square me-1"></i><?= $editingId > 0 ? 'Simpan Perubahan' : 'Tambah Kegiatan' ?></button>
                    <?php if ($editingId > 0): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/dosen/kegiatan.php">Batal</a><?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card card-custom border-0 shadow-sm">
    <div class="card-header card-header-polinela d-flex justify-content-between align-items-center py-3">
        <span class="fw-bold">Daftar Kegiatan</span>
        <span class="badge bg-success"><?= count($activities) ?> kegiatan</span>
    </div>
    <?php if (!$activities): ?>
        <div class="card-body text-center py-5">
            <i class="bi bi-calendar2-x fs-2 text-muted d-block mb-2"></i>
            <p class="text-muted mb-0">Belum ada kegiatan yang dicatat.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th class="ps-3">Kegiatan</th><th>Tanggal</th><th>Waktu</th><th>Catatan internal</th><th class="text-end pe-3">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($activities as $activity): ?>
                        <tr>
                            <td class="ps-3"><span class="badge bg-success-subtle text-success me-1"><?= e($categories[$activity['kategori']] ?? 'Lainnya') ?></span><strong><?= e($activity['judul']) ?></strong></td>
                            <td><?= e(date('d/m/Y', strtotime($activity['tanggal']))) ?></td>
                            <td><?= e(substr($activity['jam_mulai'], 0, 5)) ?>–<?= e(substr($activity['jam_selesai'], 0, 5)) ?></td>
                            <td class="small text-secondary"><?= $activity['catatan_internal'] !== '' && $activity['catatan_internal'] !== null ? e($activity['catatan_internal']) : '<span class="text-muted">-</span>' ?></td>
                            <td class="text-end pe-3">
                                <div class="d-inline-flex gap-1">
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_URL ?>/dosen/kegiatan.php?edit=<?= (int)$activity['id'] ?>" aria-label="Ubah kegiatan <?= e($activity['judul']) ?>" title="Ubah"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="<?= BASE_URL ?>/dosen/kegiatan.php" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$activity['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Hapus kegiatan <?= e($activity['judul']) ?>" title="Hapus" data-confirm="Hapus kegiatan ini?"><i class="bi bi-trash3"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>