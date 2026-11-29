<?php

namespace Plugins\Master\Src;

use Systems\Lib\QueryWrapper;


class Petugas
{

    protected function db($table)
    {
        return new QueryWrapper($table);
    }

    public function getIndex()
    {

      $totalRecords = $this->db('petugas')
        ->select('nip')
        ->toArray();
      $offset         = 10;
      $return['halaman']    = 1;
      $totalRecordsCount = is_array($totalRecords) ? count($totalRecords) : 0;
      $return['jml_halaman']    = ceil($totalRecordsCount / $offset);
      $return['jumlah_data']    = $totalRecordsCount;

      $return['list'] = $this->db('petugas')
        ->join('jabatan', 'jabatan.kd_jbtn=petugas.kd_jbtn')
        ->desc('nip')
        ->limit(10)
        ->toArray();

      return $return;

    }

    public function anyForm()
    {
        $return['pegawai'] = $this->db('pegawai')->select(['nik', 'nama', 'jk', 'tmp_lahir', 'tgl_lahir', 'alamat', 'gol_darah', 'agama', 'stts_nikah'])->asc('nama')->toArray();
        $return['jabatan'] = $this->db('jabatan')->toArray();
        $nip = is_string($_POST['nip'] ?? null) ? $_POST['nip'] : '';
        $return['editing'] = $nip !== '';
        if ($return['editing']) {
          $return['form'] = $this->db('petugas')->where('nip', $nip)->oneArray();
        } else {
          $return['form'] = [
            'nip' => '',
            'nama' => '',
            'jk' => '',
            'tmp_lahir' => '',
            'tgl_lahir' => '',
            'gol_darah' => '',
            'agama' => '',
            'stts_nikah' => '',
            'alamat' => '',
            'kd_jbtn' => '',
            'no_telp' => '',
            'status' => ''
          ];
        }

        return $return;
    }

    public function anyDisplay()
    {

        $perpage = '10';
        $totalRecords = $this->db('petugas')
          ->select('nip')
          ->toArray();
        $offset         = 10;
        $return['halaman']    = 1;
        $totalRecordsCount = is_array($totalRecords) ? count($totalRecords) : 0;
        $return['jml_halaman']    = ceil($totalRecordsCount / $offset);
        $return['jumlah_data']    = $totalRecordsCount;

        $return['list'] = $this->db('petugas')
          ->join('jabatan', 'jabatan.kd_jbtn=petugas.kd_jbtn')
          ->desc('nip')
          ->offset(0)
          ->limit($perpage)
          ->toArray();

        if(isset($_POST['cari'])) {
          $return['list'] = $this->db('petugas')
            ->join('jabatan', 'jabatan.kd_jbtn=petugas.kd_jbtn')
            ->like('nip', '%'.$_POST['cari'].'%')
            ->orLike('nama', '%'.$_POST['cari'].'%')
            ->desc('nip')
            ->offset(0)
            ->limit($perpage)
            ->toArray();
          $jumlah_data = is_array($return['list']) ? count($return['list']) : 0;
          $jml_halaman = ceil($jumlah_data / $offset);
        }
        if(isset($_POST['halaman'])){
          $offset     = (($_POST['halaman'] - 1) * $perpage);
          $return['list'] = $this->db('petugas')
            ->join('jabatan', 'jabatan.kd_jbtn=petugas.kd_jbtn')
            ->desc('nip')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();
          $return['halaman'] = $_POST['halaman'];
        }

        return $return;
    }

    public function postSave()
    {
        $input = [];
        foreach (['nip', 'kd_jbtn', 'status', 'no_telp'] as $field) {
            $input[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
        }
        $errors = [];
        $employee = $input['nip'] === '' ? null : $this->db('pegawai')->where('nik', $input['nip'])->oneArray();
        if (!$employee) {
            $errors['nip'] = 'Pilih pegawai yang sudah terdaftar di Kepegawaian.';
        }
        if ($input['kd_jbtn'] === '' || !$this->db('jabatan')->where('kd_jbtn', $input['kd_jbtn'])->oneArray()) {
            $errors['kd_jbtn'] = 'Pilih jabatan dari daftar. Jika daftar kosong, tambahkan Jabatan di Master Data terlebih dahulu.';
        }
        if (!in_array($input['status'], ['0', '1'], true)) {
            $errors['status'] = 'Pilih status petugas.';
        }
        if (mb_strlen($input['no_telp']) > 13) {
            $errors['no_telp'] = 'Nomor telepon maksimal 13 karakter.';
        }
        if ($errors) {
            return ['status' => 'error', 'message' => 'Periksa isian petugas.', 'errors' => $errors];
        }

        $query = $this->db('petugas')->where('nip', $input['nip']);
        $existing = $query->oneArray();
        $editing = ($_POST['action'] ?? null) === 'update' || (!isset($_POST['action']) && $existing);
        if (!$editing && $existing) {
            return ['status' => 'error', 'message' => 'Pegawai ini sudah terdaftar sebagai petugas. Buka data petugas dari daftar untuk mengubahnya.',
                'errors' => ['nip' => 'Pilih pegawai lain untuk menambahkan petugas baru.']];
        }
        if ($editing && !$existing) {
            return ['status' => 'error', 'message' => 'Petugas sudah tidak tersedia. Buka kembali daftar petugas.'];
        }

        $input['no_telp'] = $input['no_telp'] === '' ? null : $input['no_telp'];
        $pdo = $this->db('pegawai')->pdo();
        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $statement = $pdo->prepare('SELECT * FROM pegawai WHERE nik = ?' . $lock);
            $statement->execute([$input['nip']]);
            $employee = $statement->fetch(\PDO::FETCH_ASSOC);
            if (!$employee) {
                $pdo->rollBack();
                return ['status' => 'error', 'message' => 'Pegawai sudah tidak tersedia di Kepegawaian.'];
            }
            $input += [
                'nama' => $employee['nama'],
                'jk' => ['Pria' => 'L', 'Wanita' => 'P'][$employee['jk']] ?? null,
                'tmp_lahir' => $employee['tmp_lahir'],
                'tgl_lahir' => $employee['tgl_lahir'] === '0000-00-00' ? null : $employee['tgl_lahir'],
                'alamat' => $employee['alamat'],
                'gol_darah' => $employee['gol_darah'],
                'agama' => $employee['agama'],
                'stts_nikah' => $employee['stts_nikah'],
            ];
            if ($editing) {
                $this->db('petugas')->where('nip', $input['nip'])->update($input);
            } else {
                $this->db('petugas')->save($input);
            }
            $pdo->commit();
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!$editing && (int) $e->getCode() === 23000 && $this->db('petugas')->where('nip', $input['nip'])->oneArray()) {
                return ['status' => 'error', 'message' => 'Pegawai ini sudah terdaftar sebagai petugas. Buka data petugas dari daftar.'];
            }
            error_log('Gagal menyimpan petugas (kode ' . $e->getCode() . ')');
            return ['status' => 'error', 'message' => 'Data petugas belum tersimpan. Muat ulang daftar pegawai dan jabatan sebelum mencoba kembali.'];
        }

        return ['status' => 'success', 'message' => 'Data petugas berhasil disimpan.'];
    }

    public function postHapus()
    {
        $nip = is_string($_POST['nip'] ?? null) ? trim($_POST['nip']) : '';
        $query = $this->db('petugas')->where('nip', $nip);
        try {
            $deleted = $query->delete();
            if ($deleted instanceof \PDOStatement ? $deleted->rowCount() === 0 : !$deleted) {
                return ['status' => 'error', 'message' => 'Petugas tidak ditemukan. Muat ulang daftar petugas.'];
            }
        } catch (\Exception $e) {
            if ((int) $e->getCode() === 23000) {
                return ['status' => 'error', 'message' => 'Petugas masih digunakan pada data lain. Ubah status menjadi Tidak Aktif untuk menonaktifkannya.'];
            }
            error_log('Gagal menghapus petugas (kode ' . $e->getCode() . ')');
            return ['status' => 'error', 'message' => 'Petugas belum terhapus. Periksa daftar petugas sebelum mencoba kembali.'];
        }

        return ['status' => 'success', 'message' => 'Data petugas berhasil dihapus.'];
    }
}
