<?php

namespace Plugins\Master\Src;

use Systems\Lib\QueryWrapper;


class JnsPerawatanLab
{

    protected function db($table)
    {
        return new QueryWrapper($table);
    }

    public function getIndex()
    {

      $totalRecords = $this->db('jns_perawatan_lab')
        ->where('status', '1')
        ->select('kd_jenis_prw')
        ->toArray();
      $offset         = 20;
      $return['halaman']    = 1;
      $return['jml_halaman']    = ceil(count($totalRecords) / $offset);
      $return['jumlah_data']    = count($totalRecords);

      $return['list'] = $this->db('jns_perawatan_lab')
        ->join('penjab', 'penjab.kd_pj=jns_perawatan_lab.kd_pj')
        ->where('jns_perawatan_lab.status', '1')
        ->desc('kd_jenis_prw')
        ->limit(20)
        ->toArray();

      return $return;

    }

    public function anyForm()
    {
        $return['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
        $return['kelas'] = ['Kelas 1','Kelas 2','Kelas 3','Kelas Utama','Kelas VIP','Kelas VVIP'];
        $selected = is_string($_POST['kd_jenis_prw'] ?? null)
          ? $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray() : null;
        $categories = $this->db('mlite_lab_kategori')->asc('nama')->toArray();
        $return['kategori'] = htmlspecialchars_array(array_values(array_filter($categories, static fn ($row) =>
          (int) $row['aktif'] === 1 || $row['kode'] === ($selected['kategori'] ?? null))));
        if ($selected){
          $return['form'] = $selected;
        } else {
          $return['form'] = [
            'kd_jenis_prw' => '',
            'nm_perawatan' => '',
            'bagian_rs' => 0,
            'bhp' => 0,
            'tarif_perujuk' =>0,
            'tarif_tindakan_dokter' => 0,
            'tarif_tindakan_petugas' => 0,
            'kso' => 0,
            'menejemen' => 0,
            'total_byr' => 0,
            'kd_pj' => '',
            'status' => '',
            'kelas' => '',
            'kategori' => ''
          ];
        }

        return $return;
    }

    public function anyTemplateLaboratorium()
    {

      $return['kd_jenis_prw'] = $_POST['kd_jenis_prw'];
      $return['list'] = $this->db('template_laboratorium')
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->toArray();

      return $return;

    }

    public function anyDisplay()
    {

        $perpage = '20';
        $totalRecords = $this->db('jns_perawatan_lab')
          ->where('status', '1')
          ->select('kd_jenis_prw')
          ->toArray();
        $offset         = 20;
        $return['halaman']    = 1;
        $return['jml_halaman']    = ceil(count($totalRecords) / $offset);
        $return['jumlah_data']    = count($totalRecords);

        $return['list'] = $this->db('jns_perawatan_lab')
          ->join('penjab', 'penjab.kd_pj=jns_perawatan_lab.kd_pj')
          ->where('jns_perawatan_lab.status', '1')
          ->desc('kd_jenis_prw')
          ->offset(0)
          ->limit($perpage)
          ->toArray();

        if(isset($_POST['cari'])) {
          $return['list'] = $this->db('jns_perawatan_lab')
            ->join('penjab', 'penjab.kd_pj=jns_perawatan_lab.kd_pj')
            ->where('jns_perawatan_lab.status', '1')
            ->like('nm_perawatan', '%'.$_POST['cari'].'%')
            ->desc('kd_jenis_prw')
            ->offset(0)
            ->limit($perpage)
            ->toArray();
          $jumlah_data = count($return['list']);
          $jml_halaman = ceil($jumlah_data / $offset);
        }
        if(isset($_POST['halaman'])){
          $offset     = (($_POST['halaman'] - 1) * $perpage);
          $return['list'] = $this->db('jns_perawatan_lab')
            ->join('penjab', 'penjab.kd_pj=jns_perawatan_lab.kd_pj')
            ->where('jns_perawatan_lab.status', '1')
            ->desc('kd_jenis_prw')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();
          $return['halaman'] = $_POST['halaman'];
        }

        return $return;
    }

    public function postSave()
    {
      $pdo = $this->db('jns_perawatan_lab')->pdo();
      $lab = new \Systems\Lib\LabResults($pdo);
      $treatment = (string) ($_POST['kd_jenis_prw'] ?? '');
      $previous = $lab->first('SELECT kategori FROM jns_perawatan_lab WHERE kd_jenis_prw = ?', [$treatment]);
      $code = (string) ($_POST['kategori'] ?? ($previous['kategori'] ?? ''));
      try {
        $pdo->beginTransaction();
        $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $category = $lab->first('SELECT aktif FROM mlite_lab_kategori WHERE kode = ?' . $lock, [$code]);
        if (!$category || ((int) $category['aktif'] !== 1 && $code !== ($previous['kategori'] ?? null))) {
          throw new \InvalidArgumentException('Pilih kategori layanan laboratorium yang aktif.');
        }
        $fields = $_POST;
        unset($fields['tipe_pemeriksaan'], $fields['format_nama']);
        $current = $previous ? $lab->lockTreatment($treatment) : [];
        if ($current && array_key_exists('nm_perawatan', $fields) && $fields['nm_perawatan'] !== $current['nm_perawatan']) {
          $fields['format_nama'] = '';
        }
        if (($current['tipe_pemeriksaan'] ?? null) === 'single' && array_key_exists('nm_perawatan', $fields)) {
          $fields['nm_perawatan'] = $lab->examinationName($fields['nm_perawatan']);
          $lab->write('UPDATE template_laboratorium SET Pemeriksaan = ? WHERE kd_jenis_prw = ?', [$fields['nm_perawatan'], $treatment]);
        }
        $query = $this->db('jns_perawatan_lab');
        $result = $previous ? $query->where('kd_jenis_prw', $treatment)->update($fields) : $query->save($fields);
        $lab->write('UPDATE mlite_lab_kategori SET pernah_dipakai = 1 WHERE kode = ?', [$code]);
        $pdo->commit();
        return $result;
      } catch (\Exception $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        throw $e;
      }
    }

    public function postHapus()
    {
      return $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->delete();
    }

    public function nextCode(): string
    {
      $urut = $this->db('jns_perawatan_lab')
          ->nextRightNumber('kd_jenis_prw', 3);

      do {
        $code = 'LAB' . sprintf('%03d', $urut++);
      } while ($this->db('jns_perawatan_lab')->where('kd_jenis_prw', $code)->oneArray());

      return $code;
    }

    public function postMaxId()
    {
      echo $this->nextCode();
      exit();
    }

    public function postData()
    {
        $draw = $_POST['draw'] ?? 0;
        $row1 = $_POST['start'] ?? 0;
        $rowperpage = $_POST['length'] ?? 10;
        $columnIndex = $_POST['order'][0]['column'] ?? 0;
        $columnName = $_POST['columns'][$columnIndex]['data'] ?? 'kd_jenis_prw';
        $columnSortOrder = strtolower($_POST['order'][0]['dir'] ?? 'asc');
        if (!in_array($columnSortOrder, ['asc', 'desc'])) {
            $columnSortOrder = 'asc';
        }
        $searchValue = $_POST['search']['value'] ?? '';

        $search_field = $_POST['search_field_jns_perawatan_lab'] ?? '';
        $search_text = $_POST['search_text_jns_perawatan_lab'] ?? '';

        $searchQuery = "";
        $allowedColumns = ['kd_jenis_prw','nm_perawatan','bagian_rs','bhp','tarif_perujuk','tarif_tindakan_dokter','tarif_tindakan_petugas','kso','menejemen','total_byr','kd_pj','status','kelas','kategori'];
        
        if (!in_array($columnName, $allowedColumns)) {
            $columnName = 'kd_jenis_prw';
        }

        if (!empty($search_text) && in_array($search_field, $allowedColumns)) {
            $searchQuery .= " AND (`" . $search_field . "` LIKE :search_text) ";
        }

        $stmt = $this->db()->pdo()->prepare("SELECT COUNT(*) AS allcount FROM jns_perawatan_lab");
        $stmt->execute();
        $records = $stmt->fetch();
        $totalRecords = $records['allcount'];

        $stmt = $this->db()->pdo()->prepare("SELECT COUNT(*) AS allcount FROM jns_perawatan_lab WHERE 1=1 $searchQuery");
        if (!empty($search_text) && in_array($search_field, $allowedColumns)) {
            $stmt->bindValue(':search_text', "%$search_text%", \PDO::PARAM_STR);
        }
        $stmt->execute();
        $records = $stmt->fetch();
        $totalRecordwithFilter = $records['allcount'];

        $sql = "SELECT * FROM jns_perawatan_lab WHERE 1=1 $searchQuery ORDER BY `$columnName` $columnSortOrder LIMIT :row1, :rowperpage";
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->bindValue(':row1', intval($row1), \PDO::PARAM_INT);
        $stmt->bindValue(':rowperpage', intval($rowperpage), \PDO::PARAM_INT);
        if (!empty($search_text) && in_array($search_field, $allowedColumns)) {
            $stmt->bindValue(':search_text', "%$search_text%", \PDO::PARAM_STR);
        }
        $stmt->execute();
        $result = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $data = [];
        foreach ($result as $row) {
            $data[] = [
                'kd_jenis_prw'=>htmlspecialchars($row['kd_jenis_prw'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'nm_perawatan'=>htmlspecialchars($row['nm_perawatan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'bagian_rs'=>$row['bagian_rs'],
                'bhp'=>$row['bhp'],
                'tarif_perujuk'=>$row['tarif_perujuk'],
                'tarif_tindakan_dokter'=>$row['tarif_tindakan_dokter'],
                'tarif_tindakan_petugas'=>$row['tarif_tindakan_petugas'],
                'kso'=>$row['kso'],
                'menejemen'=>$row['menejemen'],
                'total_byr'=>$row['total_byr'],
                'kd_pj'=>htmlspecialchars($row['kd_pj'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'status'=>htmlspecialchars($row['status'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'kelas'=>htmlspecialchars($row['kelas'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'kategori'=>htmlspecialchars($row['kategori'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ];
        }

        echo json_encode([
            "draw" => intval(htmlspecialchars($draw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            "iTotalRecords" => $totalRecords,
            "iTotalDisplayRecords" => $totalRecordwithFilter,
            "aaData" => htmlspecialchars_array($data)
        ]);
        exit();
    }

}
