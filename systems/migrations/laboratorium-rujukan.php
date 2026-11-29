<?php

return static function (PDO $pdo): void {
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $pdo->exec('CREATE TABLE IF NOT EXISTS mlite_lab_mitra (
        kode VARCHAR(32) PRIMARY KEY NOT NULL, nama VARCHAR(100) NOT NULL, aktif INTEGER NOT NULL DEFAULT 1
    )');
    foreach ([
        'jns_perawatan_lab' => ['mode_pelaksana' => "VARCHAR(12) NOT NULL DEFAULT 'internal'", 'kode_lab_mitra' => 'VARCHAR(32) DEFAULT NULL'],
        'periksa_lab' => [
            'mode_pelaksana' => "VARCHAR(12) NOT NULL DEFAULT 'internal'", 'kode_lab_mitra' => 'VARCHAR(32) DEFAULT NULL',
            'nama_lab_mitra' => 'VARCHAR(100) DEFAULT NULL', 'noorder_lab' => 'VARCHAR(15) DEFAULT NULL',
        ],
    ] as $table => $definitions) {
        $columns = $sqlite
            ? array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name')
            : array_column($pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_ASSOC), 'Field');
        foreach ($definitions as $column => $definition) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
            }
        }
    }
    if ($sqlite) {
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_periksa_lab_idx_lab_rujukan ON periksa_lab (mode_pelaksana, tgl_periksa, kode_lab_mitra)');
    } elseif (!$pdo->query("SHOW INDEX FROM periksa_lab WHERE Key_name = 'idx_lab_rujukan'")->fetch()) {
        $pdo->exec('CREATE INDEX idx_lab_rujukan ON periksa_lab (mode_pelaksana, tgl_periksa, kode_lab_mitra)');
    }
};
