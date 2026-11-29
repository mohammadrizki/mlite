<?php

return static function (PDO $pdo): void {
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $columns = $sqlite
        ? array_column($pdo->query('PRAGMA table_info(jns_perawatan_lab)')->fetchAll(PDO::FETCH_ASSOC), 'name')
        : array_column($pdo->query('SHOW COLUMNS FROM jns_perawatan_lab')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('urutan_laporan', $columns, true)) {
        $pdo->exec('ALTER TABLE jns_perawatan_lab ADD COLUMN urutan_laporan INTEGER DEFAULT NULL');
    }
};
