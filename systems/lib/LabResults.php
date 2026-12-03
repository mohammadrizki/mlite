<?php

namespace Systems\Lib;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

final class LabResults
{
    public const KEY = ['no_rawat', 'kd_jenis_prw', 'tgl_periksa', 'jam'];
    public const TYPES = ['legacy' => 'Teks lama', 'number' => 'Kuantitatif', 'choice' => 'Kualitatif', 'text' => 'Deskriptif'];

    public const EXAM_TYPES = [
        'single' => 'Tunggal',
        'panel' => 'Panel Tarif Tunggal',
        'panel_item' => 'Panel Tarif per Parameter',
    ];

    public const EXAM_CLASSES = ['-', 'Rawat Jalan', 'Kelas 1', 'Kelas 2', 'Kelas 3', 'Kelas Utama', 'Kelas VIP', 'Kelas VVIP'];

    public function treatmentOrder(string $lock = ''): array
    {
        return $this->rows('SELECT kd_jenis_prw, nm_perawatan, tipe_pemeriksaan, urutan_laporan, kategori, kelas, format_nama FROM jns_perawatan_lab
            ORDER BY CASE WHEN urutan_laporan IS NULL THEN 1 ELSE 0 END, urutan_laporan, kd_jenis_prw' . $lock);
    }

    public static function validatePosition($value): ?int
    {
        if ($value === '' || $value === null) return null;
        $position = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($position === false) {
            throw new InvalidArgumentException('Urutan harus berupa bilangan bulat nol atau lebih.');
        }
        return $position;
    }

    public function lockTreatment(string $code): array
    {
        $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $treatment = $this->first('SELECT tipe_pemeriksaan, nm_perawatan, urutan_laporan, kategori, kelas, format_nama, kd_pj, status FROM jns_perawatan_lab WHERE kd_jenis_prw = ?' . $lock, [$code]);
        if (!$treatment) {
            throw new InvalidArgumentException('Tindakan tidak ditemukan. Muat ulang daftar.');
        }
        return $treatment;
    }

    public function assertExamParameterCount(string $type, int $count): void
    {
        if ($type === 'single' && $count !== 1) {
            throw new InvalidArgumentException('Tipe Tunggal memerlukan tepat satu parameter. Sesuaikan jumlah parameter sebelum menyimpan.');
        }
    }

    public function examinationName($value): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 80) {
            throw new InvalidArgumentException('Isi nama tindakan sampai 80 karakter.');
        }
        return trim($value);
    }

    public static function textFormat($format, string $text): string
    {
        if ($format === '' || $format === null) return '';
        if (!is_string($format) || strlen($format) !== mb_strlen($text) || !preg_match('/^[0-3]+$/D', $format)) {
            throw new InvalidArgumentException('Format teks tidak sesuai dengan isian. Periksa kembali teks sebelum menyimpan.');
        }
        return strspn($format, '0') === strlen($format) ? '' : $format;
    }

    public static function formatHtml(string $text, string $format = ''): string
    {
        $escape = static fn ($value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if (strlen($format) !== mb_strlen($text) || !preg_match('/^[0-3]+$/D', $format)) {
            return $escape($text);
        }

        $result = '';
        $offset = 0;
        preg_match_all('/0+|1+|2+|3+/', $format, $runs);
        foreach ($runs[0] as $run) {
            $chunk = $escape(mb_substr($text, $offset, strlen($run)));
            $style = (int) $run[0];
            if ($style & 1) $chunk = '<strong>' . $chunk . '</strong>';
            if ($style & 2) $chunk = '<em>' . $chunk . '</em>';
            $result .= $chunk;
            $offset += strlen($run);
        }
        return $result;
    }

    public function insertReportParameter(string $code, string $name, string $unit, $tariff, $position): int
    {
        $this->write("INSERT INTO template_laboratorium
            (kd_jenis_prw, Pemeriksaan, satuan, nilai_rujukan_ld, nilai_rujukan_la, nilai_rujukan_pd, nilai_rujukan_pa,
             bagian_rs, bhp, bagian_perujuk, bagian_dokter, bagian_laborat, biaya_item, urut)
            VALUES (?, ?, ?, '', '', '', '', 0, 0, 0, 0, 0, ?, ?)", [$code, $name, $unit, $tariff, $position]);
        return (int) $this->pdo->lastInsertId();
    }

    public function saveParameterPerformer(array $config, array $input, array $previous = []): array
    {
        $selection = $input['performer'] ?? ($previous['performer'] ?? 'default');
        if (!is_string($selection) || $selection === '') {
            throw new InvalidArgumentException('Pilih pengerjaan untuk parameter.');
        }
        if ($selection !== 'default') {
            if ($selection !== ($previous['performer'] ?? null)) {
                $this->performer([], $selection);
            }
            $config['performer'] = $selection;
        }
        return $config;
    }

    public const PANEL_TARIFFS = [
        'bagian_rs' => 'Bagian RS', 'bhp' => 'BHP', 'tarif_perujuk' => 'Jasa perujuk',
        'tarif_tindakan_dokter' => 'Jasa dokter', 'tarif_tindakan_petugas' => 'Jasa petugas',
        'kso' => 'KSO', 'menejemen' => 'Manajemen', 'total_byr' => 'Tarif',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function rows(string $sql, array $values = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function first(string $sql, array $values = []): ?array
    {
        return $this->rows($sql, $values)[0] ?? null;
    }

    public function write(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }

    public function store(string $table, string $key, string $field, $id, array $config): void
    {
        $conflict = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "ON CONFLICT ($key) DO UPDATE SET $field = excluded.$field"
            : "ON DUPLICATE KEY UPDATE $field = VALUES($field)";
        $this->write("INSERT INTO $table ($key, $field) VALUES (?, ?) $conflict", [$id, self::json($config)]);
    }

    public function partners(): array
    {
        return $this->rows('SELECT kode, nama, aktif FROM mlite_lab_mitra ORDER BY nama, kode');
    }

    public function performer(array $treatment, $selection = 'default'): array
    {
        if ($selection === 'default' || $selection === '') {
            $selection = ($treatment['mode_pelaksana'] ?? 'internal') === 'external'
                ? 'partner:' . ($treatment['kode_lab_mitra'] ?? '') : 'internal';
        }
        if ($selection === 'internal') {
            return ['mode_pelaksana' => 'internal', 'kode_lab_mitra' => null, 'nama_lab_mitra' => null];
        }
        $partner = is_string($selection) && str_starts_with($selection, 'partner:')
            ? $this->first('SELECT kode, nama FROM mlite_lab_mitra WHERE kode = ? AND aktif = 1', [substr($selection, 8)]) : null;
        if (!$partner) {
            throw new InvalidArgumentException('Pilih laboratorium eksternal yang aktif atau pilih Dikerjakan Sendiri.');
        }
        return ['mode_pelaksana' => 'external', 'kode_lab_mitra' => $partner['kode'], 'nama_lab_mitra' => $partner['nama']];
    }

    public const PARAMETER_TARIFFS = [
        'bagian_rs' => 'Bagian RS',
        'bhp' => 'BHP',
        'bagian_perujuk' => 'Tarif Perujuk',
        'bagian_dokter' => 'Tarif Dokter',
        'bagian_laborat' => 'Tarif Petugas',
        'kso' => 'KSO',
        'menejemen' => 'Manajemen',
        'biaya_item' => 'Tarif Total Item',
    ];

    public function reportParameter(int $id): array
    {
        $fields = implode(', ', array_keys(self::PARAMETER_TARIFFS));
        $row = $this->first("SELECT id_template, Pemeriksaan, satuan, urut, $fields FROM template_laboratorium WHERE id_template = ?", [$id]);
        return $row + ['mappings' => $this->parameterCommercial($id)];
    }

    public function parameterCommercial($id): array
    {
        $ss = $this->first('SELECT code, display, sampel_code, sampel_system, sampel_display FROM mlite_satu_sehat_mapping_lab WHERE id_template = ?', [$id]);
        $bpjs = $this->first('SELECT loinc_code, loinc_display FROM mlite_bpjs_emr_mapping_lab WHERE id_template = ?', [$id]);
        if (!empty($ss['code'])) {
            $ss['method'] = $this->first('SELECT Method FROM mlite_loinc_lab WHERE Code = ?', [$ss['code']])['Method'] ?? '';
        }
        if (!empty($bpjs['loinc_code'])) {
            $bpjs['method'] = $this->first('SELECT Method FROM mlite_loinc_lab WHERE Code = ?', [$bpjs['loinc_code']])['Method'] ?? '';
        }
        return ['ss' => $ss, 'bpjs' => $bpjs];
    }

    public function withSpecimenCandidates(array $rows): array
    {
        if (!$rows) return [];
        $codes = array_column($rows, 'Code');
        $querySlots = implode(',', array_fill(0, count($codes), '?'));
        $known = [];
        foreach ($this->rows("SELECT DISTINCT code, sampel_code, sampel_system, sampel_display
            FROM mlite_satu_sehat_mapping_lab WHERE system = 'http://loinc.org' AND code IN ($querySlots)
            AND sampel_code <> '' AND sampel_system <> '' AND sampel_display <> ''", $codes) as $mapping) {
            $code = $mapping['code'];
            unset($mapping['code']);
            $known[$code][] = $mapping;
        }

        // SATUSEHAT specimen terminology and HL7 IPS Results Specimen Type.
        // Match the LOINC System exactly. Related specimens cannot be substituted.
        $reference = [
            'bld' => ['119297000', 'Blood specimen'],
            'ser' => ['119364003', 'Serum specimen'],
            'plas' => ['119361006', 'Plasma specimen'],
            'ppp' => ['119362004', 'Platelet poor plasma specimen'],
            'urine' => ['122575003', 'Urine specimen'],
            'urine sed' => ['122567009', 'Urine sediment specimen'],
            'stool' => ['119339001', 'Stool specimen'],
            'bone mar' => ['119359002', 'Bone marrow specimen'],
        ];
        $referenceCandidate = static fn (array $entry): array => [
            'sampel_code' => $entry[0], 'sampel_system' => 'http://snomed.info/sct', 'sampel_display' => $entry[1],
        ];
        $aliases = [
            'darah' => ['blood specimen'],
            'feses' => ['stool specimen', 'fecal specimen'],
            'sperma' => ['semen specimen'],
            'sumsum tulang' => ['bone marrow specimen'],
            'urine' => ['urine specimen'],
            'urine 24 jam' => ['24 hour urine specimen', '24-hour urine specimen'],
        ];
        $terms = [];
        $lookups = [];
        foreach ($rows as $row) {
            $name = mb_strtolower(trim((string) ($row['Spesimen'] ?? '')));
            if ($name === '' || $name === '-') continue;
            $names = $aliases[$name] ?? [preg_match('/\bspecimen\b/u', $name) ? $name : $name . ' specimen'];
            foreach ($names as $term) {
                $lookups[$row['Code']][] = $term;
                $terms[$term] = $term;
                $terms[$term . ' (specimen)'] = $term . ' (specimen)';
            }
        }
        $master = [];
        if ($terms) {
            $querySlots = implode(',', array_fill(0, count($terms), '?'));
            foreach ($this->rows("SELECT kode, istilah FROM mlite_snomed WHERE LOWER(istilah) IN ($querySlots)", array_values($terms)) as $match) {
                $term = preg_replace('/ \(specimen\)$/D', '', mb_strtolower($match['istilah']));
                $master[$term][$match['kode']] = [
                    'sampel_code' => $match['kode'], 'sampel_system' => 'http://snomed.info/sct', 'sampel_display' => $match['istilah'],
                ];
            }
        }

        foreach ($rows as &$row) {
            $system = mb_strtolower(trim((string) ($row['System'] ?? '')));
            $name = mb_strtolower(trim((string) ($row['Spesimen'] ?? '')));
            $candidates = $known[$row['Code']] ?? [];
            $combined = in_array($system, ['ser/plas', 'ser/plas/bld'], true);
            if ($combined) {
                $systems = explode('/', $system);
                foreach ($systems as $part) {
                    $candidates[] = $referenceCandidate($reference[$part]);
                }
            } elseif ($system === 'urine' && $name === 'urine 24 jam') {
                $candidates[] = $referenceCandidate(['276833005', '24 hour urine sample']);
            } elseif (isset($reference[$system])) {
                $candidates[] = $referenceCandidate($reference[$system]);
            } elseif (!$candidates && $system === '') {
                foreach ($lookups[$row['Code']] ?? [] as $term) {
                    array_push($candidates, ...array_values($master[$term] ?? []));
                }
            }

            $unique = [];
            foreach ($candidates as $candidate) {
                $key = $candidate['sampel_system'] . '|' . $candidate['sampel_code'];
                $unique[$key] ??= $candidate;
            }
            $row['specimen_options'] = array_values($unique);
            $row['specimen'] = !$combined && count($unique) === 1 ? $row['specimen_options'][0] : null;
        }
        unset($row);
        return $rows;
    }

    public function saveLoinc(int $id, string $treatment, array $input): void
    {
        $existing = $this->parameterCommercial($id);
        foreach (['ss' => 'SATUSEHAT', 'bpjs' => 'BPJS EMR'] as $key => $label) {
            if (!isset($input[$key]) || !is_array($input[$key])) continue;
            $mapping = $input[$key];
            $code = is_string($mapping['code'] ?? null) ? trim($mapping['code']) : '';
            if ($code === '') continue;
            $previous = $existing[$key];
            $previousCode = $previous[$key === 'ss' ? 'code' : 'loinc_code'] ?? null;
            $catalog = $this->first('SELECT Code, Display FROM mlite_loinc_lab WHERE Code = ?', [$code]);
            if (!$catalog && $previousCode !== $code) {
                throw new InvalidArgumentException("Pilih kode LOINC $label yang ada di katalog.");
            }

            if ($key === 'ss') {
                $sample = [];
                foreach (['sampel_code' => 15, 'sampel_system' => 100, 'sampel_display' => 80] as $field => $limit) {
                    $value = is_string($mapping[$field] ?? null) ? trim($mapping[$field]) : ($previous[$field] ?? '');
                    if ($value === '' || mb_strlen($value) > $limit) {
                        throw new InvalidArgumentException('Lengkapi kode, sistem, dan nama spesimen SATUSEHAT sesuai batas kolom.');
                    }
                    $sample[] = $value;
                }
                if (mb_strlen($code) > 15) {
                    throw new InvalidArgumentException('Kode SATUSEHAT melebihi panjang kolom.');
                }
                $display = mb_substr($catalog['Display'] ?? $previous['display'] ?? $code, 0, 80);
                if ($previous) {
                    $this->write('UPDATE mlite_satu_sehat_mapping_lab SET code = ?, display = ?, sampel_code = ?, sampel_system = ?, sampel_display = ? WHERE id_template = ?',
                        [$code, $display, ...$sample, $id]);
                    if ($previousCode !== $code) {
                        $this->write("UPDATE mlite_satu_sehat_mapping_lab SET system = 'http://loinc.org' WHERE id_template = ?", [$id]);
                    }
                } else {
                    $this->write("INSERT INTO mlite_satu_sehat_mapping_lab (id_template, kd_jenis_prw, code, system, display, sampel_code, sampel_system, sampel_display)
                        VALUES (?, ?, ?, 'http://loinc.org', ?, ?, ?, ?)", [$id, $treatment, $code, $display, ...$sample]);
                }
            } else {
                $display = mb_substr($catalog['Display'] ?? $previous['loinc_display'] ?? $code, 0, 255);
                if ($previous) {
                    $this->write('UPDATE mlite_bpjs_emr_mapping_lab SET loinc_code = ?, loinc_display = ? WHERE id_template = ?', [$code, $display, $id]);
                } else {
                    $this->write('INSERT INTO mlite_bpjs_emr_mapping_lab (id_template, loinc_code, loinc_display) VALUES (?, ?, ?)', [$id, $code, $display]);
                }
            }
        }
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function parameter($id): array
    {
        $row = $this->first('SELECT konfigurasi FROM mlite_lab_parameter WHERE id_template = ?', [$id]);
        return $row ? json_decode($row['konfigurasi'], true, 512, JSON_THROW_ON_ERROR) :
            ['type' => 'legacy', 'options' => [], 'rules' => [], 'description' => ''];
    }

    public static function validateParameter(array $input): array
    {
        $type = $input['type'] ?? '';
        if (!is_string($type) || !isset(self::TYPES[$type])) {
            throw new InvalidArgumentException('Pilih jenis hasil.');
        }
        $options = [];
        if ($type === 'choice') {
            if (!is_string($input['options'] ?? null)) {
                throw new InvalidArgumentException('Masukkan pilihan kualitatif, satu per baris.');
            }
            foreach (preg_split('/\R/u', $input['options']) as $line) {
                $line = trim($line);
                if ($line !== '') {
                    if (mb_strlen($line) > 200) {
                        throw new InvalidArgumentException('Setiap pilihan kualitatif maksimal 200 karakter.');
                    }
                    $options[] = $line;
                }
            }
            $options = array_values(array_unique($options));
            if (!$options) {
                throw new InvalidArgumentException('Masukkan minimal satu pilihan kualitatif.');
            }
        }

        $rules = [];
        $submitted = $input['rules'] ?? [];
        if (!is_array($submitted) || array_values($submitted) !== $submitted) {
            throw new InvalidArgumentException('Daftar rujukan tidak valid.');
        }
        foreach ($submitted as $index => $rule) {
            $label = 'Rujukan ' . ($index + 1);
            if (!is_array($rule) || !is_string($rule['reference'] ?? null)) {
                throw new InvalidArgumentException("$label tidak valid.");
            }
            $sex = $rule['sex'] ?? '';
            $unit = $rule['unit'] ?? '';
            $min = filter_var($rule['min'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $max = ($rule['max'] ?? '') === '' ? null : filter_var($rule['max'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $reference = trim((string) ($rule['reference'] ?? ''));
            if (!in_array($sex, ['all', 'L', 'P'], true) || !in_array($unit, ['days', 'months', 'years'], true)
                || $min === false || $max === false || ($max !== null && $max <= $min) || $reference === '') {
                throw new InvalidArgumentException("$label belum lengkap atau batas umur atas tidak lebih besar dari batas bawah.");
            }
            if ($min > 100000 || ($max !== null && $max > 100000) || mb_strlen($reference) > 250) {
                throw new InvalidArgumentException("$label melebihi batas umur atau panjang teks rujukan.");
            }
            $current = compact('sex', 'unit', 'min', 'max', 'reference');
            foreach ($rules as $previous) {
                if ($previous['sex'] === $sex && !self::endsBefore($previous, $current) && !self::endsBefore($current, $previous)) {
                    throw new InvalidArgumentException("$label bertumpang tindih untuk kelompok jenis kelamin yang sama. Gunakan satuan yang sama bila batasnya berdekatan.");
                }
            }
            $rules[] = $current;
        }

        $description = $input['description'] ?? '';
        if (!is_string($description) || mb_strlen(trim($description)) > 500) {
            throw new InvalidArgumentException('Keterangan pengaturan maksimal 500 karakter.');
        }
        $description = trim($description);
        $method = $input['method'] ?? '';
        if (!is_string($method) || mb_strlen(trim($method)) > 200) {
            throw new InvalidArgumentException('Metode pemeriksaan maksimal 200 karakter.');
        }
        $method = trim($method);
        return compact('type', 'options', 'rules', 'description', 'method');
    }

    private static function endsBefore(array $left, array $right): bool
    {
        if ($left['max'] === null) {
            return false;
        }
        $leftMonths = $left['unit'] !== 'days';
        $rightMonths = $right['unit'] !== 'days';
        $max = $left['max'] * ($left['unit'] === 'years' ? 12 : 1);
        $min = $right['min'] * ($right['unit'] === 'years' ? 12 : 1);
        if ($leftMonths === $rightMonths) {
            return $max <= $min;
        }
        // Mixed day and calendar-month boundaries must stay disjoint for every date of birth.
        return ($leftMonths ? $max * 31 : $max) <= ($rightMonths ? $min * 28 : $min);
    }

    private static function date(?string $date): ?DateTimeImmutable
    {
        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date && $parsed->format('Y') !== '0000' ? $parsed : null;
    }

    public static function reference(array $parameter, array $row, array $patient, string $examDate): string
    {
        $birth = self::date($patient['tgl_lahir'] ?? null);
        $exam = self::date($examDate);
        $sex = $patient['jk'] ?? '';
        if ($birth && $exam && $exam >= $birth) {
            $age = $birth->diff($exam);
            $general = null;
            foreach ($parameter['rules'] as $rule) {
                $value = match ($rule['unit']) {
                    'days' => $age->days,
                    'months' => $age->y * 12 + $age->m,
                    'years' => $age->y,
                };
                if ($value >= $rule['min'] && ($rule['max'] === null || $value < $rule['max'])) {
                    if ($rule['sex'] === $sex) {
                        return $rule['reference'];
                    }
                    if ($rule['sex'] === 'all') {
                        $general = $rule['reference'];
                    }
                }
            }
            if ($general !== null) {
                return $general;
            }
            if (!$parameter['rules'] && $parameter['type'] === 'legacy' && in_array($sex, ['L', 'P'], true)) {
                $field = 'nilai_rujukan_' . strtolower($sex) . ($age->y < 16 ? 'a' : 'd');
                $old = trim((string) ($row[$field] ?? ''));
                if ($old !== '') {
                    return $old;
                }
            }
        }
        return 'Rujukan belum ditetapkan';
    }

    public static function value(array $parameter, string $value, string $field): string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        $limit = $field === 'keterangan' ? 60 : ($parameter['type'] === 'text' ? 16000 : 200);
        if (mb_strlen($value) > $limit || strlen($value) > 65535) {
            throw new InvalidArgumentException("Panjang isian maksimal $limit karakter.");
        }
        if ($field === 'keterangan' || $value === '') {
            return $value;
        }
        if ($parameter['type'] === 'number' && !preg_match('/^[+-]?(?:\d+(?:[.,]\d+)?|[.,]\d+)$/D', $value)) {
            throw new InvalidArgumentException('Isi angka desimal, misalnya 12,5.');
        }
        if ($parameter['type'] === 'choice' && !in_array($value, $parameter['options'], true)) {
            throw new InvalidArgumentException('Pilih hasil dari daftar parameter.');
        }
        return $value;
    }

    public function summary(array $exam, array $patient, array $details): array
    {
        $sample = $this->first('SELECT p.tgl_sampel, p.jam_sampel FROM permintaan_lab p
            JOIN permintaan_pemeriksaan_lab i ON i.noorder = p.noorder
            WHERE p.no_rawat = ? AND i.kd_jenis_prw = ? AND p.tgl_permintaan = ? AND p.jam_permintaan = ?
            ORDER BY p.noorder', self::key($exam));

        $date = $exam['tgl_periksa'];
        if ($sample && self::date($sample['tgl_sampel'] ?? null)) {
            $date = $sample['tgl_sampel'];
        }

        usort($details, static fn ($a, $b) => [$a['urut'] ?? PHP_INT_MAX, $a['id_template']] <=> [$b['urut'] ?? PHP_INT_MAX, $b['id_template']]);
        $parameters = [];
        foreach ($details as $row) {
            $parameter = $this->parameter($row['id_template']);
            $row['type'] = $parameter['type'];
            $row['name_format'] = $parameter['name_format'] ?? '';
            $row['unit_format'] = $parameter['unit_format'] ?? '';
            if (($exam['tipe_pemeriksaan'] ?? '') === 'single') $row['name_format'] = $exam['format_nama'] ?? '';
            $row['method'] = $parameter['method'] ?? '';
            $row['options'] = $parameter['options'];
            $row['reference'] = self::reference($parameter, $row, $patient, $date);
            $parameters[(int) $row['id_template']] = $row;
        }

        $blocks = self::blocks($parameters);
        $performer = $this->first('SELECT nama_lab_mitra FROM periksa_lab
            WHERE no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ? AND mode_pelaksana = ?', [...self::key($exam), 'external']);
        return [
            'name' => $exam['nm_perawatan'],
            'name_format' => $exam['format_nama'] ?? '',
            'report_order' => $exam['urutan_laporan'] ?? null,
            'external_lab' => $performer['nama_lab_mitra'] ?? '',
            'blocks' => $blocks,
            'parameters' => array_values($parameters),
        ];
    }

    public static function key(array $exam): array
    {
        return array_map(static fn ($field) => $exam[$field] ?? '', self::KEY);
    }

    public function final(array $exam): ?array
    {
        $row = $this->first('SELECT laporan, waktu, pengguna FROM mlite_lab_final WHERE no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ?', self::key($exam));
        return $row ? json_decode($row['laporan'], true, 512, JSON_THROW_ON_ERROR) + ['finalized_at' => $row['waktu']] : null;
    }

    public function lockExam(array $exam): bool
    {
        $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        return (bool) $this->first('SELECT no_rawat FROM periksa_lab WHERE no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ?' . $lock, self::key($exam));
    }

    private static function blocks(array $parameters): array
    {
        $blocks = [];
        foreach ($parameters as $row) {
            $type = $row['type'] === 'text' ? 'narrative' : 'table';
            $last = array_key_last($blocks);
            if ($last !== null && $blocks[$last]['type'] === $type) {
                $blocks[$last]['rows'][] = $row;
            } else {
                $blocks[] = ['type' => $type, 'title' => '', 'rows' => [$row]];
            }
        }
        return $blocks;
    }
}
