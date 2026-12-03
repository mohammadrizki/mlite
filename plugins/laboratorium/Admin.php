<?php
namespace Plugins\Laboratorium;

use Systems\AdminModule;
use Systems\Lib\QRCode;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Admin extends AdminModule
{
  protected array $assign = [];

  protected function isBillingParsialEnabled()
  {
    $val = $this->settings->get('settings.billing_parsial');
    if ($val === null || $val === '') {
      return true;
    }
    return ((string) $val) === 'true';
  }

  protected function getParsialPaidMap($noRawat, $kelompok, $refModul)
  {
    try {
      $pdo = $this->core->db()->pdo();
      $stmt = $pdo->prepare("SELECT d.kd_jenis_prw, d.tgl_periksa, d.jam, d.status_periksa, SUM(d.jumlah_alokasi) AS total
        FROM mlite_billing_pembayaran_detail d
        INNER JOIN mlite_billing_pembayaran h ON h.id = d.pembayaran_id
        WHERE h.no_rawat = ? AND d.kelompok = ? AND d.ref_modul = ?
        GROUP BY d.kd_jenis_prw, d.tgl_periksa, d.jam, d.status_periksa");
      $stmt->execute([$noRawat, $kelompok, $refModul]);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      $map = [];
      foreach ($rows as $r) {
        $k = (string) ($r['kd_jenis_prw'] ?? '');
        $tgl = (string) ($r['tgl_periksa'] ?? '');
        $jam = (string) ($r['jam'] ?? '');
        $st = (string) ($r['status_periksa'] ?? '');
        if ($k === '' || $tgl === '' || $jam === '' || $st === '') {
          continue;
        }
        $map[$k.'|'.$tgl.'|'.$jam.'|'.$st] = (float) ($r['total'] ?? 0);
      }
      return $map;
    } catch (\Exception $e) {
      return [];
    }
  }

  protected function setOrderPaidStatusLab($noRawat, $kdJenisPrw, $status, $tglPeriksa, $jamPeriksa, $isPaid)
  {
    try {
      $noorder = $this->db('permintaan_lab')
        ->where('no_rawat', $noRawat)
        ->where('status', strtolower($status))
        ->where('tgl_permintaan', $tglPeriksa)
        ->where('jam_permintaan', $jamPeriksa)
        ->oneArray()['noorder'] ?? '';
      if ($noorder === '') {
        return;
      }
      $this->db('permintaan_pemeriksaan_lab')
        ->where('noorder', $noorder)
        ->where('kd_jenis_prw', $kdJenisPrw)
        ->save(['stts_bayar' => $isPaid ? 'Sudah Bayar' : 'Belum Bayar']);
    } catch (\Exception $e) {
    }
  }

  protected function getParsialHistory($noRawat)
  {
    try {
      $pdo = $this->core->db()->pdo();
      $stmt = $pdo->prepare("SELECT h.id, h.tgl_bayar, h.jam_bayar, h.metode, h.jumlah_bayar, h.id_user, h.keterangan
        FROM mlite_billing_pembayaran h
        INNER JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id = h.id
        WHERE h.no_rawat = ? AND d.kelompok = 'LAB' AND d.ref_modul = 'laboratorium'
        GROUP BY h.id
        ORDER BY h.tgl_bayar DESC, h.jam_bayar DESC, h.id DESC");
      $stmt->execute([(string) $noRawat]);
      return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
      return [];
    }
  }

  private function canReadLabMaster(): bool
  {
    $access = (string) $this->core->getUserInfo('access');
    return ($access === 'all' || in_array('master', explode(',', $access), true))
      && $this->core->checkPermission($this->core->getUserInfo('username'), 'can_read', 'master');
  }

  public function navigation()
  {
    $items = [
      'Daftar Kunjungan' => 'manage',
      'Rekap Rujukan Eksternal' => 'rekaprujukan',
    ];
    if ($this->canReadLabMaster()) {
      $items['Pengaturan Laboratorium'] = 'pengaturan';
    }
    return $items;
  }

  public function getPengaturan()
  {
    if (!$this->canReadLabMaster()) {
      http_response_code(403);
      exit('Anda tidak memiliki izin melihat pengaturan laboratorium.');
    }
    redirect(url([ADMIN, 'master', 'pengaturanlab']));
  }

  public function getRekapRujukan()
  {
    if (!$this->core->checkPermission($this->core->getUserInfo('username'), 'can_read', 'laboratorium')) {
      http_response_code(403);
      exit('Anda tidak memiliki izin melihat rekap laboratorium.');
    }
    $lab = $this->labResults();
    $filters = [
      'from' => is_string($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-01'),
      'to' => is_string($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d'),
      'partner' => is_string($_GET['partner'] ?? null) ? $_GET['partner'] : '',
      'treatment' => is_string($_GET['treatment'] ?? null) ? $_GET['treatment'] : '',
    ];
    $valid = $this->examDate($filters['from']) && $this->examDate($filters['to']) && $filters['from'] <= $filters['to'];
    $where = "e.mode_pelaksana = 'external' AND e.tgl_periksa BETWEEN ? AND ?";
    $values = [$filters['from'], $filters['to']];
    foreach (['partner' => 'kode_lab_mitra', 'treatment' => 'kd_jenis_prw'] as $key => $column) {
      if ($filters[$key] !== '') {
        $where .= " AND e.$column = ?";
        $values[] = $filters[$key];
      }
    }
    $partners = $lab->partners();
    $treatments = $lab->rows('SELECT kd_jenis_prw, nm_perawatan FROM jns_perawatan_lab ORDER BY nm_perawatan, kd_jenis_prw');
    $params = $filters + ['t' => $_SESSION['token'] ?? ''];
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $count = $valid ? (int) $lab->first("SELECT COUNT(*) AS total FROM periksa_lab e WHERE $where", $values)['total'] : 0;
    $page = min($page, max(1, (int) ceil($count / 50)));
    $offset = ($page - 1) * 50;
    $rows = $valid ? $lab->rows("SELECT e.tgl_periksa, e.jam, e.no_rawat, e.noorder_lab, e.kd_jenis_prw,
        j.nm_perawatan, e.kode_lab_mitra, e.nama_lab_mitra, e.biaya
      FROM periksa_lab e LEFT JOIN jns_perawatan_lab j ON j.kd_jenis_prw = e.kd_jenis_prw
      WHERE $where ORDER BY e.tgl_periksa DESC, e.jam DESC, e.no_rawat, e.kd_jenis_prw LIMIT 50 OFFSET $offset", $values) : [];
    $route = url() . '/' . ADMIN . '/laboratorium/rekaprujukan?';
    return $this->draw('rekap.rujukan.html', $this->tpl->noParse_array(htmlspecialchars_array([
      'valid' => $valid, 'filters' => $filters, 'partners' => $partners, 'treatments' => $treatments,
      'rows' => $rows, 'count' => $count, 'token' => $params['t'],
      'previous' => $page > 1 ? $route . http_build_query($params + ['page' => $page - 1]) : '',
      'next' => $page * 50 < $count ? $route . http_build_query($params + ['page' => $page + 1]) : '',
    ])));
  }

  public function apiList()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $columnIndex = $_GET['order'][0]['column'] ?? 0;
    $columnName = $_GET['columns'][$columnIndex]['data'] ?? 'no_rawat';
    $columnSortOrder = strtolower($_GET['order'][0]['dir'] ?? 'asc');

    $allowedColumns = ['no_reg', 'jam_reg', 'no_rkm_medis', 'kd_poli', 'kd_dokter', 'stts', 'status_bayar', 'kd_pj', 'nm_pasien', 'nm_dokter', 'nm_poli', 'png_jawab', 'no_rawat'];
    if (!in_array($columnName, $allowedColumns)) {
      $columnName = 'no_rawat';
    }
    if (!in_array($columnSortOrder, ['asc', 'desc'])) {
      $columnSortOrder = 'asc';
    }

    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_kunjungan = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_kunjungan_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');
    $status_periksa = $_GET['status_periksa'] ?? '';
    $type = $_GET['type'] ?? 'ralan';
    $status_bayar = $_GET['status_bayar'] ?? '';

    $params = [];
    if ($type == 'permintaan') {
      $sql = "SELECT permintaan_lab.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_lab 
                    JOIN reg_periksa ON permintaan_lab.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_lab.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_lab.tgl_permintaan BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa != '') {
        $sql .= " AND permintaan_lab.status = ?";
        $params[] = ucfirst(strtolower($status_periksa));
      }
    } elseif ($type == 'ranap') {
      $sql = "SELECT kamar_inap.*, reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM kamar_inap 
                    JOIN reg_periksa ON kamar_inap.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN kamar ON kamar_inap.kd_kamar = kamar.kd_kamar 
                    JOIN bangsal ON kamar.kd_bangsal = bangsal.kd_bangsal 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    LEFT JOIN dpjp_ranap ON dpjp_ranap.no_rawat = kamar_inap.no_rawat 
                    LEFT JOIN dokter ON dokter.kd_dokter = dpjp_ranap.kd_dokter 
                    LEFT JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
                    WHERE 1=1";

      if ($status_periksa == '') {
        $sql .= " AND kamar_inap.stts_pulang = '-'";
      }
      if ($status_periksa == 'belum') {
        $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
    } else {
      $sql = "SELECT reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM reg_periksa 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE reg_periksa.tgl_registrasi BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa == 'belum') {
        $sql .= " AND reg_periksa.stts = 'Belum'";
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND reg_periksa.stts = 'Sudah'";
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
      }
    }

    if (!empty($searchValue)) {
      $sql .= " AND (reg_periksa.no_rawat LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ?)";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    $sql .= " ORDER BY $columnName $columnSortOrder LIMIT $start, $length";

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
      foreach ($row as $key => $value) {
        if (is_string($value)) {
          $row[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
      }
      if ($type == 'ranap') {
        $dpjp_ranap = $this->db('dpjp_ranap')
          ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
          ->where('no_rawat', $row['no_rawat'])
          ->toArray();
        $row['dokter'] = htmlspecialchars_array($dpjp_ranap);
      }
    }
    unset($row);

    return [
      "status" => "success",
      "data" => $rows,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

  public function apiShow($no_rawat = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNoRawat($no_rawat);
    $row = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    if ($row) {
      return ['status' => 'success', 'data' => htmlspecialchars_array($row)];
    } else {
      return ['status' => 'error', 'message' => 'Not found'];
    }
  }

  public function apiSave()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['no_rkm_medis'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    $input['tgl_registrasi'] = $input['tgl_registrasi'] ?? date('Y-m-d');
    $input['jam_reg'] = $input['jam_reg'] ?? date('H:i:s');
    $input['kd_dokter'] = $input['kd_dokter'] ?? $this->settings->get('settings.pj_laboratorium');

    try {
      if (!$this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray()) {
        $input['status_lanjut'] = 'Ralan';
        $input['stts'] = 'Belum';
        $input['status_bayar'] = 'Belum Bayar';
        $input['p_jawab'] = $input['p_jawab'] ?? '-';
        $input['almt_pj'] = $input['almt_pj'] ?? '-';
        $input['hubunganpj'] = $input['hubunganpj'] ?? '-';

        $poliklinik = $this->db('poliklinik')->where('kd_poli', $this->settings('settings', 'laboratorium'))->oneArray();
        $input['biaya_reg'] = $poliklinik['registrasi'];

        $pasien = $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray();

        $birthDate = new \DateTime($pasien['tgl_lahir']);
        $today = new \DateTime("today");
        $umur_daftar = "0";
        $status_umur = 'Hr';
        if ($birthDate < $today) {
          $y = $today->diff($birthDate)->y;
          $m = $today->diff($birthDate)->m;
          $d = $today->diff($birthDate)->d;
          $umur_daftar = $d;
          $status_umur = "Hr";
          if ($y != '0') {
            $umur_daftar = $y;
            $status_umur = "Th";
          }
          if ($y == '0' && $m != '0') {
            $umur_daftar = $m;
            $status_umur = "Bl";
          }
        }

        $input['umurdaftar'] = $umur_daftar;
        $input['sttsumur'] = $status_umur;
        $input['status_poli'] = 'Lama';
        $input['kd_poli'] = $this->settings('settings', 'laboratorium');

        unset($input['kat']);
        $this->db('reg_periksa')->save($input);
        return ['status' => 'created', 'data' => htmlspecialchars_array($input)];
      } else {
        $updateData = [];
        if (isset($input['kd_dokter']))
          $updateData['kd_dokter'] = $input['kd_dokter'];
        if (isset($input['kd_pj']))
          $updateData['kd_pj'] = $input['kd_pj'];

        $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->update($updateData);
        return ['status' => 'updated', 'data' => htmlspecialchars_array($updateData)];
      }
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiUpdate($no_rawat = null)
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }

    $no_rawat = revertNoRawat($no_rawat);

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    try {
      $this->db('reg_periksa')->where('no_rawat', $no_rawat)->update($input);
      return ['status' => 'updated', 'data' => htmlspecialchars_array($input)];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiDelete($no_rawat = null)
  {
    $username = $this->core->checkAuth('DELETE');
    if (!$this->core->checkPermission($username, 'can_delete', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNoRawat($no_rawat);

    if (!$this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray()) {
      return ['status' => 'error', 'message' => 'No rawat not found'];
    }

    try {
      $this->db('reg_periksa')->where('no_rawat', $no_rawat)->delete();
      return ['status' => 'deleted', 'no_rawat' => $no_rawat];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiSaveDetail()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['kat']) || empty($input['no_rawat']) || empty($input['kd_jenis_prw'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    try {
      if ($input['kat'] == 'laboratorium') {
        $jns_perawatan = $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $input['kd_jenis_prw'])->oneArray();
        if (!$jns_perawatan) {
          return ['status' => 'error', 'message' => 'Tindakan laboratorium tidak ditemukan.'];
        }
        $performer = $this->labResults()->performer($jns_perawatan, $input['performer'] ?? 'default');
        for ($i = 0; $i < $input['jml_tindakan']; $i++) {
          $periksa_lab = $this->db('periksa_lab')
            ->save([
              'no_rawat' => $input['no_rawat'],
              'nip' => $input['nip'] ?? $this->core->getUserInfo('username', null, true),
              'kd_jenis_prw' => $input['kd_jenis_prw'],
              'tgl_periksa' => $input['tgl_perawatan'],
              'jam' => date('H:i:s', strtotime($input['jam_rawat'] . ' +' . $i . '0 seconds')),
              'dokter_perujuk' => $input['kode_provider'],
              'bagian_rs' => $jns_perawatan['bagian_rs'],
              'bhp' => $jns_perawatan['bhp'],
              'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
              'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
              'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
              'kso' => $jns_perawatan['kso'],
              'menejemen' => $jns_perawatan['menejemen'],
              'biaya' => $jns_perawatan['total_byr'],
              'kd_dokter' => $input['kd_dokter'] ?? $this->settings->get('settings.pj_laboratorium'),
              'status' => $input['status'],
              'kategori' => $jns_perawatan['kategori']
            ] + $performer);
        }
        if (isset($periksa_lab) && $periksa_lab) {
          $template_laboratorium = $this->db('template_laboratorium')->where('kd_jenis_prw', $input['kd_jenis_prw'])->toArray();
          foreach ($template_laboratorium as $row) {
            for ($i = 0; $i < $input['jml_tindakan']; $i++) {
              $this->db('detail_periksa_lab')
                ->save([
                  'no_rawat' => $input['no_rawat'],
                  'kd_jenis_prw' => $input['kd_jenis_prw'],
                  'tgl_periksa' => $input['tgl_perawatan'],
                  'jam' => date('H:i:s', strtotime($input['jam_rawat'] . ' +' . $i . '0 seconds')),
                  'id_template' => $row['id_template'],
                  'nilai' => '',
                  'nilai_rujukan' => $row['nilai_rujukan_ld'],
                  'keterangan' => '',
                  'bagian_rs' => $row['bagian_rs'],
                  'bhp' => $row['bhp'],
                  'bagian_perujuk' => $row['bagian_perujuk'],
                  'bagian_dokter' => $row['bagian_dokter'],
                  'bagian_laborat' => $row['bagian_laborat'],
                  'kso' => $row['kso'],
                  'menejemen' => $row['menejemen'],
                  'biaya_item' => $row['biaya_item']
                ]);
            }
          }
        }
        return ['status' => 'success', 'message' => 'Detail saved'];
      } else {
        return ['status' => 'error', 'message' => 'Category not supported'];
      }
    } catch (\InvalidArgumentException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiDeleteDetail()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_delete', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['no_rawat']) || empty($input['kd_jenis_prw']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    return $this->deleteLabExam($input);
  }

  public function apiSaveValidasi()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    return $this->validateLabOrder($input, $this->core->getUserInfo('username', null, true) ?: $username);
  }

  public function apiShowDetail($status = null, $no_rawat = null, $noorder = null)
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_read', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNorawat($no_rawat);
    $status = trim($status);

    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    $patient_info = [
      'nm_pasien' => $pasien['nm_pasien'] ?? '',
      'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
    ];

    try {
      $query = $this->db('permintaan_lab')
        ->join('permintaan_pemeriksaan_lab', 'permintaan_pemeriksaan_lab.noorder = permintaan_lab.noorder')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('permintaan_lab.no_rawat', $no_rawat);

      if ($noorder) {
        $query->where('permintaan_lab.noorder', $noorder);
      }

      $permintaan_lab = $query->toArray();

      return [
        'status' => 'success',
        'patient' => $patient_info,
        'data' => [
          'permintaan_lab' => htmlspecialchars_array($permintaan_lab)
        ]
      ];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiSaveNilai()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    return $this->saveLabResult($input, 'nilai');
  }

  public function apiSaveKeterangan()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'laboratorium')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    return $this->saveLabResult($input, 'keterangan');
  }

  public function anyManage($type = "ralan")
  {
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $status_bayar = '';
    $status_pulang = '';

    if (isset($_POST['periode_rawat_jalan'])) {
      $tgl_kunjungan = $_POST['periode_rawat_jalan'];
    }
    if (isset($_POST['periode_rawat_jalan_akhir'])) {
      $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
    }
    if (isset($_POST['status_periksa'])) {
      $status_periksa = $_POST['status_periksa'];
    }
    if (isset($_POST['status_bayar'])) {
      $status_bayar = $_POST['status_bayar'];
    }
    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_pulang, $status_bayar, $type);
    return $this->draw('manage.html', ['show_lab_settings' => $this->canReadLabMaster(), 'rawat_jalan' => htmlspecialchars_array($this->assign), 'lab_partners' => $this->tpl->noParse_array(htmlspecialchars_array(array_filter($this->labResults()->partners(), static fn($partner) => (int) $partner['aktif'] === 1))), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'type' => $type, 'no_rawat_baru' => '', 'no_reg_baru' => '']);
  }

  public function anyDisplay()
  {
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $status_bayar = '';
    $status_pulang = '';
    $type = htmlspecialchars(isset_or($_POST['status']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if (isset($_POST['periode_rawat_jalan'])) {
      $tgl_kunjungan = $_POST['periode_rawat_jalan'];
    }
    if (isset($_POST['periode_rawat_jalan_akhir'])) {
      $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
    }
    if (isset($_POST['status_periksa'])) {
      $status_periksa = $_POST['status_periksa'];
    }
    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_pulang, $status_bayar, $type);
    echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'type' => $type, 'no_rawat_baru' => '', 'no_reg_baru' => '']);
    exit();
  }

  public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa = '', $status_pulang = '', $status_bayar = '', $type = '')
  {
    $this->_addHeaderFiles();

    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');

    $params = [];
    $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";
    $params[] = $tgl_kunjungan;
    $params[] = $tgl_kunjungan_akhir;

    if ($status_periksa == 'belum') {
      $sql .= " AND reg_periksa.stts = 'Belum'";
    }
    if ($status_periksa == 'selesai') {
      $sql .= " AND reg_periksa.stts = 'Sudah'";
    }
    if ($status_periksa == 'lunas') {
      $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
    }

    if ($type == 'permintaan') {
      $sql = "SELECT permintaan_lab.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_lab 
                    JOIN reg_periksa ON permintaan_lab.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_lab.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_lab.tgl_permintaan BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa != '') {
        $sql .= " AND permintaan_lab.status = ?";
        $params[] = ucfirst(strtolower($status_periksa));
      }
    } elseif ($type == 'ranap') {
      $sql = "SELECT
              kamar_inap.*,
              reg_periksa.*,
              pasien.*,
              kamar.*,
              bangsal.*,
              penjab.*
            FROM
              kamar_inap,
              reg_periksa,
              pasien,
              kamar,
              bangsal,
              penjab
            WHERE
              kamar_inap.no_rawat=reg_periksa.no_rawat
            AND
              reg_periksa.no_rkm_medis=pasien.no_rkm_medis
            AND
              kamar_inap.kd_kamar=kamar.kd_kamar
            AND
              bangsal.kd_bangsal=kamar.kd_bangsal
            AND
              reg_periksa.kd_pj=penjab.kd_pj";
      $params = []; // Reset params for new query

      if ($status_periksa == '') {
        $sql .= " AND kamar_inap.stts_pulang = '-'";
      }
      if ($status_periksa == 'belum') {
        $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }

    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $this->assign['list'] = [];
    foreach ($rows as $row) {
      $dpjp_ranap = $this->db('dpjp_ranap')
        ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();
      $row['dokter'] = $dpjp_ranap;
      $this->assign['list'][] = $row;
    }

    if (isset($_POST['no_rawat'])) {
      $this->assign['reg_periksa'] = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();
      if ($type == 'permintaan') {
        $sql = "SELECT permintaan_lab.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_lab 
                    JOIN reg_periksa ON permintaan_lab.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_lab.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_lab.tgl_permintaan BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

        if ($status_periksa != '') {
          $sql .= " AND permintaan_lab.status = ?";
          $params[] = ucfirst(strtolower($status_periksa));
        }
      } elseif ($type == 'ranap') {
        $this->assign['kamar_inap'] = $this->db('kamar_inap')
          ->join('reg_periksa', 'reg_periksa.no_rawat=kamar_inap.no_rawat')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('dpjp_ranap', 'dpjp_ranap.no_rawat=kamar_inap.no_rawat')
          ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->where('kamar_inap.no_rawat', $_POST['no_rawat'])
          ->oneArray();
      }
    } else {
      $this->assign['reg_periksa'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => '',
        'p_jawab' => '',
        'almt_pj' => '',
        'hubunganpj' => '',
        'biaya_reg' => '',
        'stts' => '',
        'stts_daftar' => '',
        'status_lanjut' => '',
        'kd_pj' => '',
        'umurdaftar' => '',
        'sttsumur' => '',
        'status_bayar' => '',
        'status_poli' => '',
        'nm_pasien' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
      if ($type == 'permintaan') {
        $sql = "SELECT permintaan_lab.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_lab 
                    JOIN reg_periksa ON permintaan_lab.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_lab.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_lab.tgl_permintaan BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

        if ($status_periksa != '') {
          $sql .= " AND permintaan_lab.status = ?";
          $params[] = ucfirst(strtolower($status_periksa));
        }
      } elseif ($type == 'ranap') {
        $this->assign['reg_periksa'] = [
          'tgl_masuk' => date('Y-m-d'),
          'jam_masuk' => date('H:i:s'),
          'tgl_keluar' => date('Y-m-d'),
          'jam_keluar' => date('H:i:s'),
          'no_rkm_medis' => '',
          'nm_pasien' => '',
          'tgl_lahir' => '',
          'jk' => '',
          'alamat' => '',
          'no_tlp' => '',
          'no_rawat' => '',
          'no_reg' => '',
          'kd_dokter' => '',
          'kd_kamar' => '',
          'kd_pj' => '',
          'diagnosa_awal' => '',
          'diagnosa_akhir' => '',
          'stts_pulang' => '',
          'lama' => ''
        ];
      }
    }
  }

  public function anyForm()
  {

    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');
    if (isset($_POST['no_rawat'])) {
      $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $this->assign['reg_periksa'] = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      echo $this->draw('form.html', [
        'rawat_jalan' => htmlspecialchars_array($this->assign),
        'no_rawat_baru' => '',
        'no_reg_baru' => ''
      ]);
    } else {
      $this->assign['reg_periksa'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => '',
        'p_jawab' => '',
        'almt_pj' => '',
        'hubunganpj' => '',
        'biaya_reg' => '',
        'stts' => '',
        'stts_daftar' => '',
        'status_lanjut' => '',
        'kd_pj' => '',
        'umurdaftar' => '',
        'sttsumur' => '',
        'status_bayar' => '',
        'status_poli' => '',
        'nm_pasien' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
      echo $this->draw('form.html', [
        'rawat_jalan' => htmlspecialchars_array($this->assign),
        'no_rawat_baru' => '',
        'no_reg_baru' => ''
      ]);
    }
    exit();
  }

  public function anyStatusDaftar()
  {
    if (isset($_POST['no_rkm_medis'])) {
      $no_rkm_medis = htmlspecialchars($_POST['no_rkm_medis'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $rawat = $this->db('reg_periksa')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('status_bayar', 'Belum Bayar')
        ->limit(1)
        ->oneArray();
      if ($rawat) {
        $stts_daftar = "Transaki tanggal " . date('Y-m-d', strtotime($rawat['tgl_registrasi'])) . " belum diselesaikan";
        $stts_daftar_hidden = $stts_daftar;
        if ($this->settings->get('settings.cekstatusbayar') == 'false') {
          $stts_daftar_hidden = 'Lama';
        }
        $bg_status = 'text-danger';
      } else {
        $result = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        if ($result >= 1) {
          $stts_daftar = 'Lama';
          $bg_status = 'text-info';
          $stts_daftar_hidden = $stts_daftar;
        } else {
          $stts_daftar = 'Baru';
          $bg_status = 'text-success';
          $stts_daftar_hidden = $stts_daftar;
        }
      }
      echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($stts_daftar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'stts_daftar_hidden' => htmlspecialchars($stts_daftar_hidden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'bg_status' => htmlspecialchars($bg_status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
    } else {
      $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $rawat = $this->db('reg_periksa')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      echo $this->draw('stts.daftar.html', [
        'stts_daftar' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'stts_daftar_hidden' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'bg_status' => ''
      ]);
    }
    exit();
  }

  private function saveResponse(int $code, string $message, array $errors = []): void
  {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $code < 400 ? 'success' : 'error', 'message' => $message, 'errors' => $errors]);
    exit;
  }

  private function examDate(string $value): bool
  {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
      && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
  }

  private function examTime(string $value): bool
  {
    return (bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $value);
  }

  public function postSave()
  {
    $input = [];
    foreach (['no_rawat', 'no_reg', 'tgl_registrasi', 'jam_reg', 'no_rkm_medis', 'kd_dokter', 'kd_pj'] as $key) {
      $input[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    $editing = false;
    try {
      $visit = $input['no_rawat'] !== '' ? $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray() : null;
      $editing = ($_POST['registration_action'] ?? null) === 'update' ||
        (!isset($_POST['registration_action']) && $visit);
      $username = $this->core->getUserInfo('username');
      if (!$this->core->checkPermission($username, $editing ? 'can_update' : 'can_create', 'laboratorium')) {
        $this->saveResponse(403, 'Anda tidak memiliki izin untuk menyimpan pendaftaran laboratorium.');
      }
      $errors = [];
      if (!$this->db('dokter')->where('kd_dokter', $input['kd_dokter'])->oneArray()) {
        $errors['kd_dokter'] = 'Pilih dokter dari daftar. Hubungi admin jika daftar dokter kosong.';
      }
      if (!$this->db('penjab')->where('kd_pj', $input['kd_pj'])->oneArray()) {
        $errors['kd_pj'] = 'Pilih penjamin dari daftar. Hubungi admin jika pilihan belum tersedia.';
      }

      if ($editing) {
        if (!$visit || $visit['no_rkm_medis'] !== $input['no_rkm_medis']) {
          $this->saveResponse(409, 'Kunjungan tidak ditemukan untuk pasien ini. Buka kembali kunjungan dari daftar.');
        }
        if ($errors) {
          $this->saveResponse(422, 'Periksa pendaftaran laboratorium.', $errors);
        }
        $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->update([
          'kd_dokter' => $input['kd_dokter'],
          'kd_pj' => $input['kd_pj'],
        ]);
        $this->saveResponse(200, 'Pendaftaran laboratorium berhasil diperbarui.');
      }

      $patient = $input['no_rkm_medis'] !== ''
        ? $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray() : null;
      if (!$patient) {
        $errors['no_rkm_medis'] = 'Cari dan pilih pasien dari daftar hasil pencarian.';
      }
      if ($input['no_rawat'] === '' || strlen($input['no_rawat']) > 17) {
        $errors['no_rawat'] = 'Klik kolom No. Rawat untuk mengisi nomor kunjungan.';
      } elseif ($visit) {
        $errors['no_rawat'] = 'No. Rawat sudah digunakan. Klik kolom No. Rawat untuk mengambil nomor baru.';
      }
      if ($input['no_reg'] === '' || strlen($input['no_reg']) > 8) {
        $errors['no_reg'] = 'Klik kolom No. Reg untuk mengisi nomor pendaftaran.';
      }
      if (!$this->examDate($input['tgl_registrasi'])) {
        $errors['tgl_registrasi'] = 'Isi tanggal registrasi yang valid (YYYY-MM-DD).';
      }
      if (!$this->examTime($input['jam_reg'])) {
        $errors['jam_reg'] = 'Isi jam registrasi yang valid (JJ:MM atau JJ:MM:DD).';
      }
      $clinic = $this->db('poliklinik')->where('kd_poli', $this->settings('settings', 'laboratorium'))->oneArray();
      if (!$clinic) {
        $errors['kd_poli'] = 'Minta admin memilih poliklinik Laboratorium di Pengaturan Umum.';
      }
      if ($errors) {
        $this->saveResponse(422, 'Periksa pendaftaran laboratorium.', $errors);
      }
      $previous = $this->db('reg_periksa')->where('no_rkm_medis', $input['no_rkm_medis'])->limit(1)->oneArray();
      if ($this->settings('settings', 'cekstatusbayar') !== 'false' &&
        $this->db('reg_periksa')->where('no_rkm_medis', $input['no_rkm_medis'])->where('status_bayar', 'Belum Bayar')->limit(1)->oneArray()) {
        $this->saveResponse(409, 'Pasien masih memiliki tagihan. Minta kasir menyelesaikannya sebelum mendaftarkan kunjungan baru.');
      }

      $age = new \DateInterval('P0D');
      if ($this->examDate($patient['tgl_lahir'] ?? '') && $patient['tgl_lahir'] < date('Y-m-d')) {
        $age = (new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($patient['tgl_lahir']));
      }
      $input['stts_daftar'] = $previous ? 'Lama' : 'Baru';
      $this->db('reg_periksa')->save($input + [
        'status_lanjut' => 'Ralan', 'stts' => 'Belum', 'status_bayar' => 'Belum Bayar',
        'p_jawab' => '-', 'almt_pj' => '-', 'hubunganpj' => '-', 'biaya_reg' => $clinic['registrasi'],
        'umurdaftar' => $age->y ?: ($age->m ?: $age->d),
        'sttsumur' => $age->y ? 'Th' : ($age->m ? 'Bl' : 'Hr'),
        'status_poli' => 'Lama', 'kd_poli' => $clinic['kd_poli'],
      ]);
      $this->saveResponse(200, 'Pendaftaran laboratorium berhasil disimpan.');
    } catch (\Exception $e) {
      if ((int) $e->getCode() === 23000 && !$editing &&
        $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray()) {
        $this->saveResponse(409, 'No. Rawat sudah digunakan. Klik kolom No. Rawat untuk mengambil nomor baru.');
      }
      error_log('Gagal menyimpan pendaftaran laboratorium (kode ' . $e->getCode() . ')');
      $this->saveResponse(500, 'Pendaftaran laboratorium belum tersimpan. Periksa daftar kunjungan sebelum mencoba kembali.');
    }
  }

  public function anyPasien()
  {
    $pasien = [];
    if (isset($_POST['cari'])) {
      $cari = htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $pasien = $this->db('pasien')
        ->like('no_rkm_medis', '%' . $cari . '%')
        ->orLike('nm_pasien', '%' . $cari . '%')
        ->asc('no_rkm_medis')
        ->limit(5)
        ->toArray();
    }
    echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien)]);
    exit();
  }

  public function getAntrian()
  {
    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
    $no_rawat = htmlspecialchars($_GET['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $rawat_jalan = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', $no_rawat)
      ->oneArray();
    echo $this->draw('antrian.html', ['rawat_jalan' => htmlspecialchars_array($rawat_jalan)]);
    exit();
  }

  public function getCetakHasil()
  {
    $visit = $_GET['no_rawat'] ?? '';
    $status = $_GET['status'] ?? '';
    $date = $_GET['tgl_periksa'] ?? '';
    $time = $_GET['jam'] ?? '';
    if (!is_string($visit) || $visit === '' || !in_array($status, ['Ralan', 'Ranap'], true)
      || !is_string($date) || !is_string($time)) {
      http_response_code(400);
      exit('Pilih kunjungan dan pemeriksaan laboratorium dari daftar.');
    }
    if ($date === '' && $time === '') {
      $last = $this->labResults()->first('SELECT tgl_periksa, jam FROM periksa_lab WHERE no_rawat = ? AND status = ?
        ORDER BY tgl_periksa DESC, jam DESC LIMIT 1', [$visit, $status]);
      $date = $last['tgl_periksa'] ?? '';
      $time = $last['jam'] ?? '';
    }
    if (!$this->examDate($date) || !$this->examTime($time)) {
      http_response_code(404);
      exit('Tanggal atau jam pemeriksaan tidak ditemukan.');
    }

    /* ===============================
     * SETTINGS
     * =============================== */
    $settings = $this->settings('settings');
    $this->tpl->set(
      'settings',
      $this->tpl->noParse_array(htmlspecialchars_array($settings))
    );

    /* ===============================
     * PENANGGUNG JAWAB LAB + QR
     * =============================== */
    $pj_lab = $this->db('dokter')
      ->where('kd_dokter', $this->settings->get('settings.pj_laboratorium'))
      ->oneArray();

    $qr = QRCode::getMinimumQRCode(
      ($pj_lab['nm_dokter'] ?? ''),
      QR_ERROR_CORRECT_LEVEL_L
    );
    $im = $qr->createImage(4, 4);
    ob_start();
    imagepng($im);
    $qrCode = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    imagedestroy($im);

    /* ===============================
     * DATA PASIEN
     * =============================== */
    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('no_rawat', $visit)
      ->oneArray();

    $reg_periksa = $this->db('reg_periksa')
      ->where('no_rawat', $visit)
      ->oneArray();

    $dokter_perujuk = $this->db('periksa_lab')
      ->join('pegawai', 'pegawai.nik=periksa_lab.dokter_perujuk')
      ->where('no_rawat', $visit)
      ->where('tgl_periksa', $date)
      ->where('jam', $time)
      ->oneArray();

    /* ===============================
     * DATA PEMERIKSAAN LAB
     * =============================== */
    $rows = $this->db('periksa_lab')
      ->join(
        'jns_perawatan_lab',
        'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw'
      )
      ->where('no_rawat', $visit)
      ->where('tgl_periksa', $date)
      ->where('jam', $time)
      ->where('periksa_lab.status', $status)
      ->toArray();

    $lab = $this->labResults();
    $periksa_lab = [];
    foreach ($rows as $row) {
      $summary = $lab->final($row) ?? $lab->summary($row, $pasien ?: [], $this->labResultRows($row));
      $periksa_lab[$row['kd_jenis_prw']] = $summary;
    }
    uksort($periksa_lab, static function ($left, $right) use ($periksa_lab) {
      return [$periksa_lab[$left]['report_order'] ?? PHP_INT_MAX, (string) $left]
        <=> [$periksa_lab[$right]['report_order'] ?? PHP_INT_MAX, (string) $right];
    });
    $periksa_lab = array_values($periksa_lab);

    /* ===============================
     * FILENAME PDF
     * =============================== */
    if (!$periksa_lab || !$pasien) {
      http_response_code(404);
      exit('Pemeriksaan laboratorium tidak ditemukan.');
    }
    $filename = preg_replace('/[^A-Za-z0-9_-]/', '', $visit) . '_' .
      str_replace(['-', ':'], '', $date . '_' . $time) . '_' .
      substr(hash('sha256', $visit . '|' . $date . '|' . $time), 0, 12);

    /* ===============================
     * INJECT DATA KE TEMPLATE
     * =============================== */
    $this->tpl->set(
      'periksa_lab',
      $this->tpl->noParse_array(htmlspecialchars_array($periksa_lab))
    );
    $this->tpl->set(
      'qrCode',
      $qrCode
    );
    $this->tpl->set(
      'pj_lab',
      $this->tpl->noParse(htmlspecialchars((string) ($pj_lab['nm_dokter'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
    );
    $this->tpl->set(
      'dokter_perujuk',
      $this->tpl->noParse(htmlspecialchars((string) ($dokter_perujuk['nama'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
    );
    $this->tpl->set(
      'pasien',
      $this->tpl->noParse_array(htmlspecialchars_array($pasien))
    );
    $this->tpl->set(
      'reg_periksa',
      $reg_periksa
    );
    $this->tpl->set(
      'filename',
      $filename
    );
    $this->tpl->set(
      'no_rawat',
      $visit
    );
    $this->tpl->set(
      'wagateway',
      $this->settings->get('wagateway')
    );

    echo $this->draw('cetakhasil.html', [
      'institution_header' => $this->core->setPrintHeader('laboratorium_hasil'),
      'show_report_actions' => true,
    ]);

    $logoData = \Systems\Lib\PrintLayout::logoBase64((string) ($settings['logo'] ?? ''));
    $html = $this->draw('cetakhasil.html', [
      'institution_header' => $this->core->setPrintHeader(logoSource: $logoData !== '' ? 'data:image/png;base64,' . $logoData : ''),
      'show_report_actions' => false,
    ], electronic: true);

    /* ===============================
     * GENERATE PDF
     * =============================== */
    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'format' => 'A4',
      'orientation' => 'P',
      'curlExecutionTimeout' => 5
    ]);

    $mpdf->WriteHTML(
      $this->core->setPrintCss(),
      \Mpdf\HTMLParserMode::HEADER_CSS
    );

    // The PDF uses its own stylesheet. Browser assets in the preview head
    // should not be fetched again while PHP-FPM is generating the PDF.
    $pdfHtml = preg_replace('~<head\b[^>]*>.*?</head>~is', '', $html);
    $mpdf->WriteHTML($pdfHtml, \Mpdf\HTMLParserMode::HTML_BODY);

    $directory = UPLOADS . '/laboratorium';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
      throw new \RuntimeException('Direktori laporan laboratorium belum tersedia.');
    }
    $tempFile = tempnam($directory, '.lab-');
    if ($tempFile === false) {
      throw new \RuntimeException('File sementara laboratorium belum tersedia.');
    }
    try {
      $mpdf->Output($tempFile, 'F');
      if (!chmod($tempFile, 0666 & ~umask()) || !rename($tempFile, $directory . '/' . $filename . '.pdf')) {
        throw new \RuntimeException('PDF laboratorium belum tersimpan.');
      }
    } finally {
      if (is_file($tempFile)) {
        unlink($tempFile);
      }
    }

    exit;
  }

  public function getCetakPermintaan()
  {
    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
    $pj_lab = $this->db('dokter')->where('kd_dokter', $this->settings->get('settings.pj_laboratorium'))->oneArray();

    $qr = QRCode::getMinimumQRCode($pj_lab['nm_dokter'], QR_ERROR_CORRECT_LEVEL_L);
    $im = $qr->createImage(4, 4);
    imagepng($im, BASE_DIR . '/' . ADMIN . '/tmp/qrcode.png');
    imagedestroy($im);
    $qrCode = url() . "/" . ADMIN . "/tmp/qrcode.png";

    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('no_rawat', $_GET['no_rawat'])
      ->oneArray();
    $dokter_perujuk = $this->db('permintaan_lab')
      ->join('pegawai', 'pegawai.nik=permintaan_lab.dokter_perujuk')
      ->where('noorder', $_GET['noorder'])
      ->where('no_rawat', $_GET['no_rawat'])
      ->where('permintaan_lab.status', strtolower($_GET['status']))
      ->group('no_rawat')
      ->oneArray();

    $rows_permintaan_lab = $this->db('permintaan_lab')
      ->join('dokter', 'dokter.kd_dokter=permintaan_lab.dokter_perujuk')
      ->where('noorder', $_GET['noorder'])
      ->where('no_rawat', $_GET['no_rawat'])
      ->where('permintaan_lab.status', strtolower($_GET['status']))
      ->toArray();
    $permintaan_laboratorium = [];
    foreach ($rows_permintaan_lab as $row) {
      $rows2 = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('permintaan_pemeriksaan_lab.noorder', $row['noorder'])
        ->toArray();
      foreach ($rows2 as $row2) {
        $row2['noorder'] = $row2['noorder'];
        $row2['kd_jenis_prw'] = $row2['kd_jenis_prw'];
        $row2['stts_bayar'] = $row2['stts_bayar'];
        $row2['nm_perawatan'] = $row2['nm_perawatan'];
        $row2['kd_pj'] = $row2['kd_pj'];
        $row2['status'] = $row2['status'];
        $row2['kelas'] = $row2['kelas'];
        $row2['kategori'] = $row2['kategori'];
        $row2['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row2['kd_jenis_prw'])->toArray();
        $row['permintaan_pemeriksaan_lab'][] = $row2;
      }
      $permintaan_laboratorium[] = $row;
    }

    echo $this->draw('cetakpermintaan.html', [
      'permintaan_laboratorium' => $permintaan_laboratorium,
      'qrCode' => $qrCode,
      'pj_lab' => $pj_lab['nm_dokter'],
      'dokter_perujuk' => htmlspecialchars_array($dokter_perujuk)['nama'],
      'pasien' => $pasien,
      'no_rawat' => htmlspecialchars($_GET['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    ]);
    exit();
  }

  public function postHapus()
  {
    $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->delete();
    exit();
  }

  public function postSaveDetail($type = "ralan")
  {
    $input = [];
    foreach (['no_rawat', 'kd_jenis_prw', 'kode_provider', 'tgl_perawatan', 'jam_rawat', 'status', 'kat'] as $key) {
      $input[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    $quantity = $_POST['jml_tindakan'] ?? 1;
    $quantity = filter_var(is_array($quantity) ? ($quantity[0] ?? null) : $quantity, FILTER_VALIDATE_INT);

    $username = $this->core->getUserInfo('username', null, true);
    if (!$this->core->checkPermission($username, 'can_create', 'laboratorium')) {
      $this->saveResponse(403, 'Anda tidak memiliki izin untuk menambah pemeriksaan laboratorium.');
    }

    $pdo = $this->db()->pdo();
    try {
      $errors = [];
      $visit = $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray();
      if (!$visit) {
        $errors['no_rawat'] = 'Buka kunjungan pasien dari daftar sebelum menambahkan pemeriksaan.';
      }
      $jns_perawatan = $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $input['kd_jenis_prw'])->oneArray();
      if (!$jns_perawatan || $input['kat'] !== 'laboratorium') {
        $errors['kd_jenis_prw'] = 'Cari tindakan dan pilih salah satu pemeriksaan laboratorium dari hasil pencarian.';
      }
      if (!$this->db('dokter')->where('kd_dokter', $input['kode_provider'])->oneArray()) {
        $errors['kode_provider'] = 'Cari nama dokter perujuk, lalu pilih dokter dari hasil pencarian.';
      }
      if (!$this->examDate($input['tgl_perawatan'])) {
        $errors['tgl_perawatan'] = 'Isi tanggal pemeriksaan yang valid (YYYY-MM-DD).';
      }
      if (!$this->examTime($input['jam_rawat'])) {
        $errors['jam_rawat'] = 'Isi jam pemeriksaan yang valid (JJ:MM atau JJ:MM:DD).';
      }
      if ($quantity === false || $quantity < 1) {
        $errors['jml_tindakan'] = 'Isi jumlah tindakan dengan bilangan bulat minimal 1.';
      }
      if (!in_array($input['status'], ['Ralan', 'Ranap'], true)) {
        $errors['status'] = 'Pilih status Ralan atau Ranap sesuai kunjungan pasien.';
      }
      if (!$this->db('petugas')->where('nip', $username)->oneArray()) {
        $errors['petugas'] = 'Akun yang sedang dipakai belum terdaftar sebagai Petugas. Gunakan akun petugas laboratorium atau minta admin memastikan NIP pada data Pegawai dan Master → Petugas sama dengan username akun ini.';
      }
      $doctor = $this->settings->get('settings.pj_laboratorium');
      if (!$doctor || !$this->db('dokter')->where('kd_dokter', $doctor)->oneArray()) {
        $errors['pj_laboratorium'] = 'Minta admin memilih Penanggung Jawab Laboratorium di Pengaturan Umum.';
      }
      if ($errors) {
        $this->saveResponse(422, 'Pemeriksaan belum disimpan. Periksa hal berikut.', $errors);
      }

      try {
        $performer = $this->labResults()->performer($jns_perawatan, $_POST['performer'] ?? 'default');
      } catch (\InvalidArgumentException $e) {
        $this->saveResponse(422, 'Pemeriksaan belum disimpan.', ['performer' => $e->getMessage()]);
      }

      $clock = new \DateTimeImmutable($input['tgl_perawatan'] . ' ' . $input['jam_rawat']);
      $seconds = (int) $clock->format('H') * 3600 + (int) $clock->format('i') * 60 + (int) $clock->format('s');
      if ($quantity > intdiv(86399 - $seconds, 10) + 1) {
        $this->saveResponse(422, 'Periksa jumlah tindakan.', ['jml_tindakan' => 'Kurangi jumlah tindakan atau pilih jam lebih awal agar waktu pemeriksaan tetap pada tanggal yang dipilih.']);
      }
      $templates = $this->db('template_laboratorium')->where('kd_jenis_prw', $input['kd_jenis_prw'])->toArray();
      $pdo->beginTransaction();
      for ($i = 0; $i < $quantity; $i++) {
        $examTime = $clock->modify('+' . ($i * 10) . ' seconds')->format('H:i:s');
        $this->db('periksa_lab')
          ->save([
            'no_rawat' => $input['no_rawat'],
            'nip' => $username,
            'kd_jenis_prw' => $input['kd_jenis_prw'],
            'tgl_periksa' => $input['tgl_perawatan'],
            'jam' => $examTime,
            'dokter_perujuk' => $input['kode_provider'],
            'bagian_rs' => $jns_perawatan['bagian_rs'] ?? 0,
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'] ?? 0,
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'] ?? 0,
            'kd_dokter' => $doctor,
            'status' => $input['status'],
            'kategori' => $jns_perawatan['kategori']
          ] + $performer);
        foreach ($templates as $row) {
          $this->db('detail_periksa_lab')->save([
            'no_rawat' => $input['no_rawat'],
            'kd_jenis_prw' => $input['kd_jenis_prw'],
            'tgl_periksa' => $input['tgl_perawatan'],
            'jam' => $examTime,
            'id_template' => $row['id_template'],
            'nilai' => '',
            'nilai_rujukan' => $row['nilai_rujukan_ld'],
            'keterangan' => '',
            'bagian_rs' => $row['bagian_rs'],
            'bhp' => $row['bhp'],
            'bagian_perujuk' => $row['bagian_perujuk'],
            'bagian_dokter' => $row['bagian_dokter'],
            'bagian_laborat' => $row['bagian_laborat'],
            'kso' => $row['kso'],
            'menejemen' => $row['menejemen'],
            'biaya_item' => $row['biaya_item']
          ]);
        }
      }
      $pdo->commit();
      $this->saveResponse(200, 'Pemeriksaan laboratorium berhasil disimpan.');
    } catch (\Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      if (isset($examTime) && (int) $e->getCode() === 23000 &&
        $this->db('periksa_lab')->where('no_rawat', $input['no_rawat'])
          ->where('kd_jenis_prw', $input['kd_jenis_prw'])->where('tgl_periksa', $input['tgl_perawatan'])
          ->where('jam', $examTime)->oneArray()) {
        $this->saveResponse(409, 'Pemeriksaan yang sama sudah tercatat pada tanggal dan jam itu. Periksa daftar atau masukkan jam pemeriksaan yang berbeda.');
      }
      error_log('Gagal menyimpan pemeriksaan laboratorium (kode ' . $e->getCode() . ')');
      $this->saveResponse(500, 'Pemeriksaan laboratorium belum tersimpan. Periksa daftar pemeriksaan sebelum mencoba kembali.');
    }
  }

  private function labResults(): \Systems\Lib\LabResults
  {
    return new \Systems\Lib\LabResults($this->db()->pdo());
  }

  private function labResultRows(array $exam): array
  {
    return $this->labResults()->rows('SELECT d.*, t.Pemeriksaan, t.satuan, t.urut,
        t.nilai_rujukan_la, t.nilai_rujukan_ld, t.nilai_rujukan_pa, t.nilai_rujukan_pd
      FROM detail_periksa_lab d JOIN template_laboratorium t ON t.id_template = d.id_template
      WHERE d.no_rawat = ? AND d.kd_jenis_prw = ? AND d.tgl_periksa = ? AND d.jam = ?
      ORDER BY t.urut, t.id_template', \Systems\Lib\LabResults::key($exam));
  }

  private function saveLabResult(array $input, string $field): array
  {
    $pdo = $this->db()->pdo();
    $lab = $this->labResults();
    try {
      $values = [];
      foreach (['no_rawat', 'tgl_periksa', 'jam', 'id_template', 'value'] as $key) {
        if (!isset($input[$key]) || !is_scalar($input[$key])) {
          throw new \InvalidArgumentException('Data hasil tidak lengkap. Buka kembali rincian pemeriksaan.');
        }
        $values[$key] = (string) $input[$key];
      }
      $parameter = $lab->first('SELECT kd_jenis_prw FROM template_laboratorium WHERE id_template = ?', [$values['id_template']]);
      if (!$parameter) {
        throw new \InvalidArgumentException('Parameter tidak ditemukan. Buka kembali rincian pemeriksaan.');
      }
      $exam = $values + ['kd_jenis_prw' => $parameter['kd_jenis_prw']];
      $pdo->beginTransaction();
      if (!$lab->lockExam($exam)) {
        throw new \InvalidArgumentException('Pemeriksaan tidak ditemukan. Buka kembali daftar laboratorium.');
      }
      if ($lab->final($exam)) {
        throw new \InvalidArgumentException('Hasil sudah difinalkan.');
      }
      $key = \Systems\Lib\LabResults::key($exam);
      $key[] = $values['id_template'];
      $where = 'no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ? AND id_template = ?';
      if (!$lab->first("SELECT id_template FROM detail_periksa_lab WHERE $where", $key)) {
        throw new \InvalidArgumentException('Parameter tidak ada pada pemeriksaan ini. Buka kembali rincian.');
      }
      $value = \Systems\Lib\LabResults::value($lab->parameter($values['id_template']), $values['value'], $field);
      $lab->write("UPDATE detail_periksa_lab SET $field = ? WHERE $where", [$value, ...$key]);
      if ($field === 'nilai' && $value !== '') {
        $lab->write('UPDATE permintaan_lab SET tgl_hasil = ?, jam_hasil = ? WHERE no_rawat = ? AND tgl_permintaan = ? AND jam_permintaan = ?',
          [date('Y-m-d'), date('H:i:s'), $exam['no_rawat'], $exam['tgl_periksa'], $exam['jam']]);
      }
      $pdo->commit();
      return ['status' => 'success', 'message' => 'Hasil disimpan.', 'value' => $value];
    } catch (\Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      if ($e instanceof \InvalidArgumentException) {
        return ['status' => 'error', 'message' => $e->getMessage()];
      }
      error_log('Gagal menyimpan hasil lab (kode ' . $e->getCode() . ')');
      return ['status' => 'error', 'message' => 'Hasil belum tersimpan. Periksa koneksi dan buka kembali rincian bila perlu.'];
    }
  }

  private function postLabResult(string $field): void
  {
    header('Content-Type: application/json; charset=utf-8');
    if (!$this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'laboratorium')) {
      http_response_code(403);
      echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki izin mengubah hasil laboratorium.']);
      exit;
    }
    $response = $this->saveLabResult($_POST, $field);
    if ($response['status'] !== 'success') {
      http_response_code(422);
    }
    echo json_encode($response);
    exit;
  }

  public function anySaveNilai()
  {
    $this->postLabResult('nilai');
  }

  public function anySaveKeterangan()
  {
    $this->postLabResult('keterangan');
  }

  public function postFinalisasiHasil()
  {
    $username = $this->core->getUserInfo('username');
    if (!$this->core->checkPermission($username, 'can_update', 'laboratorium')) {
      $this->saveResponse(403, 'Anda tidak memiliki izin untuk memfinalkan hasil laboratorium.');
    }
    $exam = [];
    foreach (\Systems\Lib\LabResults::KEY as $key) {
      if (!is_string($_POST[$key] ?? null) || $_POST[$key] === '') {
        $this->saveResponse(422, 'Pemeriksaan tidak lengkap. Buka kembali daftar laboratorium.');
      }
      $exam[$key] = $_POST[$key];
    }

    $pdo = $this->db()->pdo();
    $lab = $this->labResults();
    try {
      $pdo->beginTransaction();
      if (!$lab->lockExam($exam)) {
        throw new \InvalidArgumentException('Pemeriksaan tidak ditemukan.');
      }
      if ($lab->final($exam)) {
        $pdo->commit();
        $this->saveResponse(200, 'Hasil sudah difinalkan.');
      }
      $exam += $lab->first('SELECT nm_perawatan, urutan_laporan, tipe_pemeriksaan, format_nama FROM jns_perawatan_lab WHERE kd_jenis_prw = ?', [$exam['kd_jenis_prw']]) ?? ['nm_perawatan' => ''];
      $patient = $lab->first('SELECT p.tgl_lahir, p.jk FROM pasien p JOIN reg_periksa r ON r.no_rkm_medis = p.no_rkm_medis WHERE r.no_rawat = ?', [$exam['no_rawat']]);
      $details = $this->labResultRows($exam);
      if (!$patient || !$details) {
        throw new \InvalidArgumentException('Data pasien atau parameter belum tersedia untuk pemeriksaan ini.');
      }
      $summary = $lab->summary($exam, $patient, $details);
      foreach ($summary['parameters'] as $result) {
        if (trim($result['nilai']) === '') {
          throw new \InvalidArgumentException('Isi hasil parameter ' . $result['Pemeriksaan'] . ' sebelum finalisasi.');
        }
        try {
          \Systems\Lib\LabResults::value(['type' => $result['type'], 'options' => $result['options']], $result['nilai'], 'nilai');
        } catch (\InvalidArgumentException $e) {
          throw new \InvalidArgumentException($result['Pemeriksaan'] . ': ' . $e->getMessage());
        }
      }
      $lab->write('INSERT INTO mlite_lab_final (no_rawat, kd_jenis_prw, tgl_periksa, jam, laporan, waktu, pengguna)
        VALUES (?, ?, ?, ?, ?, ?, ?)',
        [...\Systems\Lib\LabResults::key($exam), \Systems\Lib\LabResults::json($summary), date('Y-m-d H:i:s'), $username]);
      $pdo->commit();
      $this->saveResponse(200, 'Hasil berhasil difinalkan.');
    } catch (\Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      if ($e instanceof \InvalidArgumentException) {
        $this->saveResponse(422, $e->getMessage());
      }
      error_log('Gagal finalisasi lab (kode ' . $e->getCode() . ')');
      $this->saveResponse(500, 'Hasil belum difinalkan. Buka kembali rincian sebelum mencoba lagi.');
    }
  }

  private function deleteLabExam(array $input): array
  {
    $exam = ['no_rawat' => $input['no_rawat'] ?? '', 'kd_jenis_prw' => $input['kd_jenis_prw'] ?? '',
      'tgl_periksa' => $input['tgl_perawatan'] ?? '', 'jam' => $input['jam_rawat'] ?? ''];
    $pdo = $this->db()->pdo();
    $lab = $this->labResults();
    try {
      $pdo->beginTransaction();
      if (!$lab->lockExam($exam)) {
        throw new \InvalidArgumentException('Pemeriksaan tidak ditemukan.');
      }
      if ($lab->final($exam)) {
        throw new \InvalidArgumentException('Pemeriksaan yang sudah difinalkan tidak dapat dihapus.');
      }
      $key = \Systems\Lib\LabResults::key($exam);
      $where = 'no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ?';
      $lab->write("DELETE FROM detail_periksa_lab WHERE $where", $key);
      $lab->write("DELETE FROM periksa_lab WHERE $where", $key);
      $pdo->commit();
      return ['status' => 'success', 'message' => 'Pemeriksaan berhasil dihapus.'];
    } catch (\Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      if ($e instanceof \InvalidArgumentException) {
        return ['status' => 'error', 'message' => $e->getMessage()];
      }
      error_log('Gagal menghapus pemeriksaan lab (kode ' . $e->getCode() . ')');
      return ['status' => 'error', 'message' => 'Pemeriksaan belum terhapus. Periksa daftar sebelum mencoba lagi.'];
    }
  }

  public function postHapusLaboratorium()
  {
    if (!$this->core->checkPermission($this->core->getUserInfo('username'), 'can_delete', 'laboratorium')) {
      $this->saveResponse(403, 'Anda tidak memiliki izin untuk menghapus pemeriksaan laboratorium.');
    }
    $result = $this->deleteLabExam($_POST);
    $this->saveResponse($result['status'] === 'success' ? 200 : 409, $result['message']);
  }

  public function postBayarParsial()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'laboratorium')) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Anda tidak punya izin untuk melakukan pembayaran.']);
      exit();
    }

    if (!$this->isBillingParsialEnabled()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Fitur billing parsial tidak diaktifkan.']);
      exit();
    }

    $noRawat = trim((string) ($_POST['no_rawat'] ?? ''));
    $kdJenisPrw = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
    $tglPeriksa = trim((string) ($_POST['tgl_periksa'] ?? ''));
    $jamPeriksa = trim((string) ($_POST['jam'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'Ralan'));
    $metode = trim((string) ($_POST['metode'] ?? 'Tunai'));
    $jumlah = (float) str_replace(',', '.', (string) ($_POST['jumlah_bayar'] ?? 0));

    if ($noRawat === '' || $kdJenisPrw === '' || $tglPeriksa === '' || $jamPeriksa === '' || $jumlah <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Data pembayaran tidak valid.']);
      exit();
    }

    $total = 0;
    try {
      $row = $this->db('periksa_lab')
        ->where('no_rawat', $noRawat)
        ->where('kd_jenis_prw', $kdJenisPrw)
        ->where('tgl_periksa', $tglPeriksa)
        ->where('jam', $jamPeriksa)
        ->where('status', $status)
        ->oneArray();
      $total = (float) ($row['biaya'] ?? 0);
    } catch (\Exception $e) {
      $total = 0;
    }

    if ($total <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Data tindakan laboratorium tidak ditemukan.']);
      exit();
    }

    $paidMap = $this->getParsialPaidMap($noRawat, 'LAB', 'laboratorium');
    $key = $kdJenisPrw.'|'.$tglPeriksa.'|'.$jamPeriksa.'|'.$status;
    $paid = (float) ($paidMap[$key] ?? 0);
    $remaining = $total - $paid;
    if ($remaining < 0) {
      $remaining = 0;
    }
    if ($remaining <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Tindakan laboratorium ini sudah lunas.']);
      exit();
    }
    if ($jumlah > $remaining) {
      $jumlah = $remaining;
    }

    try {
      $pdo = $this->core->db()->pdo();
      $pdo->beginTransaction();

      $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran (no_rawat, tgl_bayar, jam_bayar, metode, jumlah_bayar, id_user, keterangan)
        VALUES (?, ?, ?, ?, ?, ?, ?)");
      $stmt->execute([
        $noRawat,
        date('Y-m-d'),
        date('H:i:s'),
        $metode !== '' ? $metode : 'Tunai',
        $jumlah,
        (int) $this->core->getUserInfo('id'),
        'Parsial Laboratorium'
      ]);
      $pembayaranId = (int) $pdo->lastInsertId();

      $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran_detail (pembayaran_id, kelompok, jumlah_alokasi, ref_modul, kd_jenis_prw, tgl_periksa, jam, status_periksa)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
      $stmt->execute([$pembayaranId, 'LAB', $jumlah, 'laboratorium', $kdJenisPrw, $tglPeriksa, $jamPeriksa, $status]);

      $pdo->commit();
    } catch (\Exception $e) {
      try { $this->core->db()->pdo()->rollBack(); } catch (\Exception $x) {}
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pembayaran parsial.']);
      exit();
    }

    $paidAfter = $paid + $jumlah;
    $remainingAfter = $total - $paidAfter;
    if ($remainingAfter < 0) {
      $remainingAfter = 0;
    }
    $this->setOrderPaidStatusLab($noRawat, $kdJenisPrw, $status, $tglPeriksa, $jamPeriksa, ($remainingAfter <= 0 && $total > 0));

    header('Content-Type: application/json');
    echo json_encode(['status' => 'success', 'message' => 'Pembayaran parsial berhasil disimpan.', 'pembayaran_id' => $pembayaranId]);
    exit();
  }

  public function anyNotaParsial()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'laboratorium')) {
      echo 'Anda tidak punya izin.';
      exit();
    }

    if (!$this->isBillingParsialEnabled()) {
      echo 'Fitur billing parsial tidak diaktifkan.';
      exit();
    }

    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));

    $pembayaranId = (int) ($_GET['pembayaran_id'] ?? 0);
    if ($pembayaranId <= 0) {
      echo 'ID pembayaran tidak valid.';
      exit();
    }

    $pdo = $this->core->db()->pdo();

    try {
      $stmt = $pdo->prepare("SELECT h.id, h.no_rawat, h.tgl_bayar, h.jam_bayar, h.metode, h.jumlah_bayar, h.id_user, h.keterangan,
        COALESCE(p.nama, u.fullname) AS nama_kasir
        FROM mlite_billing_pembayaran h
        LEFT JOIN mlite_users u ON u.id = h.id_user
        LEFT JOIN pegawai p ON p.nik = u.username
        WHERE h.id = ?");
      $stmt->execute([$pembayaranId]);
      $pembayaran = $stmt->fetch(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
      $pembayaran = null;
    }

    if (!$pembayaran) {
      echo 'Data pembayaran tidak ditemukan.';
      exit();
    }

    $noRawat = (string) ($pembayaran['no_rawat'] ?? '');

    try {
      $stmt = $pdo->prepare("SELECT d.kd_jenis_prw, d.tgl_periksa, d.jam, d.status_periksa, d.jumlah_alokasi, pl.nm_perawatan
        FROM mlite_billing_pembayaran_detail d
        LEFT JOIN jns_perawatan_lab pl ON pl.kd_jenis_prw = d.kd_jenis_prw
        WHERE d.pembayaran_id = ? AND d.kelompok = 'LAB' AND d.ref_modul = 'laboratorium'
        ORDER BY d.id ASC");
      $stmt->execute([$pembayaranId]);
      $detail = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
      $detail = [];
    }

    $totalDetail = 0;
    foreach ($detail as $d) {
      $totalDetail += (float) ($d['jumlah_alokasi'] ?? 0);
    }

    $reg = $this->db('reg_periksa')->where('no_rawat', $noRawat)->oneArray();
    $pasien = [];
    if (!empty($reg['no_rkm_medis'])) {
      $pasien = $this->db('pasien')->where('no_rkm_medis', $reg['no_rkm_medis'])->oneArray();
    }

    $namaKasir = trim((string) ($pembayaran['nama_kasir'] ?? ''));
    if ($namaKasir === '') {
      $namaKasir = $this->core->getUserInfo('fullname', null, true);
    }

    $show = isset($_GET['show']) ? (string) $_GET['show'] : 'kecil';
    if ($show === 'besar') {
      echo $this->draw('nota_parsial.besar.html', [
        'pembayaran' => htmlspecialchars_array($pembayaran),
        'detail' => htmlspecialchars_array($detail),
        'pasien' => htmlspecialchars_array($pasien),
        'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'total_detail' => $totalDetail
      ]);
    } else {
      echo $this->draw('nota_parsial.kecil.html', [
        'pembayaran' => htmlspecialchars_array($pembayaran),
        'detail' => htmlspecialchars_array($detail),
        'pasien' => htmlspecialchars_array($pasien),
        'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'total_detail' => $totalDetail
      ]);
    }
    exit();
  }

  public function anyRincian()
  {

    $rows = $this->db('permintaan_lab')
      ->join('dokter', 'dokter.kd_dokter=permintaan_lab.dokter_perujuk')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('permintaan_lab.status', strtolower($_POST['status']))
      ->toArray();
    $lab = $this->labResults();
    $partners = array_filter($lab->partners(), static fn($partner) => (int) $partner['aktif'] === 1);
    $laboratorium = [];
    foreach ($rows as $row) {
      $rows2 = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('permintaan_pemeriksaan_lab.noorder', $row['noorder'])
        ->toArray();
      $row['permintaan_pemeriksaan_lab'] = [];
      foreach ($rows2 as $row2) {
        $actual = $lab->first('SELECT mode_pelaksana, nama_lab_mitra FROM periksa_lab
          WHERE no_rawat = ? AND kd_jenis_prw = ? AND tgl_periksa = ? AND jam = ?',
          [$row['no_rawat'], $row2['kd_jenis_prw'], $row['tgl_permintaan'], $row['jam_permintaan']]);
        $row2['actual_performer'] = $actual ? ($actual['mode_pelaksana'] === 'external' ? $actual['nama_lab_mitra'] : 'Dikerjakan Sendiri') : '';
        $row2['default_external'] = $row2['mode_pelaksana'] === 'external';
        $row2['default_partner'] = $row2['kode_lab_mitra'] ?? '';
        $row2['kd_jenis_prw'] = $row2['kd_jenis_prw'];
        $row2['stts_bayar'] = $row2['stts_bayar'];
        $row2['nm_perawatan'] = $row2['nm_perawatan'];
        $row2['kd_pj'] = $row2['kd_pj'];
        $row2['status'] = $row2['status'];
        $row2['kelas'] = $row2['kelas'];
        $row2['kategori'] = $row2['kategori'];
        $rows3 = $this->db('permintaan_detail_permintaan_lab')->where('noorder', $row2['noorder'])->where('kd_jenis_prw', $row2['kd_jenis_prw'])->toArray();
        $row2['permintaan_detail_permintaan_lab'] = [];
        foreach ($rows3 as $row3) {
          $row3['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row3['kd_jenis_prw'])->where('id_template', $row3['id_template'])->oneArray();
          $row2['permintaan_detail_permintaan_lab'][] = $row3;
        }
        $row['permintaan_pemeriksaan_lab'][] = $row2;
      }
      $laboratorium[] = $row;
    }

    $rows_periksa_lab = $this->db('periksa_lab')
      ->select(['*', 'actual_mode' => 'periksa_lab.mode_pelaksana', 'actual_partner_name' => 'periksa_lab.nama_lab_mitra'])
      ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
      ->join('dokter', 'dokter.kd_dokter=periksa_lab.dokter_perujuk')
      ->where('periksa_lab.status', $_POST['status'])
      ->where('no_rawat', $_POST['no_rawat'])
      ->toArray();

    $billingParsialEnabled = $this->isBillingParsialEnabled();
    $periksa_lab = [];
    $pasien = $this->db('pasien')->where('no_rkm_medis', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))->oneArray();
    $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
    $no_lab = 1;
    $parsialPaidMap = $billingParsialEnabled ? $this->getParsialPaidMap($_POST['no_rawat'], 'LAB', 'laboratorium') : [];
    foreach ($rows_periksa_lab as $row) {
      $row['nomor'] = $no_lab++;
      $key = ((string) ($row['kd_jenis_prw'] ?? '')).'|'.((string) ($row['tgl_periksa'] ?? '')).'|'.((string) ($row['jam'] ?? '')).'|'.((string) ($_POST['status'] ?? ''));
      $row['parsial_paid'] = (float) ($parsialPaidMap[$key] ?? 0);
      $row['parsial_remaining'] = (float) ($row['biaya'] ?? 0) - (float) ($row['parsial_paid'] ?? 0);
      if ($row['parsial_remaining'] < 0) {
        $row['parsial_remaining'] = 0;
      }
      $final = $lab->final($row);
      $summary = $final ?? $lab->summary($row, $pasien ?: [], $this->labResultRows($row));
      $row['finalized_at'] = $final['finalized_at'] ?? '';
      $row['detail_periksa_lab'] = $summary['parameters'];
      $periksa_lab[] = $row;
    }

    $parsialHistory = $billingParsialEnabled ? $this->getParsialHistory($_POST['no_rawat']) : [];

    echo $this->draw('rincian.html', [
      'periksa_lab' => $this->tpl->noParse_array(htmlspecialchars_array($periksa_lab)),
      'can_edit_results' => $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'laboratorium'),
      'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      'laboratorium' => $this->tpl->noParse_array(htmlspecialchars_array($laboratorium)),
      'lab_partners' => $this->tpl->noParse_array(htmlspecialchars_array($partners)),
      'pasien' => $pasien,
      'reg_periksa' => $reg_periksa,
      'billing_parsial_enabled' => $billingParsialEnabled ? 'true' : 'false',
      'parsial_history' => htmlspecialchars_array($parsialHistory)
    ]);
    exit();
  }

  public function postHapusPermintaanLaboratorium()
  {
    $this->db('permintaan_lab')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('noorder', $_POST['noorder'])
      ->where('tgl_permintaan', $_POST['tgl_permintaan'])
      ->where('jam_permintaan', $_POST['jam_permintaan'])
      ->where('status', 'Ralan')
      ->delete();
    exit();
  }

  public function getDetailPermintaan($noorder, $kd_jenis_prw)
  {
    $rows = $this->db('permintaan_detail_permintaan_lab')->where('noorder', $noorder)->where('kd_jenis_prw', $kd_jenis_prw)->toArray();
    $detail_permintaan_lab = [];
    foreach ($rows as $row) {
      $row['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row['kd_jenis_prw'])->where('id_template', $row['id_template'])->oneArray();
      $detail_permintaan_lab[] = $row;
    }
    $this->tpl->set('detail', $detail_permintaan_lab);
    echo $this->tpl->draw(MODULES . '/laboratorium/view/admin/details.html', true);
    exit();
  }

  private function validateLabOrder(array $input, string $username): array
  {
    $pdo = $this->db()->pdo();
    $lab = $this->labResults();
    try {
      $pdo->beginTransaction();
      $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
      $order = $lab->first('SELECT * FROM permintaan_lab WHERE no_rawat = ? AND noorder = ?' . $lock,
        [$input['no_rawat'] ?? '', $input['noorder'] ?? '']);
      if (!$order) {
        throw new \InvalidArgumentException('Permintaan tidak ditemukan. Buka kembali daftar permintaan.');
      }
      if ($this->examDate($order['tgl_sampel'] ?? '')) {
        $pdo->commit();
        return ['status' => 'success', 'message' => 'Permintaan sudah divalidasi.'];
      }
      $doctor = $this->settings->get('settings.pj_laboratorium');
      if (!$lab->first('SELECT nip FROM petugas WHERE nip = ?', [$username])) {
        throw new \InvalidArgumentException('Gunakan akun dengan NIP yang terdaftar di Master Data → Petugas.');
      }
      if (!$lab->first('SELECT kd_dokter FROM dokter WHERE kd_dokter = ?', [$doctor])) {
        throw new \InvalidArgumentException('Minta admin memilih Penanggung Jawab Laboratorium di Pengaturan Umum.');
      }
      $treatments = $lab->rows('SELECT j.* FROM permintaan_pemeriksaan_lab p
        JOIN jns_perawatan_lab j ON j.kd_jenis_prw = p.kd_jenis_prw WHERE p.noorder = ?', [$order['noorder']]);
      if (!$treatments) {
        throw new \InvalidArgumentException('Permintaan belum memiliki tindakan pemeriksaan.');
      }
      $choices = $input['performers'] ?? [];
      if (!is_array($choices) || array_diff(array_keys($choices), array_column($treatments, 'kd_jenis_prw'))) {
        throw new \InvalidArgumentException('Pilihan pelaksana tidak sesuai permintaan.');
      }
      foreach ($treatments as $treatment) {
        $code = $treatment['kd_jenis_prw'];
        $performer = $lab->performer($treatment, $choices[$code] ?? 'default');
        $exam = [
          'no_rawat' => $order['no_rawat'], 'kd_jenis_prw' => $code,
          'tgl_periksa' => $order['tgl_permintaan'], 'jam' => $order['jam_permintaan'],
        ];
        $this->db('periksa_lab')->save($exam + [
          'nip' => $username, 'dokter_perujuk' => $order['dokter_perujuk'],
          'bagian_rs' => $treatment['bagian_rs'] ?? 0, 'bhp' => $treatment['bhp'],
          'tarif_perujuk' => $treatment['tarif_perujuk'],
          'tarif_tindakan_dokter' => $treatment['tarif_tindakan_dokter'],
          'tarif_tindakan_petugas' => $treatment['tarif_tindakan_petugas'] ?? 0,
          'kso' => $treatment['kso'], 'menejemen' => $treatment['menejemen'],
          'biaya' => $treatment['total_byr'] ?? 0, 'kd_dokter' => $doctor,
          'status' => strtolower($order['status']) === 'ranap' ? 'Ranap' : 'Ralan',
          'kategori' => $treatment['kategori'], 'noorder_lab' => $order['noorder'],
        ] + $performer);
        $templates = $lab->rows('SELECT t.* FROM permintaan_detail_permintaan_lab p
          JOIN template_laboratorium t ON t.id_template = p.id_template AND t.kd_jenis_prw = p.kd_jenis_prw
          WHERE p.noorder = ? AND p.kd_jenis_prw = ?', [$order['noorder'], $code]);
        foreach ($templates as $template) {
          $this->db('detail_periksa_lab')->save($exam + [
            'id_template' => $template['id_template'], 'nilai' => '', 'keterangan' => '',
            'nilai_rujukan' => $template['nilai_rujukan_ld'],
            'bagian_rs' => $template['bagian_rs'], 'bhp' => $template['bhp'],
            'bagian_perujuk' => $template['bagian_perujuk'], 'bagian_dokter' => $template['bagian_dokter'],
            'bagian_laborat' => $template['bagian_laborat'], 'kso' => $template['kso'],
            'menejemen' => $template['menejemen'], 'biaya_item' => $template['biaya_item'],
          ]);
        }
      }
      $lab->write('UPDATE permintaan_lab SET tgl_sampel = ?, jam_sampel = ? WHERE noorder = ?',
        [date('Y-m-d'), date('H:i:s'), $order['noorder']]);
      $pdo->commit();
      return ['status' => 'success', 'message' => 'Permintaan laboratorium berhasil divalidasi.'];
    } catch (\Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      if ($e instanceof \InvalidArgumentException) {
        return ['status' => 'error', 'message' => $e->getMessage()];
      }
      error_log('Gagal validasi permintaan lab (kode ' . $e->getCode() . ')');
      return ['status' => 'error', 'message' => 'Permintaan belum divalidasi. Periksa apakah tindakan dan jam yang sama sudah tercatat.'];
    }
  }

  public function postValidasiPermintaanLab()
  {
    $username = $this->core->getUserInfo('username');
    if (!$this->core->checkPermission($username, 'can_create', 'laboratorium')) {
      $this->saveResponse(403, 'Anda tidak memiliki izin memvalidasi permintaan laboratorium.');
    }
    $response = $this->validateLabOrder($_POST, $username);
    $this->saveResponse($response['status'] === 'success' ? 200 : 422, $response['message']);
  }

  public function postHapusDetailPermintaan()
  {
    $this->db('permintaan_detail_permintaan_lab')
      ->where('noorder', $_POST['noorder'])
      ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
      ->where('id_template', $_POST['id_template'])
      ->delete();
    exit();
  }

  public function anyLayananLab()
  {
    $layanan = $this->db('jns_perawatan_lab')
      ->where('status', '1')
      ->like('nm_perawatan', '%' . htmlspecialchars($_POST['layanan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '%')
      ->limit(10)
      ->toArray();
    echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
    exit();
  }

  public function postProviderList()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('dokter')->like('nm_dokter', $key)->where('status', '1')->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_dokter"] . ': ' . $row["nm_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      }
      echo $output;
    }

    exit();

  }

  public function postProviderList2()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('petugas')->like('nama', $key)->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["nip"] . ': ' . $row["nama"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      }
      echo $output;
    }

    exit();

  }

  public function postMaxid()
  {
    $urut = $this->db('reg_periksa')
      ->where('tgl_registrasi', date('Y-m-d'))
      ->nextRightNumber('no_rawat', 6);

    $next_no_rawat = date('Y/m/d') . '/' . sprintf('%06d', $urut);

    echo $next_no_rawat;

    exit();
  }

  public function postMaxAntrian()
  {
    $urut = $this->db('reg_periksa')
      ->where('kd_poli', $this->settings('settings', 'laboratorium'))
      ->where('tgl_registrasi', date('Y-m-d'))
      ->nextRightNumber('no_reg', 3);

    echo sprintf('%03d', $urut);

    exit();
  }

  public function convertNorawat($text)
  {
    setlocale(LC_ALL, 'en_EN');
    $text = str_replace('/', '', trim($text));
    return $text;
  }

  public function postKirimEmail()
  {
    $email = $_POST['email'];
    $nama_lengkap = $_POST['receiver'];
    $file = $_POST['file'];
    $this->sendEmail($email, $nama_lengkap, $file);
    exit();
  }

  private function sendEmail($email, $receiver, $file)
  {
    $binary_content = file_get_contents($file);

    if ($binary_content === false) {
      throw new \Exception("Could not fetch remote content from: '$file'");
    }

    $mail = new PHPMailer(true);
    $temp = @file_get_contents(MODULES . "/laboratorium/email/email.send.html");

    $temp = str_replace("{SITENAME}", $this->core->settings->get('settings.nama_instansi'), $temp);
    $temp = str_replace("{ADDRESS}", $this->core->settings->get('settings.alamat') . " - " . $this->core->settings->get('settings.kota'), $temp);
    $temp = str_replace("{TELP}", $this->core->settings->get('settings.nomor_telepon'), $temp);
    //$temp  = str_replace("{NUMBER}", $number, $temp);

    //$mail->SMTPDebug = SMTP::DEBUG_SERVER; // for detailed debug output
    $mail->isSMTP();
    $mail->Host = $this->settings->get('api.apam_smtp_host');
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $this->settings->get('api.apam_smtp_port');

    $mail->Username = $this->settings->get('api.apam_smtp_username');
    $mail->Password = $this->settings->get('api.apam_smtp_password');

    // Sender and recipient settings
    $mail->setFrom($this->core->settings->get('settings.email'), $this->core->settings->get('settings.nama_instansi'));
    $mail->addAddress($email, $receiver);
    $mail->AddStringAttachment($binary_content, "hasil_laboratorium.pdf", $encoding = 'base64', $type = 'application/pdf');

    // Setting the email content
    $mail->IsHTML(true);
    $mail->Subject = "Hasil pemeriksaan laboratorium anda di " . $this->core->settings->get('settings.nama_instansi');
    $mail->Body = $temp;

    $mail->send();

    if (!$mail->send()) {
      echo 'Error: ' . $mail->ErrorInfo;
    } else {
      echo 'Pesan email telah dikirim.';
    }

  }

  public function postCekWaktu()
  {
    echo date('H:i:s');
    exit();
  }

  public function getJavascript()
  {
    header('Content-type: text/javascript');
    $this->assign['websocket'] = $this->settings->get('settings.websocket');
    $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
    echo $this->draw(MODULES . '/laboratorium/js/admin/laboratorium.js', ['mlite' => htmlspecialchars_array($this->assign)]);
    exit();
  }

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
    $this->core->addJS(url([ADMIN, 'laboratorium', 'javascript']), 'footer');
  }

}
