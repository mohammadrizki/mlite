<?php

namespace Systems\Lib;

final class PrintLayout
{
    public const MAX_TOP_MM = 100;

    public const DOCUMENTS = [
        'surat_rujukan' => 'Surat Rujukan',
        'surat_sakit' => 'Surat Keterangan Sakit',
        'surat_sehat' => 'Surat Keterangan Sehat',
        'surat_perawatan' => 'Surat Keterangan Dalam Perawatan',
        'persetujuan_umum' => 'Persetujuan Umum',
        'clinical_pathway' => 'Clinical Pathway',
        'surat_pemesanan_obat' => 'Surat Pemesanan Obat dan BMHP',
        'laboratorium_hasil' => 'Hasil Laboratorium',
        'laboratorium_permintaan' => 'Permintaan Laboratorium',
        'radiologi_hasil' => 'Hasil Radiologi',
        'radiologi_permintaan' => 'Permintaan Radiologi',
        'resep' => 'Resep Elektronik',
        'telaah_resep' => 'Telaah Resep',
        'apotek_ralan_nota' => 'Nota Parsial Obat Rawat Jalan',
        'apotek_ranap_nota' => 'Nota Parsial Obat Rawat Inap',
        'laboratorium_nota' => 'Nota Parsial Laboratorium',
        'radiologi_nota' => 'Nota Parsial Radiologi',
        'kasir_rawat_jalan_billing' => 'Tagihan Rawat Jalan',
        'kasir_rawat_jalan_split' => 'Kuitansi Split Bill Rawat Jalan',
        'kasir_rawat_inap_billing' => 'Tagihan Rawat Inap',
        'kasir_rawat_inap_split' => 'Kuitansi Split Bill Rawat Inap',
        'penjualan_billing' => 'Tagihan Penjualan',
        'kasir_report' => 'Laporan Kasir Rawat Jalan',
        'kasir_obat_sales' => 'Laporan Penjualan Obat Rawat Jalan',
        'kasir_shift_report' => 'Rekap Shift Kasir Rawat Jalan',
        'buku_besar' => 'Laporan Buku Besar',
        'arus_kas' => 'Laporan Arus Kas',
        'jurnal_harian' => 'Laporan Jurnal Harian',
        'neraca' => 'Laporan Neraca',
        'audit_review' => 'Audit dan Review Rekam Medis',
        'penilaian_efektifitas' => 'Penilaian Efektivitas ERM',
        'penyakit_ralan' => 'Laporan Penyakit Rawat Jalan',
        'penyakit_ranap' => 'Laporan Penyakit Rawat Inap',
        'laporan_antrian' => 'Laporan Antrian Online',
        'laporan_tb' => 'Laporan Tuberkulosis',
        'laporan_tb_individual' => 'Laporan Individual Pasien Tuberkulosis',
        'pendonor' => 'Daftar Pendonor',
        'kunjungan_gigi' => 'Laporan Kunjungan Poli Gigi',
        'daftar_pasien' => 'Daftar Pasien',
        'kunjungan_igd' => 'Laporan Kunjungan IGD',
        'kunjungan_rawat_jalan' => 'Laporan Kunjungan Rawat Jalan',
        'daftar_pegawai' => 'Daftar Pegawai',
    ];

    public static function validTop($value): ?int
    {
        $top = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => self::MAX_TOP_MM],
        ]);
        return $top === false ? null : $top;
    }

    public static function profile(Settings $settings, string $document): array
    {
        $profile = json_decode($settings->get('print_layout', $document) ?? '', true);
        return [
            'preprinted' => ($profile['paper'] ?? null) === 'preprinted',
            'top_mm' => self::validTop($profile['top_mm'] ?? null) ?? 30,
        ];
    }

    public static function topMargin(Settings $settings, string $document): ?int
    {
        $profile = self::profile($settings, $document);
        return $profile['preprinted'] ? $profile['top_mm'] : null;
    }

    public static function pageCss(int $top): string
    {
        return "@page { margin-top: {$top}mm; }\n@page :first { margin-top: {$top}mm; }";
    }

    public static function logoBase64(string $relativePath): string
    {
        $uploads = realpath(UPLOADS);
        $file = realpath(BASE_DIR . '/' . ltrim($relativePath, '/'));
        if ($uploads === false || $file === false || !str_starts_with($file, $uploads . DIRECTORY_SEPARATOR)
            || !is_file($file) || !is_readable($file)) {
            return '';
        }

        return base64_encode(file_get_contents($file));
    }

    public static function render(string $html, Settings $settings, bool $electronic = false): string
    {
        if (!str_contains($html, '<!-- print-letterhead:')) {
            return $html;
        }

        $top = null;
        $html = preg_replace_callback(
            '~<!-- print-letterhead:([a-z_]+) -->(.*?)<!-- /print-letterhead -->~s',
            static function ($match) use ($settings, $electronic, &$top) {
                $margin = $electronic ? null : self::topMargin($settings, $match[1]);
                if ($margin === null) {
                    return $match[2];
                }

                $top = $margin;
                return '';
            },
            $html
        );

        if ($top === null) {
            return $html;
        }

        $css = '<style>' . self::pageCss($top)
            . ' @media print { body { margin-top: 0 !important; padding-top: 0 !important; } }</style>';

        $headEnd = stripos($html, '</head>');
        return $headEnd === false ? $css . $html : substr_replace($html, $css, $headEnd, 0);
    }
}
