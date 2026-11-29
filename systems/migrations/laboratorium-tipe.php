<?php

return static function (PDO $pdo): void {
    $columns = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? array_column($pdo->query('PRAGMA table_info(jns_perawatan_lab)')->fetchAll(PDO::FETCH_ASSOC), 'name')
        : array_column($pdo->query('SHOW COLUMNS FROM jns_perawatan_lab')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('tipe_pemeriksaan', $columns, true)) {
        $pdo->exec('ALTER TABLE jns_perawatan_lab ADD COLUMN tipe_pemeriksaan VARCHAR(24) DEFAULT NULL');
    }
};
