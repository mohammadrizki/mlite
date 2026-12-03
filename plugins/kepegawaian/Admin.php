<?php

namespace Plugins\Kepegawaian;

use Systems\AdminModule;

class Admin extends AdminModule
{
    private const OPTIONAL_CHOICES = [
        'gol_darah' => ['Golongan Darah', ['A', 'B', 'O', 'AB', '-']],
        'stts_nikah' => ['Status Nikah', ['BELUM MENIKAH', 'MENIKAH', 'JANDA', 'DUDHA', 'JOMBLO']],
    ];

    public $assign;
    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Data Pegawai' => 'index',
            'Tambah Baru' => 'add',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Data Pegawai', 'url' => url([ADMIN, 'kepegawaian', 'index']), 'icon' => 'group', 'desc' => 'Data Pegawai'],
        ['name' => 'Add Pegawai', 'url' => url([ADMIN, 'kepegawaian', 'add']), 'icon' => 'group', 'desc' => 'Tambah Data Pegawai'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function getIndex($page = 1)
    {

        $this->_addHeaderFiles();

        $rows = $this->db('pegawai')->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['editURL'] = url([ADMIN, 'kepegawaian', 'edit', $row['id']]);
                $row['viewURL'] = url([ADMIN, 'kepegawaian', 'view', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['getStatus'] = isset($_GET['status']);
        $this->assign['printURL'] = url([ADMIN, 'kepegawaian', 'print']);

        return $this->draw('index.html', ['pegawai' => htmlspecialchars_array($this->assign)]);

    }

    public function getAdd()
    {
        $this->_addHeaderFiles();
        $this->assign['form'] = [
              'nik' => '',
              'nama' => '',
              'jk' => '',
              'jbtn' => '-',
              'jnj_jabatan' => '',
              'kode_kelompok' => '',
              'kode_resiko' => '',
              'kode_emergency' => '',
              'departemen' => '',
              'bidang' => '',
              'stts_wp' => '',
              'stts_kerja' => '',
              'npwp' => '0',
              'pendidikan' => '',
              'gapok' => '0',
              'tmp_lahir' => '',
              'tgl_lahir' => '',
              'alamat' => '',
              'kota' => '',
              'mulai_kerja' => date('Y-m-d'),
              'ms_kerja' => '',
              'indexins' => '',
              'bpd' => '',
              'rekening' => '0',
              'stts_aktif' => '',
              'wajibmasuk' => '0',
              'pengurang' => '0',
              'indek' => '0',
              'mulai_kontrak' => date('Y-m-d'),
              'cuti_diambil' => '0',
              'dankes' => '0',
              'photo' => '',
              'no_ktp' => '0',
              'gol_darah' => '',
              'agama' => '',
              'stts_nikah' => '',
              'qrCode' => ''
        ];
        $this->restoreForm();

        $this->assign['title'] = 'Tambah Pegawai';
        $this->assign['jk'] = ['Pria','Wanita'];
        $this->assign['ms_kerja'] = ['<1','PT','FT>1'];
        $this->assign['stts_aktif'] = ['AKTIF','CUTI','KELUAR','TENAGA LUAR'];
        $this->assign['jnj_jabatan'] = $this->db('jnj_jabatan')->toArray();
        $this->assign['kelompok_jabatan'] = $this->db('kelompok_jabatan')->toArray();
        $this->assign['resiko_kerja'] = $this->db('resiko_kerja')->toArray();
        $this->assign['departemen'] = $this->db('departemen')->toArray();
        $this->assign['bidang'] = $this->db('bidang')->toArray();
        $this->assign['stts_wp'] = $this->db('stts_wp')->toArray();
        $this->assign['stts_kerja'] = $this->db('stts_kerja')->toArray();
        $this->assign['pendidikan'] = $this->db('pendidikan')->toArray();
        $this->assign['bank'] = $this->db('bank')->toArray();
        $this->assign['emergency_index'] = $this->db('emergency_index')->toArray();

        $this->assign['fotoURL'] = url(MODULES.'/kepegawaian/img/default.png');

        return $this->draw('form.html', ['pegawai' => htmlspecialchars_array($this->assign)]);
    }

    public function getEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('pegawai')->oneArray($id);
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->restoreForm();
            $this->assign['title'] = 'Edit Pegawai';

            $this->assign['jk'] = ['Pria','Wanita'];
            $this->assign['ms_kerja'] = ['<1','PT','FT>1'];
            $this->assign['stts_aktif'] = ['AKTIF','CUTI','KELUAR','TENAGA LUAR'];
            $this->assign['jnj_jabatan'] = $this->db('jnj_jabatan')->toArray();
            $this->assign['kelompok_jabatan'] = $this->db('kelompok_jabatan')->toArray();
            $this->assign['resiko_kerja'] = $this->db('resiko_kerja')->toArray();
            $this->assign['departemen'] = $this->db('departemen')->toArray();
            $this->assign['bidang'] = $this->db('bidang')->toArray();
            $this->assign['stts_wp'] = $this->db('stts_wp')->toArray();
            $this->assign['stts_kerja'] = $this->db('stts_kerja')->toArray();
            $this->assign['pendidikan'] = $this->db('pendidikan')->toArray();
            $this->assign['bank'] = $this->db('bank')->toArray();
            $this->assign['emergency_index'] = $this->db('emergency_index')->toArray();

            $this->assign['fotoURL'] = empty($row['photo']) || $row['photo'] === '-'
                ? url(MODULES.'/kepegawaian/img/default.png')
                : WEBAPPS_URL.'/penggajian/'.$row['photo'];

            return $this->draw('form.html', ['pegawai' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'kepegawaian', 'index']));
        }
    }

    public function getView($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('pegawai')->oneArray($id);

        if (!empty($row)) {
            $this->assign['pegawai'] = $row;
            $this->assign['petugas'] = $this->db('petugas')->select('no_telp')->where('nip', $row['nik'])->oneArray();
            $this->assign['stts_wp'] = $this->db('stts_wp')->where('stts',$row['stts_wp'])->oneArray();
            $this->assign['manageURL'] = url([ADMIN, 'kepegawaian', 'index']);

            $this->assign['fotoURL'] = url(MODULES.'/kepegawaian/img/default.png');
            if(!empty($row['photo'])) {
              $this->assign['fotoURL'] = WEBAPPS_URL.'/penggajian/'.$row['photo'];
            }

            return $this->draw('view.html', ['kepegawaian' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'kepegawaian', 'index']));
        }
    }

    private function restoreForm(): void
    {
        $previous = getRedirectData();
        $this->assign['form'] = array_replace($this->assign['form'], $previous['values'] ?? []);
        $this->assign['errors'] = $previous['errors'] ?? [];
        $this->assign['reselectPhoto'] = $previous['reselectPhoto'] ?? false;
        foreach (self::OPTIONAL_CHOICES as $field => [, $options]) {
            $this->assign[$field . '_options'] = $options;
        }
    }

    public function postSave($id = null)
    {
        $location = $id ? url([ADMIN, 'kepegawaian', 'edit', $id]) : url([ADMIN, 'kepegawaian', 'add']);
        $pegawai = $id ? $this->db('pegawai')->oneArray($id) : null;
        if ($id && !$pegawai) {
            $this->notify('failure', 'Pegawai tidak ditemukan. Buka kembali data dari daftar pegawai.');
            redirect(url([ADMIN, 'kepegawaian', 'index']));
        }

        $textFields = [
            'nik' => ['Kode Pegawai (NIP)', 20], 'nama' => ['Nama Pegawai', 50], 'jbtn' => ['Jabatan', 25],
            'npwp' => ['Nomor NPWP', 15], 'tmp_lahir' => ['Tempat Lahir', 20], 'alamat' => ['Alamat', 60],
            'agama' => ['Agama', 12], 'kota' => ['Kota', 20], 'rekening' => ['Rekening', 25], 'no_ktp' => ['Nomor KTP', 20],
        ];
        $lists = [
            'jnj_jabatan' => ['Jenjang Jabatan', 'jnj_jabatan', 'kode'],
            'kode_kelompok' => ['Kelompok Jabatan', 'kelompok_jabatan', 'kode_kelompok'],
            'kode_resiko' => ['Risiko Kerja', 'resiko_kerja', 'kode_resiko'],
            'kode_emergency' => ['Emergency', 'emergency_index', 'kode_emergency'],
            'departemen' => ['Departemen', 'departemen', 'dep_id'],
            'bidang' => ['Bidang', 'bidang', 'nama'],
            'stts_wp' => ['Status Wajib Pajak', 'stts_wp', 'stts'],
            'stts_kerja' => ['Status Kerja', 'stts_kerja', 'stts'],
            'pendidikan' => ['Pendidikan', 'pendidikan', 'tingkat'],
            'indexins' => ['Indexins', 'departemen', 'dep_id'],
            'bpd' => ['BPD', 'bank', 'namabank'],
        ];
        $choices = [
            'jk' => ['Jenis Kelamin', ['Pria', 'Wanita']],
            'ms_kerja' => ['Masa Kerja', ['<1', 'PT', 'FT>1']],
            'stts_aktif' => ['Status Aktif', ['AKTIF', 'CUTI', 'KELUAR', 'TENAGA LUAR']],
        ];
        $dates = ['tgl_lahir' => 'Tanggal Lahir', 'mulai_kerja' => 'Mulai Kerja', 'mulai_kontrak' => 'Mulai Kontrak'];
        $numbers = [
            'gapok' => 'Gapok', 'wajibmasuk' => 'Wajib Masuk', 'pengurang' => 'Pengurang',
            'indek' => 'Index', 'cuti_diambil' => 'Cuti Diambil', 'dankes' => 'Dankes',
        ];
        $data = [];
        foreach (array_keys($textFields + $lists + $choices + self::OPTIONAL_CHOICES + $dates + $numbers) as $field) {
            $data[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : ($pegawai[$field] ?? '');
        }
        $values = $data;
        $file = $_FILES['photo'] ?? [];
        $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $hasPhoto = $uploadError !== UPLOAD_ERR_NO_FILE;
        $reject = static function (array $errors) use ($location, $values, $hasPhoto) {
            redirect($location, ['values' => $values, 'errors' => $errors, 'reselectPhoto' => $hasPhoto]);
        };
        $errors = [];
        foreach ($textFields as $field => [$label, $limit]) {
            if (in_array($field, ['nik', 'nama'], true) && $data[$field] === '') {
                $errors[$field] = 'Isi ' . $label . '.';
            } elseif (mb_strlen($data[$field]) > $limit) {
                $errors[$field] = $label . ' maksimal ' . $limit . ' karakter.';
            }
        }
        foreach ($choices as $field => [$label, $options]) {
            if (!in_array($data[$field], $options, true)) {
                $errors[$field] = 'Pilih ' . $label . '.';
            }
        }
        foreach (self::OPTIONAL_CHOICES as $field => [$label, $options]) {
            if ($data[$field] !== '' && !in_array($data[$field], $options, true)) {
                $errors[$field] = 'Pilih ' . $label . ' dari daftar.';
            }
        }
        $identity = [];
        foreach (['gol_darah', 'agama', 'stts_nikah'] as $field) {
            $identity[$field] = $data[$field] = $data[$field] === '' ? null : $data[$field];
        }
        foreach ($lists as $field => [$label, $table, $column]) {
            if ($data[$field] === '' || !$this->db($table)->where($column, $data[$field])->oneArray()) {
                $errors[$field] = $this->db($table)->limit(1)->oneArray()
                    ? 'Pilih ' . $label . ' dari daftar.'
                    : 'Daftar ' . $label . ' kosong. Minta admin menambahkan pilihan terlebih dahulu.';
            }
        }
        foreach ($dates as $field => $label) {
            if ($field === 'mulai_kontrak' && $data[$field] === '') {
                $data[$field] = null;
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $data[$field]);
            if (!$date || $date->format('Y-m-d') !== $data[$field]) {
                $errors[$field] = 'Isi ' . $label . ' yang valid (YYYY-MM-DD).';
            }
        }
        foreach ($numbers as $field => $label) {
            if ($data[$field] === '') {
                $data[$field] = '0';
            }
            if (in_array($field, ['wajibmasuk', 'indek', 'cuti_diambil'], true)) {
                $limit = $field === 'cuti_diambil' ? 2147483647 : 127;
                if (!preg_match('/^\d+$/D', $data[$field]) || (float) $data[$field] > $limit) {
                    $errors[$field] = 'Isi ' . $label . ' dengan bilangan bulat dari 0 sampai ' . $limit . '.';
                }
            } elseif (!is_numeric($data[$field]) || !is_finite((float) $data[$field])) {
                $errors[$field] = 'Isi ' . $label . ' dengan angka, misalnya 1000 atau 1000.50.';
            }
        }

        $findDuplicate = function () use ($data, $id) {
            $query = $this->db('pegawai')->where('nik', $data['nik']);
            return ($id ? $query->where('id', '!=', $id) : $query)->oneArray();
        };
        $duplicate = 'Kode Pegawai (NIP) sudah digunakan. Masukkan kode yang berbeda.';
        if (!isset($errors['nik']) && $findDuplicate()) {
            $errors['nik'] = $duplicate;
        }
        if ($errors) {
            $reject($errors);
        }

        $photoPath = null;
        $pdo = $this->db()->pdo();
        try {
            if ($hasPhoto) {
                $image = new \Systems\Lib\Image;
                if ($uploadError !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !$image->load($file['tmp_name'])) {
                    $reject(['photo' => 'Foto gagal dimuat. Pilih kembali gambar JPG, PNG, atau GIF.']);
                }
                $size = min($image->getInfos('width'), $image->getInfos('height'));
                $image->crop(0, 0, $size, $size);
                if ($size > 512) {
                    $image->resize(512, 512);
                }
                $data['photo'] = 'pages/pegawai/photo/' . bin2hex(random_bytes(12)) . '.' . $image->getInfos('type');
                $photoPath = WEBAPPS_PATH . '/penggajian/' . $data['photo'];
                $dir = dirname($photoPath);
                if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) || !$image->save($photoPath)) {
                    $reject(['photo' => 'Foto belum tersimpan. Coba simpan tanpa foto atau hubungi admin.']);
                }
            } elseif (!$id) {
                $data['photo'] = null;
            }

            $pdo->beginTransaction();
            $query = $this->db('pegawai');
            if ($id) {
                $query->where('id', $id);
            }
            if (!$query->save($data)) {
                throw new \RuntimeException('Gagal menyimpan pegawai');
            }
            if ($id) {
                $this->db('petugas')->where('nip', $data['nik'])->update($identity);
            }
            $pdo->commit();
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($photoPath && is_file($photoPath)) {
                unlink($photoPath);
            }
            if ((int) $e->getCode() === 23000 && $findDuplicate()) {
                $reject(['nik' => $duplicate]);
            }
            error_log('Gagal menyimpan pegawai (kode ' . $e->getCode() . ')');
            $reject(['form' => 'Data pegawai belum disimpan. Coba lagi. Jika masalah berulang, hubungi admin.']);
        }

        $this->notify('success', 'Data pegawai berhasil disimpan.');
        redirect($location);
    }

    public function getPrint()
    {
        $pegawai = $this->db('pegawai')->toArray();

        $html = $this->draw('cetak.pegawai.html', ['pegawai' => $pegawai]);

        /* ===============================
        * OUTPUT HTML (PREVIEW)
        * =============================== */
        echo $html;

        /* ===============================
        * GENERATE PDF
        * =============================== */
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'orientation' => 'L'
        ]);

        $mpdf->SetHTMLHeader($this->core->setPrintHeader('daftar_pegawai'));
        $mpdf->SetHTMLFooter($this->core->setPrintFooter());

        $mpdf->WriteHTML(
            $this->core->setPrintCss('daftar_pegawai'),
            \Mpdf\HTMLParserMode::HEADER_CSS
        );

        $mpdf->WriteHTML(
            $html,
            \Mpdf\HTMLParserMode::HTML_BODY
        );

        // Output PDF ke browser
        $mpdf->Output();

        exit;
    }

    public function getCSS()
    {
        header('Content-type: text/css');
        echo $this->draw(MODULES.'/kepegawaian/css/admin/kepegawaian.css');
        exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/kepegawaian/js/admin/kepegawaian.js');
        exit();
    }

    private function _addHeaderFiles()
    {
        // CSS
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'), 'footer');

        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));

        // MODULE SCRIPTS
        $this->core->addCSS(url([ADMIN, 'kepegawaian', 'css']));
        $this->core->addJS(url([ADMIN, 'kepegawaian', 'javascript']) . '&v=2', 'footer');
    }

}
