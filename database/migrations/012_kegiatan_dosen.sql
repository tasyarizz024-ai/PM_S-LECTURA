CREATE TABLE `kegiatan_dosen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_dosen` INT NOT NULL,
  `kategori` ENUM('rapat', 'dinas', 'penelitian', 'lainnya') NOT NULL,
  `judul` VARCHAR(150) NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_mulai` TIME NOT NULL,
  `jam_selesai` TIME NOT NULL,
  `catatan_internal` VARCHAR(1000) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_kegiatan_dosen_tanggal` (`id_dosen`, `tanggal`, `jam_mulai`),
  CONSTRAINT `fk_kegiatan_dosen_dosen` FOREIGN KEY (`id_dosen`)
    REFERENCES `dosen` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;