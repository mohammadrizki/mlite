<?php

return static function (PDO $pdo): void {
    $columns = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? array_column($pdo->query('PRAGMA table_info(jns_perawatan_lab)')->fetchAll(PDO::FETCH_ASSOC), 'name')
        : array_column($pdo->query('SHOW COLUMNS FROM jns_perawatan_lab')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('format_nama', $columns, true)) {
        $pdo->exec("ALTER TABLE jns_perawatan_lab ADD COLUMN format_nama VARCHAR(80) NOT NULL DEFAULT ''");
    }
};
