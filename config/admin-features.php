<?php

/*
|--------------------------------------------------------------------------
| Katalog fitur admin
|--------------------------------------------------------------------------
|
| Satu-satunya sumber daftar fitur admin. Developer menambah fitur di sini;
| admin System menyusun peran dari fitur-fitur ini lewat UI.
|
| Setiap fitur menghasilkan izin "<kunci>.<aksi>" (mis. safety.laporan-bahaya.view).
|   view   = lihat daftar & detail, export
|   manage = hapus, ubah status, tambah/ubah data master
|
| Kunci menu opsional: 'short' = label pendek bottom nav mobile, 'links' =
| tautan menu tambahan di bawah fitur yang sama, 'menu' => false = belum
| tampil di menu (halaman belum ada).
|
| Urutan fitur = urutan menu admin. Setelah mengubah file ini jalankan
| `php artisan admin:sync-permissions` (juga dijalankan setiap deploy).
|
*/

return [

    'domains' => [
        'safety' => 'K3 / Safety',
        'hr' => 'HR',
        'system' => 'Sistem',
    ],

    'features' => [
        // ── K3 / Safety ──────────────────────────────────────────────
        'safety.overview' => [
            'domain' => 'safety', 'label' => 'Ringkasan', 'href' => '/home',
            'icon' => 'ShieldCheck', 'actions' => ['view'],
        ],
        'safety.bugar-selamat' => [
            'domain' => 'safety', 'label' => 'Bugar Selamat', 'short' => 'Bugar', 'href' => '/admin/bugar-selamat',
            'icon' => 'HeartPulse', 'actions' => ['view', 'manage'],
        ],
        'safety.laporan-bahaya' => [
            'domain' => 'safety', 'label' => 'Laporan Bahaya', 'short' => 'Laporan', 'href' => '/admin/laporan-bahaya',
            'icon' => 'AlertTriangle', 'actions' => ['view', 'manage'],
        ],
        'safety.observasi' => [
            'domain' => 'safety', 'label' => 'Observasi', 'href' => '/admin/observasi-keselamatan',
            'icon' => 'ClipboardCheck', 'actions' => ['view', 'manage'],
        ],
        'safety.komunikasi-jsa' => [
            'domain' => 'safety', 'label' => 'Komunikasi JSA', 'href' => '/admin/komunikasi-jsa',
            'icon' => 'BookOpen', 'actions' => ['view', 'manage'],
        ],
        'safety.inspeksi' => [
            'domain' => 'safety', 'label' => 'Inspeksi', 'href' => '/admin/inspeksi-kantor',
            'match' => '/admin/inspeksi-', 'icon' => 'Building2', 'actions' => ['view', 'manage'],
        ],
        'safety.assessment' => [
            'domain' => 'safety', 'label' => 'Assessment', 'href' => '/admin/assessment',
            'icon' => 'GraduationCap', 'actions' => ['view', 'manage'],
            'links' => [
                ['label' => 'Lembar penilaian', 'href' => '/admin/assessment/feedback', 'icon' => 'ClipboardList'],
            ],
        ],
        'safety.question-bank' => [
            'domain' => 'safety', 'label' => 'Bank soal', 'href' => '/admin/assessment/questions',
            'icon' => 'FileQuestion', 'actions' => ['view', 'manage'],
        ],
        'safety.targets' => [
            'domain' => 'safety', 'label' => 'Target kinerja', 'href' => '/admin/targets',
            'icon' => 'Target', 'actions' => ['view', 'manage'],
        ],

        // ── HR ───────────────────────────────────────────────────────
        'hr.assessment' => [
            'domain' => 'hr', 'label' => 'Assessment', 'href' => '/admin/hr-assessment',
            'icon' => 'UserCheck', 'actions' => ['view', 'manage'],
        ],
        'hr.question-bank' => [
            'domain' => 'hr', 'label' => 'Bank soal', 'href' => '/admin/hr-assessment/questions',
            'icon' => 'FileQuestion', 'actions' => ['view', 'manage'],
        ],

        // ── Sistem ───────────────────────────────────────────────────
        'system.users' => [
            'domain' => 'system', 'label' => 'Pengguna', 'href' => '/admin/users',
            'icon' => 'Users', 'actions' => ['view', 'manage'],
        ],
        'system.sites' => [
            'domain' => 'system', 'label' => 'Site', 'href' => '/admin/sites',
            'icon' => 'MapPin', 'actions' => ['view', 'manage'],
        ],
        'system.roles' => [
            'domain' => 'system', 'label' => 'Peran admin', 'href' => '/admin/roles',
            'icon' => 'KeyRound', 'actions' => ['view', 'manage'],
        ],
    ],

    /*
     * Peran bawaan. Dibuat oleh admin:sync-permissions bila belum ada; isinya
     * hanya diisi saat pertama dibuat (setelah itu diatur admin lewat UI),
     * kecuali peran terkunci yang selalu memegang semua izin.
     */
    'super_admin_role' => 'Super Admin',

    'default_roles' => [
        'Super Admin' => [
            'description' => 'Akses penuh ke semua fitur, termasuk fitur baru.',
            'locked' => true,
            'features' => '*',
        ],
        'Safety' => [
            'description' => 'Semua fitur K3 / Safety.',
            'features' => 'safety.*',
        ],
        'HR' => [
            'description' => 'Semua fitur HR.',
            'features' => 'hr.*',
        ],
        'Sistem' => [
            'description' => 'Kelola pengguna dan site.',
            'features' => ['system.users', 'system.sites'],
        ],
    ],

];
