<?php
/**
 * KPI DEPARTEMEN WAHDAH ISLAMIYAH - MAIN API ROUTER
 * Menggantikan file code.gs sepenuhnya dengan performa MySQL cepat & stabil.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

// Ambil input JSON
$rawInput = file_get_contents('php://input');
$request = json_decode($rawInput, true);

if (!$request || !isset($request['action'])) {
    // Dukung juga parameter GET/POST form standar jika dipanggil via browser
    $action = $_REQUEST['action'] ?? '';
    $token = $_REQUEST['token'] ?? '';
    $payload = isset($_REQUEST['payload']) ? (is_array($_REQUEST['payload']) ? $_REQUEST['payload'] : json_decode($_REQUEST['payload'], true)) : [];
} else {
    $action = $request['action'];
    $token = $request['token'] ?? '';
    $payload = $request['payload'] ?? [];
}

if (empty($action)) {
    echo json_encode(['success' => false, 'message' => 'Parameter action wajib disertakan']);
    exit();
}

// ==========================================
// 1. PUBLIC ACTION: LOGIN
// ==========================================
if ($action === 'login') {
    $email = strtolower(trim($payload['email'] ?? ''));
    $pin = trim($payload['pin'] ?? '');

    $ipKey = 'ip_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $emailKey = 'user_' . $email;
    $loginLockedMsg = 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam 15 menit.';

    if (empty($email) || empty($pin)) {
        echo json_encode(['success' => false, 'message' => 'Email/Username dan Password tidak boleh kosong']);
        exit();
    }

    if (rateLimitIsLocked($ipKey) || rateLimitIsLocked($emailKey)) {
        echo json_encode(['success' => false, 'message' => $loginLockedMsg]);
        exit();
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(id_user) = ? LIMIT 1");
    $stmt->execute([$email, $email]);
    $user = $stmt->fetch();

    $passwordOk = $user && verifyUserPassword($pin, $user['pin_hash']);
    if (!$passwordOk) {
        rateLimitHit($ipKey, 20, 900);
        rateLimitHit($emailKey, 5, 900);
    }

    if ($passwordOk && $user['is_deleted'] === 'true') {
        echo json_encode(['success' => false, 'message' => 'Akun tidak dapat digunakan. Hubungi admin.']);
        exit();
    }

    if ($passwordOk) {
        rateLimitClear($emailKey);
        // Upgrade password otomatis ke Bcrypt jika masih format lama
        if (strpos($user['pin_hash'], '$2y$') !== 0) {
            $newHash = hashUserPassword($pin);
            $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id_user = ?")->execute([$newHash, $user['id_user']]);
        }

        // Buat Sesi Token
        $newToken = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+7 days'));

        $stmtToken = $pdo->prepare("INSERT INTO user_sessions (token, id_user, expires_at) VALUES (?, ?, ?)");
        $stmtToken->execute([$newToken, $user['id_user'], $expiresAt]);

        // Catat riwayat login
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $pdo->prepare("INSERT INTO login_history (id_login, id_user, nama_user, email, role, waktu_login, status, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, 'Login', ?, ?)")
            ->execute(['LOG-' . time(), $user['id_user'], $user['nama_lengkap'], $user['email'], $user['role'], date('Y-m-d H:i:s'), $ip, $ua]);

        addAuditLog($pdo, $user, 'Login', 'Autentikasi', 'Berhasil login ke sistem');

        unset($user['pin_hash']);
        echo json_encode([
            'success' => true,
            'token' => $newToken,
            'user' => $user
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Email/Username atau Password salah']);
    }
    exit();
}

// ==========================================
// 1.5. SERVE / PREVIEW BERKAS LPJ (INLINE)
// ==========================================
if (in_array($action, ['viewLpj', 'serveFile', 'downloadLpj', 'serveLpj'])) {
    $fileName = basename($_GET['file'] ?? $_GET['fileName'] ?? ($payload['file'] ?? $payload['fileName'] ?? ''));
    if (empty($fileName)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Parameter berkas tidak valid']);
        exit();
    }

    // Keamanan: sanitasi nama file untuk mencegah path traversal
    $fileName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $fileName);
    $filePath = UPLOAD_DIR . $fileName;

    if (!file_exists($filePath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Berkas LPJ tidak ditemukan']);
        exit();
    }

    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeTypes = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];
    $contentType = $mimeTypes[$ext] ?? 'application/octet-stream';

    if (ob_get_level()) {
        ob_end_clean();
    }

    header("Content-Type: " . $contentType);
    header("Content-Disposition: inline; filename=\"" . $fileName . "\"");
    header("X-Content-Type-Options: nosniff");
    header("Content-Length: " . filesize($filePath));
    header("Cache-Control: public, max-age=86400");

    readfile($filePath);
    exit();
}

// ==========================================
// 2. AUTH GUARD: VALIDASI TOKEN
// ==========================================
if (empty($token)) {
    echo json_encode(['success' => false, 'message' => 'Token autentikasi tidak ditemukan', 'sessionExpired' => true]);
    exit();
}

$stmtAuth = $pdo->prepare("SELECT u.* FROM user_sessions s JOIN users u ON s.id_user = u.id_user WHERE s.token = ? AND s.expires_at > NOW() LIMIT 1");
$stmtAuth->execute([$token]);
$currentUser = $stmtAuth->fetch();

if (!$currentUser || $currentUser['is_deleted'] === 'true') {
    echo json_encode(['success' => false, 'message' => 'Sesi berakhir, silakan login kembali', 'sessionExpired' => true]);
    exit();
}
unset($currentUser['pin_hash']);

// Bersihkan sesi yang sudah kedaluwarsa agar tabel user_sessions tidak membengkak
$pdo->exec("DELETE FROM user_sessions WHERE expires_at < NOW()");

// ==========================================
// 3. ACTION DISPATCHER (CRUD & LOGIC)
// ==========================================
try {
    switch ($action) {
        case 'ping':
            echo json_encode(['success' => true, 'message' => 'Sesi aktif']);
            break;

        case 'logout':
            $pdo->prepare("DELETE FROM user_sessions WHERE token = ?")->execute([$token]);
            // Update logout time di history
            $pdo->prepare("UPDATE login_history SET waktu_logout = ?, status = 'Logout' WHERE id_user = ? AND waktu_logout = '' ORDER BY id DESC LIMIT 1")
                ->execute([date('Y-m-d H:i:s'), $currentUser['id_user']]);
            addAuditLog($pdo, $currentUser, 'Logout', 'Autentikasi', 'User logout dari sistem');
            echo json_encode(['success' => true]);
            break;

        case 'changeOwnPassword':
            $oldPin = trim($payload['old_pin'] ?? $payload['oldPin'] ?? '');
            $newPin = trim($payload['new_pin'] ?? $payload['newPin'] ?? '');
            if (empty($oldPin) || empty($newPin)) {
                echo json_encode(['success' => false, 'message' => 'Password lama dan baru wajib diisi']);
                break;
            }
            if (!preg_match('/^\d{6}$/', $newPin)) {
                echo json_encode(['success' => false, 'message' => 'PIN baru harus tepat 6 digit angka']);
                break;
            }
            $stmtUser = $pdo->prepare("SELECT pin_hash FROM users WHERE id_user = ?");
            $stmtUser->execute([$currentUser['id_user']]);
            $userData = $stmtUser->fetch();
            if (!$userData || !verifyUserPassword($oldPin, $userData['pin_hash'])) {
                echo json_encode(['success' => false, 'message' => 'Password lama tidak cocok']);
                break;
            }
            $newHash = hashUserPassword($newPin);
            $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id_user = ?")->execute([$newHash, $currentUser['id_user']]);
            // Cabut semua sesi lain milik user ini; sesi yang sedang dipakai tetap aktif
            $pdo->prepare("DELETE FROM user_sessions WHERE id_user = ? AND token <> ?")->execute([$currentUser['id_user'], $token]);
            addAuditLog($pdo, $currentUser, 'Ubah Password', 'Profil', 'User mengubah password sendiri');
            echo json_encode(['success' => true, 'message' => 'Password berhasil diubah']);
            break;

        case 'getAllData':
            // 1. Departemen
            $depts = $pdo->query("SELECT * FROM departemen ORDER BY nama_departemen ASC")->fetchAll();

            // 2. Users (Hanya Admin dapat list lengkap pengguna)
            $users = [];
            if (isAdminRole($currentUser['role'])) {
                $users = $pdo->query("SELECT id_user, nama_lengkap, email, role, id_departemen, email_notifikasi, is_deleted FROM users WHERE is_deleted = 'false' ORDER BY nama_lengkap ASC")->fetchAll();
            }

            // 3. Proker
            if (isAdminRole($currentUser['role'])) {
                $stmtP = $pdo->query("SELECT * FROM proker WHERE is_deleted = 'false' ORDER BY id_proker DESC");
            } else {
                $stmtP = $pdo->prepare("SELECT * FROM proker WHERE id_departemen = ? AND is_deleted = 'false' ORDER BY id_proker DESC");
                $stmtP->execute([$currentUser['id_departemen']]);
            }
            $proker = $stmtP->fetchAll();
            foreach ($proker as &$p) {
                $p['jadwal_rencana'] = !empty($p['jadwal_rencana']) ? json_decode($p['jadwal_rencana'], true) : [];
                $p['target_angka'] = (float)$p['target_angka'];
                $p['realisasi_angka'] = (float)$p['realisasi_angka'];
                $p['anggaran_rencana'] = (float)$p['anggaran_rencana'];
                $p['anggaran_realisasi'] = (float)$p['anggaran_realisasi'];
                $p['file_lpj'] = formatLpjPreviewUrl($p['file_lpj'] ?? '');
            }

            // 4. Evaluasi
            if (isAdminRole($currentUser['role'])) {
                $evaluasi = $pdo->query("SELECT * FROM evaluasi ORDER BY periode DESC")->fetchAll();
            } else {
                $stmtE = $pdo->prepare("SELECT * FROM evaluasi WHERE id_departemen = ? ORDER BY periode DESC");
                $stmtE->execute([$currentUser['id_departemen']]);
                $evaluasi = $stmtE->fetchAll();
            }
            foreach ($evaluasi as &$ev) {
                $ev['nilai_soliditas'] = (int)$ev['nilai_soliditas'];
                $ev['nilai_kolaborasi'] = (int)$ev['nilai_kolaborasi'];
            }

            // 5. Realisasi Log
            if (isAdminRole($currentUser['role'])) {
                $realisasiLog = $pdo->query("SELECT * FROM realisasi_log ORDER BY id_log DESC")->fetchAll();
            } else {
                $stmtR = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_departemen = ? ORDER BY id_log DESC");
                $stmtR->execute([$currentUser['id_departemen']]);
                $realisasiLog = $stmtR->fetchAll();
            }
            foreach ($realisasiLog as &$rl) {
                $rl['jumlah_realisasi'] = (float)$rl['jumlah_realisasi'];
                $rl['anggaran_realisasi'] = (float)$rl['anggaran_realisasi'];
                $rl['tanggal_iso'] = $rl['tanggal_realisasi'];
                $rl['file_lpj'] = formatLpjPreviewUrl($rl['file_lpj'] ?? '');
            }
            unset($rl);

            // Group realisasiLog per id_proker (O(M)) lalu hitung skor tiap proker (O(N))
            $logsByProker = [];
            foreach ($realisasiLog as $rl) {
                $pid = (string)($rl['id_proker'] ?? '');
                if ($pid !== '') {
                    $logsByProker[$pid][] = $rl;
                }
            }
            foreach ($proker as &$p) {
                $pId = (string)($p['id_proker'] ?? '');
                $pLogs = $logsByProker[$pId] ?? [];
                $skor = hitungSkorProker($p, $pLogs);
                $p['nilai_dasar'] = $skor['nilai_dasar'];
                $p['penalti_waktu'] = $skor['penalti_waktu'];
                $p['nilai_akhir'] = $skor['nilai_akhir'];
                $p['hari_terlambat'] = $skor['hari_terlambat'];
                $p['status_ketepatan'] = $skor['status_ketepatan'];
            }
            unset($p);

            // 6. Notifikasi
            $stmtNotif = $pdo->prepare("SELECT * FROM notifikasi WHERE id_user = ? ORDER BY created_at DESC LIMIT 50");
            $stmtNotif->execute([$currentUser['id_user']]);
            $notifikasi = $stmtNotif->fetchAll();
            foreach ($notifikasi as &$nt) {
                $nt['dibaca'] = ($nt['is_read'] === 'true');
                $nt['waktu'] = $nt['created_at'];
            }

            echo json_encode([
                'success' => true,
                'data' => [
                    'departemen' => $depts,
                    'users' => $users,
                    'proker' => $proker,
                    'evaluasi' => $evaluasi,
                    'realisasiLog' => $realisasiLog,
                    'notifikasi' => $notifikasi,
                    'auditLog' => [],
                    'loginHistory' => []
                ]
            ]);
            break;

        // ==========================================
        // PROKER OPERATIONS
        // ==========================================
        case 'addProker':
            $deptId = (isAdminRole($currentUser['role'])) ? ($payload['id_departemen'] ?? '') : $currentUser['id_departemen'];
            $newId = 'PROK-' . time() . '-' . rand(10, 99);
            
            $jadwalJson = !empty($payload['jadwal_rencana']) ? json_encode($payload['jadwal_rencana']) : '[]';
            
            $stmtAdd = $pdo->prepare("INSERT INTO proker (id_proker, id_departemen, nama_program, target_angka, satuan_target, realisasi_angka, anggaran_rencana, anggaran_realisasi, status_proker, tanggal_mulai, tanggal_selesai, jadwal_rencana, mode_jadwal, kategori_target, is_deleted) VALUES (?, ?, ?, ?, ?, 0, ?, 0, 'Belum Mulai', ?, ?, ?, ?, ?, 'false')");
            $stmtAdd->execute([
                $newId,
                $deptId,
                sanitizeInput($payload['nama_program'] ?? ''),
                (float)($payload['target_angka'] ?? 0),
                sanitizeInput($payload['satuan_target'] ?? ''),
                (float)($payload['anggaran_rencana'] ?? 0),
                $payload['tanggal_mulai'] ?? '',
                $payload['tanggal_selesai'] ?? '',
                $jadwalJson,
                $payload['mode_jadwal'] ?? 'rentang',
                $payload['kategori_target'] ?? 'Umum'
            ]);

            addAuditLog($pdo, $currentUser, 'Tambah Proker', 'Proker', "Menambahkan proker: {$payload['nama_program']} ({$newId})");
            $skorBaru = getProkerScoreFieldsPHP($pdo, $newId);
            echo json_encode([
                'success' => true,
                'message' => 'Proker berhasil ditambahkan',
                'id_proker' => $newId,
                'data' => array_merge(['id_proker' => $newId], $skorBaru)
            ]);
            break;

        case 'editProker':
            $idProker = $payload['id_proker'] ?? '';
            if (!fetchProkerForUser($pdo, $currentUser, $idProker)) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }
            $jadwalJson = isset($payload['jadwal_rencana']) ? json_encode($payload['jadwal_rencana']) : '[]';

            $stmtUpdate = $pdo->prepare("UPDATE proker SET nama_program = ?, target_angka = ?, satuan_target = ?, anggaran_rencana = ?, tanggal_mulai = ?, tanggal_selesai = ?, jadwal_rencana = ?, mode_jadwal = ?, kategori_target = ?, updated_at = NOW() WHERE id_proker = ?");
            $stmtUpdate->execute([
                sanitizeInput($payload['nama_program'] ?? ''),
                (float)($payload['target_angka'] ?? 0),
                sanitizeInput($payload['satuan_target'] ?? ''),
                (float)($payload['anggaran_rencana'] ?? 0),
                $payload['tanggal_mulai'] ?? '',
                $payload['tanggal_selesai'] ?? '',
                $jadwalJson,
                $payload['mode_jadwal'] ?? 'rentang',
                $payload['kategori_target'] ?? 'Umum',
                $idProker
            ]);

            addAuditLog($pdo, $currentUser, 'Edit Proker', 'Proker', "Mengubah data proker: {$idProker}");
            $skorUpdate = getProkerScoreFieldsPHP($pdo, $idProker);
            echo json_encode([
                'success' => true,
                'message' => 'Data proker berhasil diperbarui',
                'data' => array_merge(['id_proker' => $idProker], $skorUpdate)
            ]);
            break;

        case 'editProkerTanggalRencana':
            $idProker = $payload['id_proker'] ?? '';
            if (!fetchProkerForUser($pdo, $currentUser, $idProker)) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }
            $jadwalJson = isset($payload['jadwal_rencana']) ? json_encode($payload['jadwal_rencana']) : '[]';

            $stmtTgl = $pdo->prepare("UPDATE proker SET tanggal_mulai = ?, tanggal_selesai = ?, jadwal_rencana = ?, mode_jadwal = ?, updated_at = NOW() WHERE id_proker = ?");
            $stmtTgl->execute([
                $payload['tanggal_mulai'] ?? '',
                $payload['tanggal_selesai'] ?? '',
                $jadwalJson,
                $payload['mode_jadwal'] ?? 'rentang',
                $idProker
            ]);
            $skorTgl = getProkerScoreFieldsPHP($pdo, $idProker);
            echo json_encode([
                'success' => true,
                'message' => 'Jadwal rencana proker berhasil diperbarui',
                'data' => array_merge(['id_proker' => $idProker], $skorTgl)
            ]);
            break;

        case 'softDeleteProker':
        case 'deleteProker':
            $idProker = $payload['id_proker'] ?? '';
            if (!fetchProkerForUser($pdo, $currentUser, $idProker)) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }
            $pdo->prepare("UPDATE proker SET is_deleted = 'true', updated_at = NOW() WHERE id_proker = ?")->execute([$idProker]);
            addAuditLog($pdo, $currentUser, 'Hapus Proker', 'Proker', "Menghapus proker: {$idProker}");
            echo json_encode(['success' => true, 'message' => 'Proker berhasil dihapus']);
            break;

        case 'restoreProker':
            $idProker = $payload['id_proker'] ?? '';
            if (!fetchProkerForUser($pdo, $currentUser, $idProker)) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }
            $pdo->prepare("UPDATE proker SET is_deleted = 'false', updated_at = NOW() WHERE id_proker = ?")->execute([$idProker]);
            addAuditLog($pdo, $currentUser, 'Pulihkan Proker', 'Proker', "Memulihkan proker: {$idProker}");
            echo json_encode(['success' => true, 'message' => 'Proker berhasil dipulihkan']);
            break;

        case 'approveProker':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berwenang menyetujui program kerja']);
                break;
            }
            $idProker = $payload['id_proker'] ?? '';
            $catatan = sanitizeInput($payload['catatan_admin'] ?? '');
            $pdo->prepare("UPDATE proker SET status_proker = 'Disetujui', catatan_admin = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$catatan, $idProker]);

            // Ambil info proker untuk notifikasi ke departemen
            $stmtP = $pdo->prepare("SELECT p.nama_program, p.id_departemen FROM proker p WHERE p.id_proker = ? LIMIT 1");
            $stmtP->execute([$idProker]);
            $pInfo = $stmtP->fetch();
            if ($pInfo) {
                $uStmt = $pdo->prepare("SELECT id_user FROM users WHERE id_departemen = ? AND is_deleted = 'false'");
                $uStmt->execute([$pInfo['id_departemen']]);
                foreach ($uStmt->fetchAll() as $u) {
                    addNotification($pdo, $u['id_user'], 'Proker Disetujui', "Program kerja '{$pInfo['nama_program']}' telah disetujui Admin.", 'success');
                }
            }

            addAuditLog($pdo, $currentUser, 'Persetujuan Proker', 'Proker', "Menyetujui proker: {$idProker}");
            $skorApprove = getProkerScoreFieldsPHP($pdo, $idProker);
            echo json_encode([
                'success' => true,
                'message' => 'Proker berhasil disetujui',
                'data' => array_merge([
                    'id_proker' => $idProker,
                    'status_proker' => 'Disetujui',
                    'catatan_admin' => $catatan,
                    'updated_at' => date('Y-m-d H:i:s')
                ], $skorApprove)
            ]);
            break;

        case 'rejectProker':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berwenang menolak program kerja']);
                break;
            }
            $idProker = $payload['id_proker'] ?? '';
            $catatan = sanitizeInput($payload['catatan_admin'] ?? '');
            $pdo->prepare("UPDATE proker SET status_proker = 'Ditolak', catatan_admin = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$catatan, $idProker]);

            // Ambil info proker untuk notifikasi ke departemen
            $stmtP = $pdo->prepare("SELECT p.nama_program, p.id_departemen FROM proker p WHERE p.id_proker = ? LIMIT 1");
            $stmtP->execute([$idProker]);
            $pInfo = $stmtP->fetch();
            if ($pInfo) {
                $uStmt = $pdo->prepare("SELECT id_user FROM users WHERE id_departemen = ? AND is_deleted = 'false'");
                $uStmt->execute([$pInfo['id_departemen']]);
                foreach ($uStmt->fetchAll() as $u) {
                    addNotification($pdo, $u['id_user'], 'Proker Ditolak', "Program kerja '{$pInfo['nama_program']}' ditolak Admin. Catatan: {$catatan}", 'warning');
                }
            }

            addAuditLog($pdo, $currentUser, 'Penolakan Proker', 'Proker', "Menolak proker: {$idProker}");
            $skorReject = getProkerScoreFieldsPHP($pdo, $idProker);
            echo json_encode([
                'success' => true,
                'message' => 'Proker telah ditolak',
                'data' => array_merge([
                    'id_proker' => $idProker,
                    'status_proker' => 'Ditolak',
                    'catatan_admin' => $catatan,
                    'updated_at' => date('Y-m-d H:i:s')
                ], $skorReject)
            ]);
            break;

        case 'updateProkerRealisasi':
            $idProker = $payload['id_proker'] ?? '';
            $statusProker = sanitizeInput($payload['status_proker'] ?? '');

            $prokerData = fetchProkerForUser($pdo, $currentUser, $idProker);
            if (!$prokerData) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }
            if (!isAdminRole($currentUser['role']) && in_array($statusProker, ['Disetujui', 'Ditolak'])) {
                echo json_encode(['success' => false, 'message' => 'Status persetujuan hanya dapat diubah oleh Admin']);
                break;
            }

            $catatanAdmin = ($statusProker === 'Menunggu Persetujuan') ? '' : $prokerData['catatan_admin'];
            $pdo->prepare("UPDATE proker SET status_proker = ?, catatan_admin = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$statusProker, $catatanAdmin, $idProker]);

            // Jika statusnya Menunggu Persetujuan, kirim notifikasi ke Admin
            if ($statusProker === 'Menunggu Persetujuan') {
                $stmtDept = $pdo->prepare("SELECT nama_departemen FROM departemen WHERE id_departemen = ? LIMIT 1");
                $stmtDept->execute([$prokerData['id_departemen']]);
                $deptName = $stmtDept->fetchColumn() ?: $prokerData['id_departemen'];

                $adminStmt = $pdo->query("SELECT id_user FROM users WHERE role IN ('Admin', 'Super Admin') AND is_deleted = 'false'");
                $admins = $adminStmt->fetchAll();
                foreach ($admins as $adm) {
                    addNotification($pdo, $adm['id_user'], 'Persetujuan Proker', "Departemen {$deptName} mengajukan persetujuan untuk program '{$prokerData['nama_program']}'", 'warning');
                }
            }

            addAuditLog($pdo, $currentUser, 'Update Status Proker', 'Proker', "Update status proker {$idProker} menjadi {$statusProker}");
            $skorStatus = getProkerScoreFieldsPHP($pdo, $idProker);
            echo json_encode([
                'success' => true,
                'message' => ($statusProker === 'Menunggu Persetujuan') ? 'LPJ diajukan, menunggu persetujuan Admin' : 'Status proker berhasil diperbarui',
                'data' => array_merge([
                    'id_proker' => $idProker,
                    'status_proker' => $statusProker,
                    'catatan_admin' => $catatanAdmin,
                    'updated_at' => date('Y-m-d H:i:s')
                ], $skorStatus)
            ]);
            break;

        // ==========================================
        // REALISASI LOG & FILE LPJ
        // ==========================================
        case 'getRealisasiLogByProker':
            $idProker = $payload['id_proker'] ?? '';
            if (empty($idProker)) {
                echo json_encode(['success' => false, 'message' => 'ID Proker diperlukan']);
                break;
            }
            if (isAdminRole($currentUser['role'])) {
                $stmt = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_proker = ? ORDER BY id_log DESC");
                $stmt->execute([$idProker]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_proker = ? AND id_departemen = ? ORDER BY id_log DESC");
                $stmt->execute([$idProker, $currentUser['id_departemen']]);
            }
            $logs = $stmt->fetchAll();
            foreach ($logs as &$l) {
                $l['jumlah_realisasi'] = (float)$l['jumlah_realisasi'];
                $l['anggaran_realisasi'] = (float)$l['anggaran_realisasi'];
                $l['tanggal_iso'] = $l['tanggal_realisasi'];
                $l['file_lpj'] = formatLpjPreviewUrl($l['file_lpj'] ?? '');
            }
            echo json_encode(['success' => true, 'data' => $logs]);
            break;

        case 'addRealisasiLog':
            $idProker = $payload['id_proker'] ?? '';
            $jumlah = (float)($payload['jumlah_realisasi'] ?? 0);
            $anggaran = (float)($payload['anggaran_realisasi'] ?? 0);
            $catatan = sanitizeInput($payload['catatan'] ?? '');
            $tgl = $payload['tanggal_realisasi'] ?? date('Y-m-d');

            // Ambil data proker dan pastikan user berhak mengaksesnya
            $prokerData = fetchProkerForUser($pdo, $currentUser, $idProker);
            if (!$prokerData) {
                echo json_encode(['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }

            // Upload LPJ jika disertakan
            $fileUrl = formatLpjPreviewUrl($payload['file_lpj'] ?? '');
            $hasUpload = !empty($payload['fileData']) || !empty($payload['file_data']) || !empty($payload['fileName']) || !empty($payload['file_name']);
            if ($hasUpload) {
                $uploadRes = uploadLpjFile($payload);
                if (!$uploadRes['ok']) {
                    echo json_encode(['success' => false, 'message' => $uploadRes['message']]);
                    break;
                }
                $fileUrl = formatLpjPreviewUrl($uploadRes['url']);
            }

            $idLog = 'LOG-' . time() . '-' . rand(10, 99);
            // Status persetujuan ditentukan server: hanya Admin yang boleh langsung menyetujui.
            // Laporan dari User selalu masuk antrean verifikasi Admin.
            $statusApproval = (isAdminRole($currentUser['role']) && ($payload['status_approval'] ?? '') === 'Disetujui')
                ? 'Disetujui'
                : 'Menunggu Persetujuan';
            $approvedBy = ($statusApproval === 'Disetujui') ? $currentUser['id_user'] : '';
            $approvedAt = ($statusApproval === 'Disetujui') ? date('Y-m-d H:i:s') : '';

            $stmtLog = $pdo->prepare("INSERT INTO realisasi_log (id_log, id_proker, id_departemen, tanggal_realisasi, jumlah_realisasi, anggaran_realisasi, file_lpj, catatan, created_by, status_approval, approved_by, approved_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmtLog->execute([
                $idLog,
                $idProker,
                $prokerData['id_departemen'],
                $tgl,
                $jumlah,
                $anggaran,
                $fileUrl,
                $catatan,
                $currentUser['id_user'],
                $statusApproval,
                $approvedBy,
                $approvedAt
            ]);

            // Hitung akumulasi realisasi
            $stmtAgg = $pdo->prepare("SELECT SUM(jumlah_realisasi) as total_jml, SUM(anggaran_realisasi) as total_anggaran FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'");
            $stmtAgg->execute([$idProker]);
            $agg = $stmtAgg->fetch();
            $totJml = (float)($agg['total_jml'] ?? 0);
            $totAngg = (float)($agg['total_anggaran'] ?? 0);
            $targetAngka = (float)($prokerData['target_angka'] ?? 0);

            if ($statusApproval === 'Disetujui') {
                $newStatus = ($totJml >= $targetAngka && $targetAngka > 0) ? 'Disetujui' : ($totJml > 0 ? 'Berjalan' : 'Belum Mulai');
                $pdo->prepare("UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, file_lpj = IF(? != '', ?, file_lpj), updated_at = NOW() WHERE id_proker = ?")
                    ->execute([$totJml, $totAngg, $newStatus, $fileUrl, $fileUrl, $idProker]);
            } else {
                // Menunggu Persetujuan: set proker status ke Menunggu Persetujuan
                $newStatus = 'Menunggu Persetujuan';
                $pdo->prepare("UPDATE proker SET status_proker = 'Menunggu Persetujuan', file_lpj = IF(? != '', ?, file_lpj), updated_at = NOW() WHERE id_proker = ?")
                    ->execute([$fileUrl, $fileUrl, $idProker]);

                // Notifikasi ke seluruh Admin
                $stmtDept = $pdo->prepare("SELECT nama_departemen FROM departemen WHERE id_departemen = ? LIMIT 1");
                $stmtDept->execute([$prokerData['id_departemen']]);
                $deptName = $stmtDept->fetchColumn() ?: $prokerData['id_departemen'];

                $adminStmt = $pdo->query("SELECT id_user FROM users WHERE role IN ('Admin', 'Super Admin') AND is_deleted = 'false'");
                $admins = $adminStmt->fetchAll();
                foreach ($admins as $adm) {
                    addNotification($pdo, $adm['id_user'], 'Persetujuan Proker', "Departemen {$deptName} mengajukan laporan realisasi untuk program '{$prokerData['nama_program']}'", 'warning');
                }
            }

            addAuditLog($pdo, $currentUser, 'Tambah Realisasi', 'Realisasi', "Input realisasi {$jumlah} untuk proker {$idProker}");
            echo json_encode([
                'success' => true,
                'message' => 'Laporan realisasi berhasil disimpan',
                'id_log' => $idLog,
                'file_url' => $fileUrl,
                'data' => [
                    'id_log' => $idLog,
                    'log' => [
                        'id_log' => $idLog,
                        'id_proker' => $idProker,
                        'id_departemen' => $prokerData['id_departemen'],
                        'tanggal_realisasi' => $tgl,
                        'tanggal_iso' => $tgl,
                        'jumlah_realisasi' => $jumlah,
                        'anggaran_realisasi' => $anggaran,
                        'file_lpj' => $fileUrl,
                        'catatan' => $catatan,
                        'status_approval' => $statusApproval,
                        'catatan_admin' => '',
                        'approved_by' => $approvedBy,
                        'approved_at' => $approvedAt
                    ],
                    'proker_update' => array_merge([
                        'id_proker' => $idProker,
                        'status_proker' => $newStatus,
                        'realisasi_angka' => $totJml,
                        'anggaran_realisasi' => $totAngg,
                        'file_lpj' => !empty($fileUrl) ? $fileUrl : $prokerData['file_lpj'],
                        'updated_at' => date('Y-m-d H:i:s')
                    ], getProkerScoreFieldsPHP($pdo, $idProker))
                ]
            ]);
            break;

        case 'updateRealisasiLog':
            $idLog = $payload['id_log'] ?? '';
            $idProker = $payload['id_proker'] ?? '';
            $jumlah = (float)($payload['jumlah_realisasi'] ?? 0);
            $anggaran = (float)($payload['anggaran_realisasi'] ?? 0);
            $catatan = sanitizeInput($payload['catatan'] ?? '');
            $tgl = $payload['tanggal_realisasi'] ?? date('Y-m-d');

            $logData = fetchRealisasiLogForUser($pdo, $currentUser, $idLog);
            if (!$logData) {
                echo json_encode(['success' => false, 'message' => 'Log realisasi tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }

            $fileUrl = formatLpjPreviewUrl($logData['file_lpj'] ?? '');
            $hasUpload = !empty($payload['fileData']) || !empty($payload['file_data']) || !empty($payload['fileName']) || !empty($payload['file_name']);
            if ($hasUpload) {
                $uploadRes = uploadLpjFile($payload);
                if (!$uploadRes['ok']) {
                    echo json_encode(['success' => false, 'message' => $uploadRes['message']]);
                    break;
                }
                $fileUrl = formatLpjPreviewUrl($uploadRes['url']);
            } elseif (!empty($payload['file_lpj'])) {
                $fileUrl = formatLpjPreviewUrl($payload['file_lpj']);
            }

            $statusApproval = (isAdminRole($currentUser['role'])) ? 'Disetujui' : 'Menunggu Persetujuan';
            $approvedBy = (isAdminRole($currentUser['role'])) ? $currentUser['id_user'] : '';
            $approvedAt = (isAdminRole($currentUser['role'])) ? date('Y-m-d H:i:s') : '';

            $pdo->prepare("UPDATE realisasi_log SET tanggal_realisasi = ?, jumlah_realisasi = ?, anggaran_realisasi = ?, file_lpj = ?, catatan = ?, status_approval = ?, catatan_admin = '', approved_by = ?, approved_at = ? WHERE id_log = ?")
                ->execute([$tgl, $jumlah, $anggaran, $fileUrl, $catatan, $statusApproval, $approvedBy, $approvedAt, $idLog]);

            // Hitung ulang realisasi & status proker dari log yang disetujui
            recalcProkerFromLogs($pdo, $logData['id_proker']);

            // Update status proker
            if ($statusApproval === 'Menunggu Persetujuan') {
                $pdo->prepare("UPDATE proker SET status_proker = 'Menunggu Persetujuan', file_lpj = IF(? != '', ?, file_lpj), updated_at = NOW() WHERE id_proker = ?")
                    ->execute([$fileUrl, $fileUrl, $logData['id_proker']]);

                // Notifikasi ke Admin
                $stmtP = $pdo->prepare("SELECT p.nama_program, d.nama_departemen FROM proker p LEFT JOIN departemen d ON p.id_departemen = d.id_departemen WHERE p.id_proker = ? LIMIT 1");
                $stmtP->execute([$logData['id_proker']]);
                $pInfo = $stmtP->fetch();
                $prkName = $pInfo['nama_program'] ?? $logData['id_proker'];
                $deptName = $pInfo['nama_departemen'] ?? $logData['id_departemen'];

                $adminStmt = $pdo->query("SELECT id_user FROM users WHERE role IN ('Admin', 'Super Admin') AND is_deleted = 'false'");
                $admins = $adminStmt->fetchAll();
                foreach ($admins as $adm) {
                    addNotification($pdo, $adm['id_user'], 'Persetujuan Proker', "Departemen {$deptName} memperbarui laporan realisasi untuk program '{$prkName}'", 'warning');
                }
            }

            addAuditLog($pdo, $currentUser, 'Update Realisasi', 'Realisasi', "Update log realisasi {$idLog}");
            echo json_encode([
                'success' => true,
                'message' => 'Laporan realisasi berhasil diperbarui',
                'id_log' => $idLog,
                'file_url' => $fileUrl,
                'data' => [
                    'id_log' => $idLog,
                    'id_proker' => $logData['id_proker'],
                    'id_departemen' => $logData['id_departemen'],
                    'tanggal_realisasi' => $tgl,
                    'tanggal_iso' => $tgl,
                    'jumlah_realisasi' => $jumlah,
                    'anggaran_realisasi' => $anggaran,
                    'file_lpj' => $fileUrl,
                    'catatan' => $catatan,
                    'status_approval' => $statusApproval,
                    'proker_update' => array_merge([
                        'id_proker' => $logData['id_proker'],
                        'status_proker' => $statusApproval,
                        'file_lpj' => $fileUrl,
                        'updated_at' => date('Y-m-d H:i:s')
                    ], getProkerScoreFieldsPHP($pdo, $logData['id_proker']))
                ]
            ]);
            break;

        case 'approveRealisasiLog':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berwenang']);
                break;
            }
            $idLog = $payload['id_log'] ?? '';
            $catatanAdmin = sanitizeInput($payload['catatan_admin'] ?? '');

            $stmtL = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_log = ? LIMIT 1");
            $stmtL->execute([$idLog]);
            $logData = $stmtL->fetch();
            if (!$logData) {
                echo json_encode(['success' => false, 'message' => 'Log realisasi tidak ditemukan']);
                break;
            }

            $pdo->prepare("UPDATE realisasi_log SET status_approval = 'Disetujui', catatan_admin = ?, approved_by = ?, approved_at = NOW() WHERE id_log = ?")
                ->execute([$catatanAdmin, $currentUser['id_user'], $idLog]);

            // Hitung ulang akumulasi realisasi proker
            $idProker = $logData['id_proker'];
            $stmtAgg = $pdo->prepare("SELECT SUM(jumlah_realisasi) as total_jml, SUM(anggaran_realisasi) as total_anggaran FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'");
            $stmtAgg->execute([$idProker]);
            $agg = $stmtAgg->fetch();

            $totJml = (float)($agg['total_jml'] ?? 0);
            $totAngg = (float)($agg['total_anggaran'] ?? 0);

            $stmtPend = $pdo->prepare("SELECT COUNT(*) FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Menunggu Persetujuan'");
            $stmtPend->execute([$idProker]);
            $hasPending = ((int)$stmtPend->fetchColumn()) > 0;

            $stmtP = $pdo->prepare("SELECT target_angka FROM proker WHERE id_proker = ?");
            $stmtP->execute([$idProker]);
            $targetAngka = (float)($stmtP->fetchColumn() ?? 0);

            if ($hasPending) {
                $newStatus = 'Menunggu Persetujuan';
            } else if ($totJml >= $targetAngka && $targetAngka > 0) {
                $newStatus = 'Disetujui';
            } else if ($totJml > 0) {
                $newStatus = 'Berjalan';
            } else {
                $newStatus = 'Belum Mulai';
            }

            $pdo->prepare("UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$totJml, $totAngg, $newStatus, $idProker]);

            addNotification($pdo, $logData['created_by'], 'Realisasi Disetujui', "Laporan realisasi untuk proker telah disetujui Admin.", 'success');
            echo json_encode([
                'success' => true,
                'message' => 'Realisasi berhasil disetujui',
                'data' => [
                    'id_log' => $idLog,
                    'id_proker' => $idProker,
                    'status_approval' => 'Disetujui',
                    'catatan_admin' => $catatanAdmin,
                    'proker_update' => array_merge([
                        'id_proker' => $idProker,
                        'realisasi_angka' => $totJml,
                        'anggaran_realisasi' => $totAngg,
                        'status_proker' => $newStatus,
                        'updated_at' => date('Y-m-d H:i:s')
                    ], getProkerScoreFieldsPHP($pdo, $idProker))
                ]
            ]);
            break;

        case 'rejectRealisasiLog':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berwenang']);
                break;
            }
            $idLog = $payload['id_log'] ?? '';
            $catatanAdmin = sanitizeInput($payload['catatan_admin'] ?? '');

            $stmtL = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_log = ? LIMIT 1");
            $stmtL->execute([$idLog]);
            $logData = $stmtL->fetch();
            if (!$logData) {
                echo json_encode(['success' => false, 'message' => 'Log realisasi tidak ditemukan']);
                break;
            }

            $pdo->prepare("UPDATE realisasi_log SET status_approval = 'Ditolak', catatan_admin = ?, approved_by = ?, approved_at = NOW() WHERE id_log = ?")
                ->execute([$catatanAdmin, $currentUser['id_user'], $idLog]);

            // Hitung ulang status proker
            $idProker = $logData['id_proker'];
            $stmtAgg = $pdo->prepare("SELECT SUM(jumlah_realisasi) as total_jml, SUM(anggaran_realisasi) as total_anggaran FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'");
            $stmtAgg->execute([$idProker]);
            $agg = $stmtAgg->fetch();
            $totJml = (float)($agg['total_jml'] ?? 0);
            $totAngg = (float)($agg['total_anggaran'] ?? 0);

            $stmtPend = $pdo->prepare("SELECT COUNT(*) FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Menunggu Persetujuan'");
            $stmtPend->execute([$idProker]);
            $hasPending = ((int)$stmtPend->fetchColumn()) > 0;

            $stmtP = $pdo->prepare("SELECT target_angka FROM proker WHERE id_proker = ?");
            $stmtP->execute([$idProker]);
            $targetAngka = (float)($stmtP->fetchColumn() ?? 0);

            if ($hasPending) {
                $newStatus = 'Menunggu Persetujuan';
            } else if ($totJml >= $targetAngka && $targetAngka > 0) {
                $newStatus = 'Disetujui';
            } else if ($totJml > 0) {
                $newStatus = 'Berjalan';
            } else {
                $newStatus = 'Ditolak';
            }

            $pdo->prepare("UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, catatan_admin = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$totJml, $totAngg, $newStatus, $catatanAdmin, $idProker]);

            addNotification($pdo, $logData['created_by'], 'Realisasi Ditolak', "Laporan realisasi ditolak oleh Admin. Catatan: {$catatanAdmin}", 'warning');
            echo json_encode([
                'success' => true,
                'message' => 'Realisasi telah ditolak',
                'data' => [
                    'id_log' => $idLog,
                    'id_proker' => $idProker,
                    'status_approval' => 'Ditolak',
                    'catatan_admin' => $catatanAdmin,
                    'proker_update' => array_merge([
                        'id_proker' => $idProker,
                        'realisasi_angka' => $totJml,
                        'anggaran_realisasi' => $totAngg,
                        'status_proker' => $newStatus,
                        'catatan_admin' => $catatanAdmin,
                        'updated_at' => date('Y-m-d H:i:s')
                    ], getProkerScoreFieldsPHP($pdo, $idProker))
                ]
            ]);
            break;

        case 'deleteRealisasiLog':
            $idLog = $payload['id_log'] ?? '';
            $logData = fetchRealisasiLogForUser($pdo, $currentUser, $idLog);
            if (!$logData) {
                echo json_encode(['success' => false, 'message' => 'Log realisasi tidak ditemukan atau bukan milik departemen Anda']);
                break;
            }

            $pdo->prepare("DELETE FROM realisasi_log WHERE id_log = ?")->execute([$idLog]);

            // Hitung ulang akumulasi proker jika data yang dihapus sudah disetujui sebelumnya
            $idProker = $logData['id_proker'];
            $stmtAgg = $pdo->prepare("SELECT SUM(jumlah_realisasi) as total_jml, SUM(anggaran_realisasi) as total_anggaran FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'");
            $stmtAgg->execute([$idProker]);
            $agg = $stmtAgg->fetch();
            $totJml = (float)($agg['total_jml'] ?? 0);
            $totAngg = (float)($agg['total_anggaran'] ?? 0);

            $stmtPend = $pdo->prepare("SELECT COUNT(*) FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Menunggu Persetujuan'");
            $stmtPend->execute([$idProker]);
            $hasPending = ((int)$stmtPend->fetchColumn()) > 0;

            $stmtP = $pdo->prepare("SELECT target_angka FROM proker WHERE id_proker = ?");
            $stmtP->execute([$idProker]);
            $targetAngka = (float)($stmtP->fetchColumn() ?? 0);

            if ($hasPending) {
                $newStatus = 'Menunggu Persetujuan';
            } else if ($totJml >= $targetAngka && $targetAngka > 0) {
                $newStatus = 'Disetujui';
            } else if ($totJml > 0) {
                $newStatus = 'Berjalan';
            } else {
                $newStatus = 'Belum Mulai';
            }

            $pdo->prepare("UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, updated_at = NOW() WHERE id_proker = ?")
                ->execute([$totJml, $totAngg, $newStatus, $idProker]);

            echo json_encode([
                'success' => true,
                'message' => 'Log realisasi berhasil dihapus',
                'data' => [
                    'id_log' => $idLog,
                    'id_proker' => $idProker,
                    'proker_update' => array_merge([
                        'id_proker' => $idProker,
                        'realisasi_angka' => $totJml,
                        'anggaran_realisasi' => $totAngg,
                        'status_proker' => $newStatus,
                        'updated_at' => date('Y-m-d H:i:s')
                    ], getProkerScoreFieldsPHP($pdo, $idProker))
                ]
            ]);
            break;

        // ==========================================
        // DEPARTEMEN & USERS OPERATIONS (ADMIN)
        // ==========================================
        case 'addDepartemen':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $idDept = 'dept_' . time();
            $stmtDept = $pdo->prepare("INSERT INTO departemen (id_departemen, nama_departemen, id_ketua) VALUES (?, ?, ?)");
            $stmtDept->execute([$idDept, sanitizeInput($payload['nama_departemen'] ?? ''), sanitizeInput($payload['id_ketua'] ?? '')]);
            addAuditLog($pdo, $currentUser, 'Tambah Departemen', 'Departemen', "Menambahkan: {$payload['nama_departemen']}");
            echo json_encode(['success' => true, 'message' => 'Departemen berhasil ditambahkan', 'id_departemen' => $idDept]);
            break;

        case 'editDepartemen':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $pdo->prepare("UPDATE departemen SET nama_departemen = ?, id_ketua = ? WHERE id_departemen = ?")
                ->execute([sanitizeInput($payload['nama_departemen'] ?? ''), sanitizeInput($payload['id_ketua'] ?? ''), $payload['id_departemen'] ?? '']);
            echo json_encode(['success' => true, 'message' => 'Departemen berhasil diubah']);
            break;

        case 'deleteDepartemen':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $idDept = $payload['id_departemen'] ?? '';
            $stmtC = $pdo->prepare("SELECT COUNT(*) FROM proker WHERE id_departemen = ? AND is_deleted = 'false'");
            $stmtC->execute([$idDept]);
            if ((int)$stmtC->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'message' => 'Departemen tidak dapat dihapus karena masih memiliki program kerja aktif']);
                break;
            }
            $pdo->prepare("DELETE FROM departemen WHERE id_departemen = ?")->execute([$idDept]);
            addAuditLog($pdo, $currentUser, 'Hapus Departemen', 'Departemen', "Menghapus departemen: {$idDept}");
            echo json_encode(['success' => true, 'message' => 'Departemen berhasil dihapus']);
            break;

        case 'addUser':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $email = strtolower(trim($payload['email'] ?? ''));
            // Cek duplikasi email
            $stmtCek = $pdo->prepare("SELECT id_user FROM users WHERE LOWER(email) = ?");
            $stmtCek->execute([$email]);
            if ($stmtCek->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Email atau Username sudah terdaftar']);
                break;
            }

            $idUser = 'u_' . time();
            $rawPass = !empty($payload['pin']) ? $payload['pin'] : generateRandomPin();
            if (!preg_match('/^\d{6}$/', $rawPass)) {
                echo json_encode(['success' => false, 'message' => 'PIN harus tepat 6 digit angka']);
                break;
            }
            $hashPass = hashUserPassword($rawPass);
            $newRole = normalizeUserRole($payload['role'] ?? 'User');
            $newDept = ($newRole === 'User') ? ($payload['id_departemen'] ?? '') : '';

            $stmtAddU = $pdo->prepare("INSERT INTO users (id_user, nama_lengkap, email, pin_hash, role, id_departemen, email_notifikasi, is_deleted) VALUES (?, ?, ?, ?, ?, ?, ?, 'false')");
            $stmtAddU->execute([
                $idUser,
                sanitizeInput($payload['nama_lengkap'] ?? ''),
                $email,
                $hashPass,
                $newRole,
                $newDept,
                sanitizeInput($payload['email_notifikasi'] ?? '')
            ]);

            addAuditLog($pdo, $currentUser, 'Tambah Pengguna', 'Users', "Menambahkan user: {$email}");
            echo json_encode(['success' => true, 'message' => 'Pengguna berhasil ditambahkan', 'id_user' => $idUser, 'data' => ['pin_awal' => $rawPass]]);
            break;

        case 'resetUserPin':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $idUser = $payload['id_user'] ?? '';
            $newPin = generateRandomPin();
            $hash = hashUserPassword($newPin);
            $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id_user = ?")->execute([$hash, $idUser]);
            $pdo->prepare("DELETE FROM user_sessions WHERE id_user = ?")->execute([$idUser]);
            addAuditLog($pdo, $currentUser, 'Reset Password', 'Users', "Reset password user: {$idUser}");
            echo json_encode(['success' => true, 'message' => 'Password pengguna berhasil direset', 'data' => ['pin_baru' => $newPin]]);
            break;

        case 'editUser':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $idUser = $payload['id_user'] ?? '';
            $nama = sanitizeInput($payload['nama_lengkap'] ?? '');
            $email = strtolower(trim($payload['email'] ?? ''));
            $emailNotif = trim($payload['email_notifikasi'] ?? '');
            $role = normalizeUserRole($payload['role'] ?? 'User');
            $idDept = ($role === 'User') ? ($payload['id_departemen'] ?? '') : '';

            $pdo->prepare("UPDATE users SET nama_lengkap = ?, email = ?, email_notifikasi = ?, role = ?, id_departemen = ? WHERE id_user = ?")
                ->execute([$nama, $email, $emailNotif, $role, $idDept, $idUser]);

            addAuditLog($pdo, $currentUser, 'Edit Pengguna', 'User', "Memperbarui pengguna: {$idUser}");
            echo json_encode([
                'success' => true,
                'message' => 'Pengguna berhasil diperbarui',
                'data' => [
                    'id_user' => $idUser,
                    'nama_lengkap' => $nama,
                    'email' => $email,
                    'email_notifikasi' => $emailNotif,
                    'role' => $role,
                    'id_departemen' => $idDept
                ]
            ]);
            break;

        case 'deleteUser':
        case 'softDeleteUser':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $pdo->prepare("UPDATE users SET is_deleted = 'true' WHERE id_user = ?")->execute([$payload['id_user'] ?? '']);
            $pdo->prepare("DELETE FROM user_sessions WHERE id_user = ?")->execute([$payload['id_user'] ?? '']);
            echo json_encode(['success' => true, 'message' => 'Pengguna berhasil dihapus']);
            break;

        case 'restoreUser':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $pdo->prepare("UPDATE users SET is_deleted = 'false' WHERE id_user = ?")->execute([$payload['id_user'] ?? '']);
            echo json_encode(['success' => true, 'message' => 'Pengguna berhasil dipulihkan']);
            break;

        case 'duplicateProker':
            $idProker = $payload['id_proker'] ?? '';
            $stmtP = $pdo->prepare("SELECT * FROM proker WHERE id_proker = ? LIMIT 1");
            $stmtP->execute([$idProker]);
            $src = $stmtP->fetch();
            if (!$src) {
                echo json_encode(['success' => false, 'message' => 'Proker sumber tidak ditemukan']);
                break;
            }
            if ($currentUser['role'] === 'User' && $src['id_departemen'] !== $currentUser['id_departemen']) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $newId = 'PROK-' . time() . '-' . rand(10, 99);
            $namaBaru = sanitizeInput($payload['nama_program'] ?? ($src['nama_program'] . ' (Salinan)'));
            $pdo->prepare("INSERT INTO proker (id_proker, id_departemen, nama_program, target_angka, satuan_target, realisasi_angka, anggaran_rencana, anggaran_realisasi, status_proker, file_lpj, catatan_admin, tanggal_mulai, tanggal_selesai, jadwal_rencana, mode_jadwal, kategori_target, is_deleted, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, 0, 'Belum Mulai', '', '', ?, ?, ?, ?, ?, 'false', NOW())")
                ->execute([
                    $newId,
                    $src['id_departemen'],
                    $namaBaru,
                    $src['target_angka'],
                    $src['satuan_target'],
                    $src['anggaran_rencana'],
                    $src['tanggal_mulai'],
                    $src['tanggal_selesai'],
                    $src['jadwal_rencana'],
                    $src['mode_jadwal'],
                    $src['kategori_target']
                ]);
            addAuditLog($pdo, $currentUser, 'Duplikasi Proker', 'Proker', "Duplikasi proker {$idProker} menjadi {$newId}");
            $skorDuplikat = getProkerScoreFieldsPHP($pdo, $newId);
            echo json_encode([
                'success' => true,
                'message' => 'Proker berhasil diduplikasi',
                'data' => array_merge([
                    'id_proker' => $newId,
                    'id_departemen' => $src['id_departemen'],
                    'nama_program' => $namaBaru,
                    'target_angka' => (float)$src['target_angka'],
                    'satuan_target' => $src['satuan_target'],
                    'realisasi_angka' => 0,
                    'anggaran_rencana' => (float)$src['anggaran_rencana'],
                    'anggaran_realisasi' => 0,
                    'status_proker' => 'Belum Mulai',
                    'file_lpj' => '',
                    'catatan_admin' => '',
                    'tanggal_mulai' => $src['tanggal_mulai'],
                    'tanggal_selesai' => $src['tanggal_selesai'],
                    'jadwal_rencana' => !empty($src['jadwal_rencana']) ? json_decode($src['jadwal_rencana'], true) : [],
                    'mode_jadwal' => $src['mode_jadwal'],
                    'kategori_target' => $src['kategori_target'],
                    'is_deleted' => 'false',
                    'updated_at' => date('Y-m-d H:i:s')
                ], $skorDuplikat)
            ]);
            break;

        case 'bulkImportUsers':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $csv = $payload['csv_data'] ?? '';
            $lines = preg_split('/\r\n|\r|\n/', trim($csv));
            if (count($lines) < 2) {
                echo json_encode(['success' => false, 'message' => 'Data CSV kosong atau tidak valid']);
                break;
            }
            $header = str_getcsv(array_shift($lines));
            $header = array_map(function($h) { return strtolower(trim($h)); }, $header);
            $idxNama = array_search('nama_lengkap', $header);
            $idxEmail = array_search('email', $header);
            $idxRole = array_search('role', $header);
            $idxDept = array_search('id_departemen', $header);
            $idxNotif = array_search('email_notifikasi', $header);

            if ($idxNama === false || $idxEmail === false) {
                echo json_encode(['success' => false, 'message' => 'Format CSV tidak valid. Kolom nama_lengkap dan email wajib ada']);
                break;
            }

            $imported = 0;
            $skipped = 0;
            $defaultHash = hashUserPassword(generateRandomPin());
            $stmtCekEmail = $pdo->prepare("SELECT id_user FROM users WHERE LOWER(email) = ? LIMIT 1");
            $stmtIns = $pdo->prepare("INSERT INTO users (id_user, nama_lengkap, email, pin_hash, role, id_departemen, email_notifikasi, is_deleted) VALUES (?, ?, ?, ?, ?, ?, ?, 'false')");

            foreach ($lines as $line) {
                if (empty(trim($line))) continue;
                $row = str_getcsv($line);
                $nama = sanitizeInput($row[$idxNama] ?? '');
                $email = strtolower(trim($row[$idxEmail] ?? ''));
                if (empty($nama) || empty($email)) continue;
                $stmtCekEmail->execute([$email]);
                if ($stmtCekEmail->fetch()) {
                    $skipped++;
                    continue;
                }
                $role = ($idxRole !== false) ? normalizeUserRole($row[$idxRole] ?? 'User') : 'User';
                $idDept = ($role === 'User' && $idxDept !== false) ? trim($row[$idxDept] ?? '') : '';
                $emailNotif = ($idxNotif !== false) ? trim($row[$idxNotif] ?? '') : '';
                $idUser = 'u_' . time() . '_' . rand(100, 999);

                $stmtIns->execute([$idUser, $nama, $email, $defaultHash, $role, $idDept, $emailNotif]);
                $imported++;
            }
            addAuditLog($pdo, $currentUser, 'Import Pengguna', 'Users', "Import {$imported} pengguna via CSV, {$skipped} dilewati (email sudah ada)");
            echo json_encode(['success' => true, 'message' => "Berhasil mengimpor {$imported} pengguna, {$skipped} dilewati karena email sudah terdaftar"]);
            break;

        case 'bulkImportProker':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $csv = $payload['csv_data'] ?? '';
            $lines = preg_split('/\r\n|\r|\n/', trim($csv));
            if (count($lines) < 2) {
                echo json_encode(['success' => false, 'message' => 'Data CSV kosong atau tidak valid']);
                break;
            }
            $header = str_getcsv(array_shift($lines));
            $header = array_map(function($h) { return strtolower(trim($h)); }, $header);
            $idxDept = array_search('id_departemen', $header);
            $idxNama = array_search('nama_program', $header);
            $idxTarget = array_search('target_angka', $header);
            $idxSatuan = array_search('satuan_target', $header);
            $idxAnggaran = array_search('anggaran_rencana', $header);
            $idxKat = array_search('kategori_target', $header);

            if ($idxDept === false || $idxNama === false) {
                echo json_encode(['success' => false, 'message' => 'Format CSV tidak valid. Kolom id_departemen dan nama_program wajib ada']);
                break;
            }

            $imported = 0;
            $stmtIns = $pdo->prepare("INSERT INTO proker (id_proker, id_departemen, nama_program, target_angka, satuan_target, realisasi_angka, anggaran_rencana, anggaran_realisasi, status_proker, file_lpj, catatan_admin, tanggal_mulai, tanggal_selesai, jadwal_rencana, mode_jadwal, kategori_target, is_deleted, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, 0, 'Belum Mulai', '', '', '', '', '[]', 'rentang', ?, 'false', NOW())");

            foreach ($lines as $line) {
                if (empty(trim($line))) continue;
                $row = str_getcsv($line);
                $idDept = trim($row[$idxDept] ?? '');
                $nama = sanitizeInput($row[$idxNama] ?? '');
                if (empty($idDept) || empty($nama)) continue;
                $target = ($idxTarget !== false) ? (float)($row[$idxTarget] ?? 0) : 0;
                $satuan = ($idxSatuan !== false) ? sanitizeInput($row[$idxSatuan] ?? '') : '';
                $anggaran = ($idxAnggaran !== false) ? (float)($row[$idxAnggaran] ?? 0) : 0;
                $kat = ($idxKat !== false && in_array(ucfirst(strtolower(trim($row[$idxKat]))), ['Primer', 'Umum'])) ? ucfirst(strtolower(trim($row[$idxKat]))) : 'Umum';
                $idProker = 'PROK-' . time() . '-' . rand(100, 999);

                $stmtIns->execute([$idProker, $idDept, $nama, $target, $satuan, $anggaran, $kat]);
                $imported++;
            }
            addAuditLog($pdo, $currentUser, 'Import Proker', 'Proker', "Import {$imported} proker via CSV");
            echo json_encode(['success' => true, 'message' => "Berhasil mengimpor {$imported} program kerja"]);
            break;

        // ==========================================
        // EVALUASI OPERATIONS
        // ==========================================
        case 'saveEvaluasi':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Hanya Admin yang berwenang mengisi evaluasi']);
                break;
            }
            $idEval = !empty($payload['id_evaluasi']) ? $payload['id_evaluasi'] : ('EVAL-' . time());
            $stmtEv = $pdo->prepare("INSERT INTO evaluasi (id_evaluasi, id_departemen, periode, nilai_soliditas, nilai_kolaborasi, catatan_pimpinan, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE nilai_soliditas = VALUES(nilai_soliditas), nilai_kolaborasi = VALUES(nilai_kolaborasi), catatan_pimpinan = VALUES(catatan_pimpinan), updated_at = NOW()");
            $stmtEv->execute([
                $idEval,
                $payload['id_departemen'] ?? '',
                $payload['periode'] ?? '',
                (int)($payload['nilai_soliditas'] ?? 0),
                (int)($payload['nilai_kolaborasi'] ?? 0),
                sanitizeInput($payload['catatan_pimpinan'] ?? '')
            ]);
            addAuditLog($pdo, $currentUser, 'Simpan Evaluasi', 'Evaluasi', "Menyimpan evaluasi periode: {$payload['periode']}");
            echo json_encode(['success' => true, 'message' => 'Evaluasi berhasil disimpan', 'id_evaluasi' => $idEval]);
            break;

        case 'deleteEvaluasi':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
                break;
            }
            $pdo->prepare("DELETE FROM evaluasi WHERE id_evaluasi = ?")->execute([$payload['id_evaluasi'] ?? '']);
            echo json_encode(['success' => true, 'message' => 'Evaluasi berhasil dihapus']);
            break;

        // ==========================================
        // NOTIFIKASI & LOGS
        // ==========================================
        case 'getNotifSummary':
            $stmtN = $pdo->prepare("SELECT * FROM notifikasi WHERE id_user = ? ORDER BY created_at DESC LIMIT 30");
            $stmtN->execute([$currentUser['id_user']]);
            $notifs = $stmtN->fetchAll();
            $unreadCount = 0;
            foreach ($notifs as &$n) {
                $n['dibaca'] = ($n['is_read'] === 'true');
                $n['waktu'] = $n['created_at'];
                if ($n['is_read'] === 'false') $unreadCount++;
            }
            $pendingCount = 0;
            if (isAdminRole($currentUser['role'])) {
                $pendingLogs = (int)$pdo->query("SELECT COUNT(*) FROM realisasi_log WHERE status_approval = 'Menunggu Persetujuan'")->fetchColumn();
                $pendingProker = (int)$pdo->query("SELECT COUNT(*) FROM proker WHERE status_proker = 'Menunggu Persetujuan' AND is_deleted = 'false'")->fetchColumn();
                $pendingCount = max($pendingLogs, $pendingProker);
            }
            echo json_encode([
                'success' => true,
                'data' => [
                    'role' => $currentUser['role'],
                    'pendingCount' => $pendingCount,
                    'unreadNotifCount' => $unreadCount,
                    'notifikasi' => $notifs
                ],
                'unreadCount' => $unreadCount,
                'notifications' => $notifs
            ]);
            break;

        case 'markNotifikasiDibaca':
            $idNotif = $payload['id_notif'] ?? '';
            $all = !empty($payload['all']) || $idNotif === 'all';
            if ($all) {
                $pdo->prepare("UPDATE notifikasi SET is_read = 'true' WHERE id_user = ?")->execute([$currentUser['id_user']]);
            } else {
                $pdo->prepare("UPDATE notifikasi SET is_read = 'true' WHERE id_notif = ? AND id_user = ?")->execute([$idNotif, $currentUser['id_user']]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'getLoginHistory':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $history = $pdo->query("SELECT * FROM login_history ORDER BY id DESC LIMIT 100")->fetchAll();
            echo json_encode(['success' => true, 'data' => $history]);
            break;

        case 'getMyLoginHistory':
            $stmt = $pdo->prepare("SELECT waktu_login, waktu_logout, status FROM login_history WHERE id_user = ? OR LOWER(email) = ? ORDER BY id DESC LIMIT 10");
            $stmt->execute([$currentUser['id_user'], strtolower($currentUser['email'] ?? '')]);
            $myHistory = $stmt->fetchAll();
            echo json_encode(['success' => true, 'data' => $myHistory]);
            break;

        case 'getAuditLog':
            if (!isSuperAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Khusus Super Admin']);
                break;
            }
            $audit = $pdo->query("SELECT * FROM audit_log ORDER BY id DESC LIMIT 100")->fetchAll();
            echo json_encode(['success' => true, 'data' => $audit]);
            break;

        // ==========================================
        // FITUR KETERCAPAIAN TARGET & EXPORT ACTIONS
        // ==========================================
        case 'getKetercapaianTarget':
            $filterYear = $payload['filterYear'] ?? $payload['tahun'] ?? $_GET['filterYear'] ?? $_GET['tahun'] ?? '';

            $depts = $pdo->query("SELECT * FROM departemen ORDER BY nama_departemen ASC")->fetchAll();

            if (isAdminRole($currentUser['role'])) {
                $stmtP = $pdo->query("SELECT * FROM proker WHERE is_deleted = 'false' ORDER BY id_proker DESC");
            } else {
                $stmtP = $pdo->prepare("SELECT * FROM proker WHERE id_departemen = ? AND is_deleted = 'false' ORDER BY id_proker DESC");
                $stmtP->execute([$currentUser['id_departemen']]);
            }
            $allProker = $stmtP->fetchAll();

            if (isAdminRole($currentUser['role'])) {
                $stmtL = $pdo->query("SELECT * FROM realisasi_log ORDER BY id_log DESC");
            } else {
                $stmtL = $pdo->prepare("SELECT * FROM realisasi_log WHERE id_departemen = ? ORDER BY id_log DESC");
                $stmtL->execute([$currentUser['id_departemen']]);
            }
            $allLogs = $stmtL->fetchAll();
            $logsByProker = [];
            foreach ($allLogs as $l) {
                $logsByProker[(string)$l['id_proker']][] = $l;
            }

            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = [
                    'id_departemen' => $d['id_departemen'],
                    'nama_departemen' => $d['nama_departemen'],
                    'target_umum' => 0.0,
                    'target_primer' => 0.0,
                    'realisasi_umum' => 0.0,
                    'realisasi_primer' => 0.0,
                    'scores_umum' => [],
                    'scores_primer' => [],
                    'base_scores_umum' => [],
                    'base_scores_primer' => [],
                    'count_umum' => 0,
                    'count_primer' => 0
                ];
            }

            foreach ($allProker as $p) {
                if (($p['is_deleted'] ?? 'false') === 'true') continue;
                if (!empty($filterYear)) {
                    $dateStr = $p['tanggal_mulai'] ?: ($p['tanggal_selesai'] ?: ($p['updated_at'] ?: ''));
                    if (!empty($dateStr)) {
                        $y = substr($dateStr, 0, 4);
                        if ($y !== (string)$filterYear) continue;
                    }
                }

                if (!INCLUDE_UNFINISHED && ($p['status_proker'] ?? '') !== 'Disetujui') {
                    continue;
                }

                $deptId = $p['id_departemen'] ?? '';
                if (!isset($deptMap[$deptId])) continue;

                $pLogs = $logsByProker[(string)$p['id_proker']] ?? [];
                $skor = hitungSkorProker($p, $pLogs);

                $kat = ($p['kategori_target'] ?? 'Umum') === 'Primer' ? 'Primer' : 'Umum';
                $tgt = (float)($p['target_angka'] ?? 0);
                $real = (float)($p['realisasi_angka'] ?? 0);

                if ($kat === 'Primer') {
                    $deptMap[$deptId]['target_primer'] += $tgt;
                    $deptMap[$deptId]['realisasi_primer'] += $real;
                    $deptMap[$deptId]['scores_primer'][] = $skor['nilai_akhir'];
                    $deptMap[$deptId]['base_scores_primer'][] = $skor['nilai_dasar'];
                    $deptMap[$deptId]['count_primer']++;
                } else {
                    $deptMap[$deptId]['target_umum'] += $tgt;
                    $deptMap[$deptId]['realisasi_umum'] += $real;
                    $deptMap[$deptId]['scores_umum'][] = $skor['nilai_akhir'];
                    $deptMap[$deptId]['base_scores_umum'][] = $skor['nilai_dasar'];
                    $deptMap[$deptId]['count_umum']++;
                }
            }

            $sumCapaianUmum = 0.0; $countDeptUmum = 0;
            $sumCapaianPrimer = 0.0; $countDeptPrimer = 0;
            $sumBaseUmum = 0.0; $countDeptBaseUmum = 0;
            $sumBasePrimer = 0.0; $countDeptBasePrimer = 0;

            $perDepartemen = [];
            foreach ($depts as $d) {
                $did = $d['id_departemen'];
                if ($currentUser['role'] === 'User' && $did !== $currentUser['id_departemen']) {
                    continue;
                }
                $item = $deptMap[$did];

                $capaianUmum = null;
                $baseUmum = null;
                if ($item['count_umum'] > 0) {
                    $capaianUmum = round(array_sum($item['scores_umum']) / $item['count_umum'], 1);
                    $sumCapaianUmum += min(100.0, $capaianUmum);
                    $countDeptUmum++;

                    $baseUmum = round(array_sum($item['base_scores_umum']) / $item['count_umum'], 1);
                    $sumBaseUmum += min(100.0, $baseUmum);
                    $countDeptBaseUmum++;
                }

                $capaianPrimer = null;
                $basePrimer = null;
                if ($item['count_primer'] > 0) {
                    $capaianPrimer = round(array_sum($item['scores_primer']) / $item['count_primer'], 1);
                    $sumCapaianPrimer += min(100.0, $capaianPrimer);
                    $countDeptPrimer++;

                    $basePrimer = round(array_sum($item['base_scores_primer']) / $item['count_primer'], 1);
                    $sumBasePrimer += min(100.0, $basePrimer);
                    $countDeptBasePrimer++;
                }

                $perDepartemen[] = [
                    'id_departemen' => $did,
                    'nama_departemen' => $d['nama_departemen'],
                    'target_umum' => $item['count_umum'] > 0 ? $item['target_umum'] : null,
                    'target_primer' => $item['count_primer'] > 0 ? $item['target_primer'] : null,
                    'realisasi_umum' => $item['realisasi_umum'],
                    'realisasi_primer' => $item['realisasi_primer'],
                    'nilai_dasar_umum' => $baseUmum,
                    'nilai_dasar_primer' => $basePrimer,
                    'capaian_umum' => $capaianUmum,
                    'capaian_primer' => $capaianPrimer,
                    'jumlah_proker_umum' => $item['count_umum'],
                    'jumlah_proker_primer' => $item['count_primer']
                ];
            }

            $rataCapaianUmum = $countDeptUmum > 0 ? round($sumCapaianUmum / $countDeptUmum, 1) : null;
            $rataCapaianPrimer = $countDeptPrimer > 0 ? round($sumCapaianPrimer / $countDeptPrimer, 1) : null;
            $rataDasarUmum = $countDeptBaseUmum > 0 ? round($sumBaseUmum / $countDeptBaseUmum, 1) : null;
            $rataDasarPrimer = $countDeptBasePrimer > 0 ? round($sumBasePrimer / $countDeptBasePrimer, 1) : null;

            echo json_encode([
                'success' => true,
                'data' => [
                    'per_departemen' => $perDepartemen,
                    'rata_capaian_umum' => $rataCapaianUmum,
                    'rata_capaian_primer' => $rataCapaianPrimer,
                    'rata_dasar_umum' => $rataDasarUmum,
                    'rata_dasar_primer' => $rataDasarPrimer
                ],
                'per_departemen' => $perDepartemen,
                'rata_capaian_umum' => $rataCapaianUmum,
                'rata_capaian_primer' => $rataCapaianPrimer
            ]);
            break;

        case 'exportKetercapaianToExcel':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin']);
                break;
            }

            $depts = $pdo->query("SELECT * FROM departemen ORDER BY nama_departemen ASC")->fetchAll();
            $allProker = $pdo->query("SELECT * FROM proker WHERE is_deleted = 'false' ORDER BY id_proker DESC")->fetchAll();
            $allLogs = $pdo->query("SELECT * FROM realisasi_log ORDER BY id_log DESC")->fetchAll();

            $logsByProker = [];
            foreach ($allLogs as $l) {
                $logsByProker[(string)$l['id_proker']][] = $l;
            }

            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = [
                    'id_departemen' => $d['id_departemen'],
                    'nama_departemen' => $d['nama_departemen'],
                    'target_umum' => 0.0,
                    'target_primer' => 0.0,
                    'realisasi_umum' => 0.0,
                    'realisasi_primer' => 0.0,
                    'scores_umum' => [],
                    'scores_primer' => [],
                    'base_scores_umum' => [],
                    'base_scores_primer' => [],
                    'count_umum' => 0,
                    'count_primer' => 0
                ];
            }

            foreach ($allProker as $p) {
                if (($p['is_deleted'] ?? 'false') === 'true') continue;
                if (!INCLUDE_UNFINISHED && ($p['status_proker'] ?? '') !== 'Disetujui') continue;

                $deptId = $p['id_departemen'] ?? '';
                if (!isset($deptMap[$deptId])) continue;

                $pLogs = $logsByProker[(string)$p['id_proker']] ?? [];
                $skor = hitungSkorProker($p, $pLogs);

                $kat = ($p['kategori_target'] ?? 'Umum') === 'Primer' ? 'Primer' : 'Umum';
                $tgt = (float)($p['target_angka'] ?? 0);
                $real = (float)($p['realisasi_angka'] ?? 0);

                if ($kat === 'Primer') {
                    $deptMap[$deptId]['target_primer'] += $tgt;
                    $deptMap[$deptId]['realisasi_primer'] += $real;
                    $deptMap[$deptId]['scores_primer'][] = $skor['nilai_akhir'];
                    $deptMap[$deptId]['base_scores_primer'][] = $skor['nilai_dasar'];
                    $deptMap[$deptId]['count_primer']++;
                } else {
                    $deptMap[$deptId]['target_umum'] += $tgt;
                    $deptMap[$deptId]['realisasi_umum'] += $real;
                    $deptMap[$deptId]['scores_umum'][] = $skor['nilai_akhir'];
                    $deptMap[$deptId]['base_scores_umum'][] = $skor['nilai_dasar'];
                    $deptMap[$deptId]['count_umum']++;
                }
            }

            $headers = [
                "Departemen",
                "Target Umum", "Realisasi Umum", "Jml Proker Umum", "Rata Dasar Umum (%)", "Capaian Umum (%)",
                "Target Primer", "Realisasi Primer", "Jml Proker Primer", "Rata Dasar Primer (%)", "Capaian Primer (%)"
            ];

            $rows = [];
            foreach ($depts as $d) {
                $item = $deptMap[$d['id_departemen']];
                $capaianUmum = $item['count_umum'] > 0 ? (round(array_sum($item['scores_umum']) / $item['count_umum'], 1) . '%') : '-';
                $baseUmum = $item['count_umum'] > 0 ? (round(array_sum($item['base_scores_umum']) / $item['count_umum'], 1) . '%') : '-';
                $capaianPrimer = $item['count_primer'] > 0 ? (round(array_sum($item['scores_primer']) / $item['count_primer'], 1) . '%') : '-';
                $basePrimer = $item['count_primer'] > 0 ? (round(array_sum($item['base_scores_primer']) / $item['count_primer'], 1) . '%') : '-';

                $rows[] = [
                    $d['nama_departemen'],
                    $item['count_umum'] > 0 ? $item['target_umum'] : '-',
                    $item['realisasi_umum'],
                    $item['count_umum'],
                    $baseUmum,
                    $capaianUmum,
                    $item['count_primer'] > 0 ? $item['target_primer'] : '-',
                    $item['realisasi_primer'],
                    $item['count_primer'],
                    $basePrimer,
                    $capaianPrimer
                ];
            }

            addAuditLog($pdo, $currentUser, 'Export Ketercapaian Excel', 'Export', "Export ketercapaian target ke Excel (" . count($rows) . " data)");
            $stamp = date('Ymd_Hi');
            echo json_encode([
                'success' => true,
                'data' => [
                    'title' => 'Laporan Ketercapaian Target Umum dan Primer',
                    'filename' => 'Ketercapaian_Target_' . $stamp,
                    'sheetName' => 'Ketercapaian',
                    'orientation' => 'landscape',
                    'headers' => $headers,
                    'rows' => sanitizeExportRows($rows)
                ]
            ]);
            break;

        case 'exportProkerToExcel':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin']);
                break;
            }

            $depts = $pdo->query("SELECT id_departemen, nama_departemen FROM departemen")->fetchAll();
            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = $d['nama_departemen'];
            }

            $filterDept = $payload['id_departemen'] ?? $_GET['id_departemen'] ?? '';
            if (!empty($filterDept)) {
                $stmtP = $pdo->prepare("SELECT * FROM proker WHERE is_deleted = 'false' AND id_departemen = ? ORDER BY id_proker DESC");
                $stmtP->execute([$filterDept]);
            } else {
                $stmtP = $pdo->query("SELECT * FROM proker WHERE is_deleted = 'false' ORDER BY id_proker DESC");
            }
            $prokerData = $stmtP->fetchAll();

            $allLogs = $pdo->query("SELECT * FROM realisasi_log ORDER BY id_log DESC")->fetchAll();
            $logsByProker = [];
            foreach ($allLogs as $l) {
                $logsByProker[(string)$l['id_proker']][] = $l;
            }

            $headers = [
                "ID Proker", "Departemen", "Nama Program Kerja", "Kategori Target",
                "Nilai Dasar", "Penalti Waktu", "Nilai Akhir", "Status Ketepatan", "Hari Terlambat",
                "Target Angka", "Satuan Target",
                "Realisasi Angka", "% Capaian",
                "Anggaran Rencana (Rp)", "Anggaran Realisasi (Rp)", "Serapan (%)",
                "Status", "Tanggal Mulai", "Tanggal Selesai", "Mode Jadwal",
                "File LPJ", "Terakhir Diperbarui"
            ];

            $rows = [];
            foreach ($prokerData as $p) {
                $pid = (string)$p['id_proker'];
                $pLogs = $logsByProker[$pid] ?? [];
                $skor = hitungSkorProker($p, $pLogs);

                $target = (float)($p['target_angka'] ?? 0);
                $realisasi = (float)($p['realisasi_angka'] ?? 0);
                $capaian = $target > 0 ? round(($realisasi / $target) * 100) : 0;
                $rencana = (float)($p['anggaran_rencana'] ?? 0);
                $real = (float)($p['anggaran_realisasi'] ?? 0);
                $serapan = $rencana > 0 ? round(($real / $rencana) * 100) : 0;

                $rows[] = [
                    $p['id_proker'],
                    $deptMap[$p['id_departemen']] ?? $p['id_departemen'],
                    $p['nama_program'],
                    $p['kategori_target'] ?? 'Umum',
                    $skor['nilai_dasar'],
                    $skor['penalti_waktu'],
                    $skor['nilai_akhir'],
                    $skor['status_ketepatan'],
                    $skor['hari_terlambat'],
                    $target,
                    $p['satuan_target'] ?? '',
                    $realisasi,
                    $capaian . '%',
                    $rencana,
                    $real,
                    $serapan . '%',
                    $p['status_proker'] ?? '',
                    $p['tanggal_mulai'] ?? '',
                    $p['tanggal_selesai'] ?? '',
                    $p['mode_jadwal'] ?? 'rentang',
                    $p['file_lpj'] ?? '',
                    $p['updated_at'] ?? ''
                ];
            }

            addAuditLog($pdo, $currentUser, 'Export Proker Excel', 'Export', "Export " . count($rows) . " data proker ke Excel");
            $stamp = date('Ymd_Hi');
            echo json_encode([
                'success' => true,
                'data' => [
                    'title' => 'Laporan Proker KPI Wahdah',
                    'filename' => 'Laporan_Proker_' . $stamp,
                    'sheetName' => 'Proker',
                    'orientation' => 'landscape',
                    'headers' => $headers,
                    'rows' => sanitizeExportRows($rows)
                ]
            ]);
            break;

        case 'exportProkerToPDF':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin']);
                break;
            }

            $depts = $pdo->query("SELECT id_departemen, nama_departemen FROM departemen")->fetchAll();
            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = $d['nama_departemen'];
            }

            $filterDept = $payload['id_departemen'] ?? $_GET['id_departemen'] ?? '';
            if (!empty($filterDept)) {
                $stmtP = $pdo->prepare("SELECT * FROM proker WHERE is_deleted = 'false' AND id_departemen = ? ORDER BY id_proker DESC");
                $stmtP->execute([$filterDept]);
            } else {
                $stmtP = $pdo->query("SELECT * FROM proker WHERE is_deleted = 'false' ORDER BY id_proker DESC");
            }
            $prokerData = $stmtP->fetchAll();

            $allLogs = $pdo->query("SELECT * FROM realisasi_log ORDER BY id_log DESC")->fetchAll();
            $logsByProker = [];
            foreach ($allLogs as $l) {
                $logsByProker[(string)$l['id_proker']][] = $l;
            }

            $headers = [
                "ID", "Departemen", "Program", "Kategori",
                "Nilai Dasar", "Penalti", "Nilai Akhir", "Status Ketepatan", "Hari Terlambat",
                "Target", "Realisasi", "Anggaran R/A", "Status"
            ];

            $rows = [];
            foreach ($prokerData as $p) {
                $pid = (string)$p['id_proker'];
                $pLogs = $logsByProker[$pid] ?? [];
                $skor = hitungSkorProker($p, $pLogs);

                $rows[] = [
                    $p['id_proker'],
                    $deptMap[$p['id_departemen']] ?? $p['id_departemen'],
                    $p['nama_program'],
                    $p['kategori_target'] ?? 'Umum',
                    $skor['nilai_dasar'],
                    $skor['penalti_waktu'],
                    $skor['nilai_akhir'],
                    $skor['status_ketepatan'],
                    $skor['hari_terlambat'],
                    $p['target_angka'] . ' ' . ($p['satuan_target'] ?? ''),
                    $p['realisasi_angka'],
                    ($p['anggaran_rencana'] ?? 0) . ' / ' . ($p['anggaran_realisasi'] ?? 0),
                    $p['status_proker'] ?? ''
                ];
            }

            addAuditLog($pdo, $currentUser, 'Export Proker PDF', 'Export', "Export laporan proker ke PDF (" . count($rows) . " data)");
            $stamp = date('Ymd_Hi');
            echo json_encode([
                'success' => true,
                'data' => [
                    'title' => 'Laporan Program Kerja',
                    'filename' => 'Laporan_Proker_' . $stamp,
                    'sheetName' => 'Proker',
                    'orientation' => 'landscape',
                    'headers' => $headers,
                    'rows' => sanitizeExportRows($rows)
                ]
            ]);
            break;

        case 'exportEvaluasiToExcel':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin']);
                break;
            }

            $depts = $pdo->query("SELECT id_departemen, nama_departemen FROM departemen")->fetchAll();
            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = $d['nama_departemen'];
            }

            $evalData = $pdo->query("SELECT * FROM evaluasi ORDER BY periode DESC")->fetchAll();
            $headers = [
                "ID Evaluasi", "Departemen", "Periode",
                "Nilai Soliditas (0-10)", "Nilai Kolaborasi (0-10)",
                "Rata-rata Nilai", "Catatan Pimpinan", "Terakhir Diperbarui"
            ];

            $rows = [];
            foreach ($evalData as $ev) {
                $soliditas = (float)($ev['nilai_soliditas'] ?? 0);
                $kolaborasi = (float)($ev['nilai_kolaborasi'] ?? 0);
                $rataRata = round(($soliditas + $kolaborasi) / 2, 1);
                $rows[] = [
                    $ev['id_evaluasi'],
                    $deptMap[$ev['id_departemen']] ?? $ev['id_departemen'],
                    $ev['periode'] ?? '',
                    $soliditas,
                    $kolaborasi,
                    $rataRata,
                    $ev['catatan_pimpinan'] ?? '',
                    $ev['updated_at'] ?? ''
                ];
            }

            addAuditLog($pdo, $currentUser, 'Export Evaluasi Excel', 'Export', "Export " . count($rows) . " data evaluasi ke Excel");
            $stamp = date('Ymd_Hi');
            echo json_encode([
                'success' => true,
                'data' => [
                    'title' => 'Laporan Evaluasi KPI Wahdah',
                    'filename' => 'Laporan_Evaluasi_' . $stamp,
                    'sheetName' => 'Evaluasi',
                    'orientation' => 'landscape',
                    'headers' => $headers,
                    'rows' => sanitizeExportRows($rows)
                ]
            ]);
            break;

        case 'exportEvaluasiToPDF':
            if (!isAdminRole($currentUser['role'])) {
                echo json_encode(['success' => false, 'message' => 'Akses ditolak: Hanya Admin']);
                break;
            }

            $depts = $pdo->query("SELECT id_departemen, nama_departemen FROM departemen")->fetchAll();
            $deptMap = [];
            foreach ($depts as $d) {
                $deptMap[$d['id_departemen']] = $d['nama_departemen'];
            }

            $evalData = $pdo->query("SELECT * FROM evaluasi ORDER BY periode DESC")->fetchAll();
            $headers = ["ID", "Departemen", "Periode", "Soliditas", "Kolaborasi", "Catatan"];

            $rows = [];
            foreach ($evalData as $ev) {
                $rows[] = [
                    $ev['id_evaluasi'],
                    $deptMap[$ev['id_departemen']] ?? $ev['id_departemen'],
                    $ev['periode'] ?? '',
                    (string)($ev['nilai_soliditas'] ?? ''),
                    (string)($ev['nilai_kolaborasi'] ?? ''),
                    $ev['catatan_pimpinan'] ?? ''
                ];
            }

            addAuditLog($pdo, $currentUser, 'Export Evaluasi PDF', 'Export', "Export laporan evaluasi ke PDF (" . count($rows) . " data)");
            $stamp = date('Ymd_Hi');
            echo json_encode([
                'success' => true,
                'data' => [
                    'title' => 'Laporan Evaluasi Kualitatif',
                    'filename' => 'Laporan_Evaluasi_' . $stamp,
                    'sheetName' => 'Evaluasi',
                    'orientation' => 'landscape',
                    'headers' => $headers,
                    'rows' => sanitizeExportRows($rows)
                ]
            ]);
            break;
        default:
            echo json_encode(['success' => false, 'message' => "Action '{$action}' tidak dikenal atau belum diimplementasikan"]);
            break;
    }
} catch (\Exception $e) {
    error_log('[KPI API] ' . $action . ': ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan pada server. Silakan coba lagi.'
    ]);
}
