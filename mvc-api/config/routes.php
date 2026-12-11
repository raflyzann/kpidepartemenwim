<?php
/**
 * DAFTAR RUTE ACTION → CONTROLLER
 * --------------------------------
 * Aksi di sini sudah memakai arsitektur MVC baru.
 * Aksi yang TIDAK ada di sini otomatis diteruskan ke backend lama
 * (lihat app/Core/LegacyBridge.php). Jadi migrasi bisa dilakukan satu per satu.
 *
 * Format: 'action' => [ControllerClass::class, 'method', 'public' => false]
 */

use App\Controllers\AuthController;
use App\Controllers\DataController;
use App\Controllers\DepartemenController;
use App\Controllers\ProkerController;
use App\Controllers\RealisasiController;

return [
    'ping'                  => [AuthController::class, 'ping',              'public' => true],
    'login'                 => [AuthController::class, 'login',             'public' => true],
    'logout'                => [AuthController::class, 'logout'],
    'changeOwnPassword'     => [AuthController::class, 'changeOwnPassword'],

    'getAllData'            => [DataController::class, 'getAllData'],
    'getKetercapaianTarget' => [DataController::class, 'getKetercapaianTarget'],

    'addDepartemen'         => [DepartemenController::class, 'add'],
    'editDepartemen'        => [DepartemenController::class, 'edit'],
    'deleteDepartemen'      => [DepartemenController::class, 'delete'],

    'addProker'             => [ProkerController::class, 'add'],
    'editProker'            => [ProkerController::class, 'edit'],
    'editProkerTanggalRencana' => [ProkerController::class, 'editSchedule'],
    'deleteProker'          => [ProkerController::class, 'delete'],
    'softDeleteProker'      => [ProkerController::class, 'delete'],
    'restoreProker'         => [ProkerController::class, 'restore'],
    'approveProker'         => [ProkerController::class, 'approve'],
    'rejectProker'          => [ProkerController::class, 'reject'],
    'updateProkerRealisasi' => [ProkerController::class, 'updateStatus'],
    'duplicateProker'       => [ProkerController::class, 'duplicate'],
    'getRealisasiLogByProker' => [ProkerController::class, 'logs'],

    'addRealisasiLog'       => [RealisasiController::class, 'add'],
    'updateRealisasiLog'    => [RealisasiController::class, 'edit'],
    'approveRealisasiLog'   => [RealisasiController::class, 'approve'],
    'rejectRealisasiLog'    => [RealisasiController::class, 'reject'],
    'deleteRealisasiLog'    => [RealisasiController::class, 'delete'],
];
