<?php

return static function (\PDO $pdo): void {
    $sqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $columns = $sqlite
        ? array_column($pdo->query('PRAGMA table_info(pegawai)')->fetchAll(\PDO::FETCH_ASSOC), 'name')
        : array_column($pdo->query('SHOW COLUMNS FROM pegawai')->fetchAll(\PDO::FETCH_ASSOC), 'Field');

    foreach (['gol_darah' => 2, 'agama' => 12, 'stts_nikah' => 20] as $field => $length) {
        if (!in_array($field, $columns, true)) {
            $pdo->exec("ALTER TABLE pegawai ADD COLUMN `$field` VARCHAR($length) DEFAULT NULL");
        }
        $pdo->exec("UPDATE pegawai SET `$field` = (
            SELECT NULLIF(petugas.`$field`, '') FROM petugas WHERE petugas.nip = pegawai.nik
        ) WHERE pegawai.`$field` IS NULL AND EXISTS (
            SELECT 1 FROM petugas WHERE petugas.nip = pegawai.nik AND NULLIF(petugas.`$field`, '') IS NOT NULL
        )");
    }
};
