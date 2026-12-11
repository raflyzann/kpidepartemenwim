<?php
/**
 * HELPER FUNCTIONS UNTUK BACKEND KPI DEPARTEMEN
 */

// Helper role pengguna
function isSuperAdminRole($role) {
    return $role === 'Super Admin';
}

function isAdminRole($role) {
    return $role === 'Admin' || $role === 'Super Admin';
}

// Otorisasi data proker: Admin boleh semua, User hanya departemennya sendiri
function canAccessProker($user, $proker) {
    if (isAdminRole($user['role'] ?? '')) return true;
    return !empty($user['id_departemen']) && ($proker['id_departemen'] ?? '') === $user['id_departemen'];
}

function fetchProkerForUser($pdo, $user, $idProker) {
    $stmt = $pdo->prepare("SELECT * FROM proker WHERE id_proker = ? LIMIT 1");
    $stmt->execute([$idProker]);
    $p = $stmt->fetch();
    if (!$p || !canAccessProker($user, $p)) return null;
    return $p;
}

function fetchRealisasiLogForUser($pdo, $user, $idLog) {
    $stmt = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_log = ? LIMIT 1");
    $stmt->execute([$idLog]);
    $l = $stmt->fetch();
    if (!$l || !canAccessProker($user, ['id_departemen' => $l['id_departemen']])) return null;
    return $l;
}

// Rate limit login berbasis berkas (disimpan di folder temp server)
function rateLimitPath($key) {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kpi_ratelimit';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
}

function rateLimitIsLocked($key) {
    $f = rateLimitPath($key);
    if (!is_file($f)) return false;
    $d = json_decode((string)@file_get_contents($f), true);
    return !empty($d['until']) && $d['until'] > time();
}

function rateLimitHit($key, $max, $lockSec) {
    $f = rateLimitPath($key);
    $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : [];
    $now = time();
    if (empty($d) || ($now - ($d['first'] ?? 0)) > $lockSec) {
        $d = ['fails' => 0, 'first' => $now, 'until' => 0];
    }
    $d['fails']++;
    if ($d['fails'] >= $max) {
        $d['until'] = $now + $lockSec;
        $d['fails'] = 0;
        $d['first'] = $now;
    }
    @file_put_contents($f, json_encode($d), LOCK_EX);
}

function rateLimitClear($key) {
    $f = rateLimitPath($key);
    if (is_file($f)) @unlink($f);
}

function normalizeUserRole($role) {
    $clean = strtolower(trim((string)$role));
    if ($clean === 'super admin' || $clean === 'super_admin' || $clean === 'superadmin') {
        return 'Super Admin';
    }
    if ($clean === 'admin') {
        return 'Admin';
    }
    return 'User';
}

// Helper pembersih string input
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

// Cegah injeksi formula Excel/Spreadsheet: sel yang diawali = + - @ tab/CR dibuat jadi teks biasa
function sanitizeExportCell($value) {
    if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

function sanitizeExportRows($rows) {
    return array_map(function ($row) {
        return array_map('sanitizeExportCell', $row);
    }, $rows);
}

// Verifikasi password (Mendukung Bcrypt baru dan hash legasi dari Google Apps Script)
function verifyUserPassword($password, $storedHash) {
    if (empty($password) || empty($storedHash)) return false;

    // 1. Format PHP Native password_hash (Bcrypt: $2y$..., Argon2: $argon2id$...)
    if (strpos($storedHash, '$2y$') === 0 || strpos($storedHash, '$2a$') === 0 || strpos($storedHash, '$argon2') === 0) {
        return password_verify($password, $storedHash);
    }

    // 2. Format Salted dari code.gs: s1$<salt>$<hash> (SHA256 1000 rounds)
    if (strpos($storedHash, 's1$') === 0) {
        $parts = explode('$', $storedHash);
        if (count($parts) === 3) {
            $salt = $parts[1];
            $expectedHash = $parts[2];
            $h = hash('sha256', $salt . ':' . $password);
            for ($r = 1; $r < 1000; $r++) {
                $h = hash('sha256', $h . $salt);
            }
            return hash_equals($expectedHash, $h);
        }
    }

    // 3. Hash legacy sha256 biasa (64 karakter hex)
    if (strlen($storedHash) === 64) {
        return hash_equals(strtolower($storedHash), hash('sha256', $password));
    }

    // 4. Fallback jika password plaintext lama
    return ($password === $storedHash);
}

// Generate hash password modern
function hashUserPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// PIN acak 6 digit (kriptografis)
function generateRandomPin() {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

// Pencatatan Audit Log
function addAuditLog($pdo, $user, $aksi, $modul, $catatan = '') {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $idUser = $user['id_user'] ?? 'system';
        $namaUser = $user['nama_lengkap'] ?? 'System';
        $role = $user['role'] ?? '-';
        $now = date('Y-m-d H:i:s');
        $idAudit = 'AUD-' . time() . '-' . rand(100, 999);

        $stmt = $pdo->prepare("INSERT INTO audit_log (id_audit, waktu, id_user, nama_user, role, aksi, modul, catatan, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$idAudit, $now, $idUser, $namaUser, $role, $aksi, $modul, $catatan, $ip]);
    } catch (\Exception $e) {
        // Jangan gagalkan alur utama jika audit log gagal
    }
}

// Tambah Notifikasi Sistem ke User
function addNotification($pdo, $idUser, $judul, $pesan, $tipe = 'info', $tautan = '') {
    try {
        $idNotif = 'NOTIF-' . time() . '-' . rand(100, 999);
        $stmt = $pdo->prepare("INSERT INTO notifikasi (id_notif, id_user, judul, pesan, tipe, tautan, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, 'false', NOW())");
        $stmt->execute([$idNotif, $idUser, $judul, $pesan, $tipe, $tautan]);
    } catch (\Exception $e) {}
}

// Format Tautan Berkas LPJ (Mengonversi Google Drive uc?export=download ke mode preview)
function formatLpjPreviewUrl($url) {
    if (empty($url)) return '';
    $url = trim((string)$url);
    if (preg_match('/(?:drive|docs)\.google\.com\/(?:uc\?(?:[^&]*&)*id=|open\?(?:[^&]*&)*id=|file\/d\/|document\/d\/|spreadsheets\/d\/)([a-zA-Z0-9_\-]+)/i', $url, $m)) {
        return 'https://drive.google.com/file/d/' . $m[1] . '/preview';
    }
    return $url;
}

// Penanganan Unggah Berkas LPJ (Menggantikan Google Drive)
function uploadLpjFile($payload) {
    $fileData = $payload['fileData'] ?? $payload['file_data'] ?? '';
    $fileName = trim($payload['fileName'] ?? $payload['file_name'] ?? '');

    // Dukung juga jika payload['file_lpj'] membawa data base64 data URI
    if (empty($fileData) && !empty($payload['file_lpj']) && strpos($payload['file_lpj'], 'base64,') !== false) {
        $parts = explode('base64,', $payload['file_lpj'], 2);
        $fileData = $parts[1] ?? '';
        if (empty($fileName)) $fileName = 'LPJ_' . time() . '.pdf';
    }

    if (empty($fileData) || empty($fileName)) {
        $keys = implode(', ', array_keys($payload));
        $dLen = strlen((string)$fileData);
        return [
            'ok' => false,
            'message' => "Berkas LPJ tidak ditemukan dalam data unggahan (fileName: '{$fileName}', data length: {$dLen}, keys: [{$keys}])."
        ];
    }

    // Validasi Ekstensi
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    if (!in_array($ext, $allowedExts)) {
        return ['ok' => false, 'message' => 'Berkas LPJ wajib berformat PDF, Word (.pdf, .doc, .docx), atau Gambar (.jpg, .png).'];
    }

    // Bersihkan data Base64 jika membawa prefix data URI atau spasi
    $fileData = preg_replace('#^data:[\w/\-+.]+;base64,#i', '', $fileData);
    $fileData = str_replace(' ', '+', trim($fileData));

    // Decode Base64
    $binaryData = base64_decode($fileData, true);
    if ($binaryData === false || strlen($binaryData) === 0) {
        // Fallback coba non-strict decode
        $binaryData = base64_decode($fileData);
    }
    if (!$binaryData) {
        return ['ok' => false, 'message' => 'Data berkas LPJ tidak valid atau rusak saat diunggah.'];
    }

    // Cek batas ukuran (8 MB)
    if (strlen($binaryData) > (8 * 1024 * 1024)) {
        return ['ok' => false, 'message' => 'Ukuran berkas melebihi batas 8 MB.'];
    }

    // Validasi isi berkas (magic bytes), bukan hanya ekstensi
    $magicSignatures = [
        'pdf'  => ['%PDF'],
        'doc'  => ["\xD0\xCF\x11\xE0", "PK\x03\x04"],
        'docx' => ["PK\x03\x04"],
        'jpg'  => ["\xFF\xD8\xFF"],
        'jpeg' => ["\xFF\xD8\xFF"],
        'png'  => ["\x89PNG\r\n\x1A\n"],
    ];
    $isValidContent = false;
    foreach ($magicSignatures[$ext] as $sig) {
        if (strncmp($binaryData, $sig, strlen($sig)) === 0) {
            $isValidContent = true;
            break;
        }
    }
    if (!$isValidContent) {
        return ['ok' => false, 'message' => 'Isi berkas tidak sesuai dengan format ekstensinya.'];
    }

    // Pastikan direktori ada dan dapat ditulisi
    if (!is_dir(UPLOAD_DIR)) {
        if (!@mkdir(UPLOAD_DIR, 0755, true)) {
            @mkdir(UPLOAD_DIR, 0777, true);
        }
    }
    if (is_dir(UPLOAD_DIR) && !is_writable(UPLOAD_DIR)) {
        @chmod(UPLOAD_DIR, 0777);
    }

    // Simpan dengan nama acak aman
    $safeName = 'LPJ_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = UPLOAD_DIR . $safeName;

    if (@file_put_contents($targetPath, $binaryData) !== false) {
        $publicUrl = UPLOAD_BASE_URL . $safeName;
        return ['ok' => true, 'url' => $publicUrl];
    }

    return ['ok' => false, 'message' => 'Gagal menyimpan berkas ke server hosting. Pastikan folder uploads/lpj memiliki izin tulis (chmod 755 / 777).'];
}

// ==========================================
// KONFIGURASI PENALTI & KETERCAPAIAN TARGET
// ==========================================
const INCLUDE_UNFINISHED = true;
const GRACE_DAYS = 0; // Toleransi keterlambatan 0 hari: terlambat 1 hari langsung masuk penalti 5 poin
const PENALTY_TIERS = [
    ['max_days' => 0, 'penalty' => 0],
    ['max_days' => 7, 'penalty' => 5],
    ['max_days' => 30, 'penalty' => 10],
    ['max_days' => 60, 'penalty' => 20],
    ['max_days' => PHP_INT_MAX, 'penalty' => 30]
];

function hitungPenaltiTier($afterGrace) {
    if ($afterGrace <= 0) return 0;
    if ($afterGrace <= 7) return 5;
    if ($afterGrace <= 30) return 10;
    if ($afterGrace <= 60) return 20;
    return 30;
}

function parseLocalDatePHP($dateVal) {
    if (empty($dateVal)) return null;
    if ($dateVal instanceof \DateTimeInterface) {
        $d = new DateTime();
        $d->setDate((int)$dateVal->format('Y'), (int)$dateVal->format('m'), (int)$dateVal->format('d'));
        $d->setTime(0, 0, 0);
        return $d;
    }
    $s = trim((string)$dateVal);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
        $d = new DateTime();
        $d->setDate((int)$m[1], (int)$m[2], (int)$m[3]);
        $d->setTime(0, 0, 0);
        return $d;
    }
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $s, $mDmy)) {
        $d = new DateTime();
        $d->setDate((int)$mDmy[3], (int)$mDmy[2], (int)$mDmy[1]);
        $d->setTime(0, 0, 0);
        return $d;
    }
    try {
        $d = new DateTime($s);
        $d->setTime(0, 0, 0);
        return $d;
    } catch (\Exception $e) {
        return null;
    }
}

/**
 * Pure function: hitungSkorProker($proker, $logs = [], $today = null)
 * Output: [
 *   'nilai_dasar' => float,
 *   'penalti_waktu' => float,
 *   'nilai_akhir' => float,
 *   'hari_terlambat' => int,
 *   'status_ketepatan' => string
 * ]
 */
function hitungSkorProker($proker, $logs = [], $today = null) {
    if (!$today) {
        $today = new DateTime();
    } elseif (is_string($today)) {
        $today = parseLocalDatePHP($today) ?: new DateTime();
    }
    $todayNorm = new DateTime();
    $todayNorm->setDate((int)$today->format('Y'), (int)$today->format('m'), (int)$today->format('d'));
    $todayNorm->setTime(0, 0, 0);

    $target = (float)($proker['target_angka'] ?? 0);
    $realisasi = (float)($proker['realisasi_angka'] ?? 0);

    $nilaiDasar = 0.0;
    if ($target > 0) {
        $nilaiDasar = min(100.0, ($realisasi / $target) * 100.0);
    }

    // Filter approved logs and sort ascending by date
    $approvedLogs = [];
    if (!empty($logs) && is_array($logs)) {
        foreach ($logs as $l) {
            if (($l['status_approval'] ?? '') === 'Disetujui') {
                $raw = $l['tanggal_iso'] ?? ($l['tanggal_realisasi'] ?? '');
                $d = parseLocalDatePHP($raw);
                if ($d) {
                    $l['_date'] = $d;
                    $l['jumlah_realisasi'] = (float)($l['jumlah_realisasi'] ?? 0);
                    $approvedLogs[] = $l;
                }
            }
        }
        usort($approvedLogs, function ($a, $b) {
            return $a['_date']->getTimestamp() - $b['_date']->getTimestamp();
        });
    }

    $mode = ($proker['mode_jadwal'] ?? 'rentang') === 'per_kali' ? 'per_kali' : 'rentang';
    $penaltiWaktu = 0.0;
    $hariTerlambat = 0;
    $statusKetepatan = 'Belum jatuh tempo';

    if ($mode === 'rentang') {
        $hasMulai = !empty($proker['tanggal_mulai']);
        $hasSelesai = !empty($proker['tanggal_selesai']);

        if (!$hasMulai && !$hasSelesai) {
            $statusKetepatan = 'Jadwal belum diatur';
            $penaltiWaktu = 0.0;
            $hariTerlambat = 0;
        } else {
            $deadline = $hasSelesai ? parseLocalDatePHP($proker['tanggal_selesai']) : parseLocalDatePHP($proker['tanggal_mulai']);
            $reachedDate = null;
            $cum = 0.0;
            foreach ($approvedLogs as $al) {
                $cum += $al['jumlah_realisasi'];
                if ($target > 0 && $cum >= $target) {
                    $reachedDate = $al['_date'];
                    break;
                }
            }

            // Jika proker sudah berstatus selesai/Disetujui namun target belum 100%, gunakan tanggal log approved terakhir
            $statusProker = $proker['status_proker'] ?? '';
            if (!$reachedDate && in_array($statusProker, ['Disetujui', 'Selesai']) && count($approvedLogs) > 0) {
                $reachedDate = end($approvedLogs)['_date'];
            }

            if ($reachedDate) {
                $diffDays = (int)floor(($reachedDate->getTimestamp() - $deadline->getTimestamp()) / 86400);
                if ($diffDays <= 0) {
                    $hariTerlambat = 0;
                    $penaltiWaktu = 0.0;
                    $statusKetepatan = 'Tepat Waktu';
                } else {
                    $hariTerlambat = $diffDays;
                    $afterGrace = max(0, $hariTerlambat - GRACE_DAYS);
                    $penaltiWaktu = (float)hitungPenaltiTier($afterGrace);
                    $statusKetepatan = $penaltiWaktu > 0 ? 'Terlambat' : 'Tepat Waktu';
                }
            } else {
                if ($todayNorm > $deadline) {
                    $diffDays = (int)floor(($todayNorm->getTimestamp() - $deadline->getTimestamp()) / 86400);
                    $hariTerlambat = $diffDays;
                    $afterGrace = max(0, $hariTerlambat - GRACE_DAYS);
                    $penaltiWaktu = (float)hitungPenaltiTier($afterGrace);
                    $statusKetepatan = 'Terlambat - belum selesai';
                } else {
                    $hariTerlambat = 0;
                    $penaltiWaktu = 0.0;
                    $statusKetepatan = 'Belum jatuh tempo';
                }
            }
        }
    } else {
        // mode per_kali
        $jadwalRaw = $proker['jadwal_rencana'] ?? [];
        if (is_string($jadwalRaw)) {
            $decoded = json_decode($jadwalRaw, true);
            $jadwalRaw = is_array($decoded) ? $decoded : [];
        }
        $jadwalArr = [];
        if (is_array($jadwalRaw)) {
            foreach ($jadwalRaw as $t) {
                $d = parseLocalDatePHP($t);
                if ($d) $jadwalArr[] = $d;
            }
            usort($jadwalArr, function ($a, $b) {
                return $a->getTimestamp() - $b->getTimestamp();
            });
        }

        if (empty($jadwalArr)) {
            $statusKetepatan = 'Jadwal belum diatur';
            $penaltiWaktu = 0.0;
            $hariTerlambat = 0;
        } else {
            $totalPenalty = 0.0;
            $maxTerlambat = 0;
            $hasOverdueUnfinished = false;
            $hasLateFinished = false;
            $allFinished = true;

            foreach ($jadwalArr as $k => $tglJadwal) {
                $logK = $approvedLogs[$k] ?? null;
                if ($logK) {
                    $diffDays = (int)floor(($logK['_date']->getTimestamp() - $tglJadwal->getTimestamp()) / 86400);
                    if ($diffDays > 0) {
                        $maxTerlambat = max($maxTerlambat, $diffDays);
                        $afterGrace = max(0, $diffDays - GRACE_DAYS);
                        $p = (float)hitungPenaltiTier($afterGrace);
                        $totalPenalty += $p;
                        if ($p > 0 || $diffDays > 0) $hasLateFinished = true;
                    }
                } else {
                    $allFinished = false;
                    if ($todayNorm > $tglJadwal) {
                        $hasOverdueUnfinished = true;
                        $diffDays = (int)floor(($todayNorm->getTimestamp() - $tglJadwal->getTimestamp()) / 86400);
                        $maxTerlambat = max($maxTerlambat, $diffDays);
                        $afterGrace = max(0, $diffDays - GRACE_DAYS);
                        $totalPenalty += (float)hitungPenaltiTier($afterGrace);
                    }
                }
            }

            $hariTerlambat = $maxTerlambat;
            $penaltiWaktu = round(($totalPenalty / count($jadwalArr)), 1);

            if ($hasOverdueUnfinished) {
                $statusKetepatan = 'Terlambat - belum selesai';
            } elseif ($hasLateFinished) {
                $statusKetepatan = 'Terlambat';
            } elseif ($allFinished) {
                $statusKetepatan = 'Tepat Waktu';
            } else {
                $statusKetepatan = 'Belum jatuh tempo';
            }
        }
    }

    $nilaiAkhir = max(0.0, min(100.0, round($nilaiDasar - $penaltiWaktu, 1)));

    return [
        'nilai_dasar' => round($nilaiDasar, 1),
        'penalti_waktu' => round($penaltiWaktu, 1),
        'nilai_akhir' => $nilaiAkhir,
        'hari_terlambat' => $hariTerlambat,
        'status_ketepatan' => $statusKetepatan
    ];
}

// Hitung ulang realisasi_angka, anggaran_realisasi dan status proker dari log yang disetujui.
// Logika status sama dengan approveRealisasiLog / rejectRealisasiLog / deleteRealisasiLog.
function recalcProkerFromLogs($pdo, $idProker) {
    $stmtAgg = $pdo->prepare("SELECT COALESCE(SUM(jumlah_realisasi), 0) AS total_jml, COALESCE(SUM(anggaran_realisasi), 0) AS total_anggaran FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'");
    $stmtAgg->execute([$idProker]);
    $agg = $stmtAgg->fetch();
    $totJml = (float)$agg['total_jml'];
    $totAngg = (float)$agg['total_anggaran'];

    $stmtPend = $pdo->prepare("SELECT COUNT(*) FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Menunggu Persetujuan'");
    $stmtPend->execute([$idProker]);
    $hasPending = ((int)$stmtPend->fetchColumn()) > 0;

    $stmtP = $pdo->prepare("SELECT target_angka FROM proker WHERE id_proker = ?");
    $stmtP->execute([$idProker]);
    $targetAngka = (float)($stmtP->fetchColumn() ?: 0);

    if ($hasPending) {
        $newStatus = 'Menunggu Persetujuan';
    } elseif ($totJml >= $targetAngka && $targetAngka > 0) {
        $newStatus = 'Disetujui';
    } elseif ($totJml > 0) {
        $newStatus = 'Berjalan';
    } else {
        $newStatus = 'Belum Mulai';
    }

    $pdo->prepare("UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, updated_at = NOW() WHERE id_proker = ?")
        ->execute([$totJml, $totAngg, $newStatus, $idProker]);
}

function getProkerScoreFieldsPHP($pdo, $idProker) {
    $stmtP = $pdo->prepare("SELECT * FROM proker WHERE id_proker = ? LIMIT 1");
    $stmtP->execute([$idProker]);
    $p = $stmtP->fetch();
    if (!$p) return [];

    $stmtL = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_proker = ?");
    $stmtL->execute([$idProker]);
    $logs = $stmtL->fetchAll();

    return hitungSkorProker($p, $logs);
}
