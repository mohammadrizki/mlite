<?php

return static function (PDO $pdo): void {
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $hasCategoryTable = $sqlite
        ? $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'mlite_lab_kategori'")->fetchColumn()
        : $pdo->query("SHOW TABLES LIKE 'mlite\_lab\_kategori'")->fetchColumn();
    $pdo->exec('CREATE TABLE IF NOT EXISTS mlite_lab_kategori (
        kode VARCHAR(32) PRIMARY KEY NOT NULL, nama VARCHAR(100) NOT NULL, aktif INTEGER NOT NULL DEFAULT 1,
        pernah_dipakai INTEGER NOT NULL DEFAULT 0
    )');
    $categoryColumns = $sqlite
        ? array_column($pdo->query('PRAGMA table_info(mlite_lab_kategori)')->fetchAll(PDO::FETCH_ASSOC), 'name')
        : array_column($pdo->query('SHOW COLUMNS FROM mlite_lab_kategori')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('pernah_dipakai', $categoryColumns, true)) {
        $pdo->exec('ALTER TABLE mlite_lab_kategori ADD COLUMN pernah_dipakai INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS mlite_lab_parameter (
        id_template INTEGER PRIMARY KEY NOT NULL, konfigurasi TEXT NOT NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS mlite_lab_layout (
        kd_jenis_prw VARCHAR(15) PRIMARY KEY NOT NULL, blok TEXT NOT NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS mlite_lab_final (
        no_rawat VARCHAR(17) NOT NULL, kd_jenis_prw VARCHAR(15) NOT NULL,
        tgl_periksa DATE NOT NULL, jam TIME NOT NULL, laporan LONGTEXT NOT NULL,
        waktu DATETIME NOT NULL, pengguna VARCHAR(100) NOT NULL,
        PRIMARY KEY (no_rawat, kd_jenis_prw, tgl_periksa, jam)
    )');

    if (!$sqlite) {
        foreach (['jns_perawatan_lab', 'periksa_lab'] as $table) {
            $column = $pdo->query("SHOW COLUMNS FROM $table LIKE 'kategori'")->fetch(PDO::FETCH_ASSOC);
            if (str_starts_with($column['Type'], 'enum(')) {
                $pdo->exec("ALTER TABLE $table MODIFY kategori VARCHAR(32) NOT NULL DEFAULT 'PK'");
            }
        }
        $value = $pdo->query("SHOW COLUMNS FROM detail_periksa_lab LIKE 'nilai'")->fetch(PDO::FETCH_ASSOC);
        if (str_starts_with($value['Type'], 'varchar(')) {
            $index = $pdo->query("SHOW INDEX FROM detail_periksa_lab WHERE Key_name = 'nilai'")->fetch();
            $drop = $index ? 'DROP INDEX nilai, ' : '';
            $pdo->exec("ALTER TABLE detail_periksa_lab {$drop}MODIFY nilai TEXT NOT NULL, ADD INDEX nilai (nilai(191))");
        }
    }

    $insert = $sqlite ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    if (!$hasCategoryTable) {
        $pdo->exec("$insert INTO mlite_lab_kategori (kode, nama, aktif) VALUES
            ('PK','Patologi Klinik',1), ('PA','Patologi Anatomi',1), ('MB','Mikrobiologi',1)");
    }
    $binary = $sqlite ? '' : 'BINARY ';
    foreach (['jns_perawatan_lab', 'periksa_lab'] as $table) {
        $pdo->exec("$insert INTO mlite_lab_kategori (kode, nama, aktif)
            SELECT DISTINCT kategori, kategori, 0 FROM $table WHERE kategori IS NOT NULL AND kategori <> ''");
        $pdo->exec("UPDATE mlite_lab_kategori SET pernah_dipakai = 1 WHERE {$binary}kode IN (SELECT {$binary}kategori FROM $table)");
    }
};
