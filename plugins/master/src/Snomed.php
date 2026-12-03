<?php

namespace Plugins\Master\Src;

use Systems\Lib\QueryWrapper;

class Snomed
{

    protected function db($table)
    {
        return new QueryWrapper($table);
    }

    public function getIndex()
    {
      $totalRecords = $this->db('mlite_snomed')->count();
      $offset         = 10;
      $return['halaman']    = 1;
      $return['jml_halaman']    = ceil($totalRecords / $offset);
      $return['jumlah_data']    = $totalRecords;

      $return['list'] = $this->db('mlite_snomed')
        ->desc('id')
        ->limit(10)
        ->toArray();

      return htmlspecialchars_array($return);
    }

    public function anyForm()
    {
        if (isset($_POST['id'])){
          $return['form'] = $this->db('mlite_snomed')->where('id', $_POST['id'])->oneArray();
        } else if (isset($_POST['kode'])){
          $return['form'] = $this->db('mlite_snomed')->where('kode', $_POST['kode'])->oneArray();
        } else {
          $return['form'] = [
            'id' => '',
            'kode' => '',
            'istilah' => ''
          ];
        }

        return htmlspecialchars_array($return);
    }

    public function anyDisplay()
    {
        $perPage = 10;
        $search = is_string($_POST['cari'] ?? null) ? trim($_POST['cari']) : '';
        $query = $this->db('mlite_snomed');
        if ($search !== '') {
            $query->like('kode', '%' . $search . '%')->orLike('istilah', '%' . $search . '%');
        }

        $total = $query->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, (int) ($_POST['halaman'] ?? 1)));
        $return = [
            'jumlah_data' => $total,
            'jml_halaman' => $pages,
            'halaman' => $page,
            'list' => $query->desc('id')->offset(($page - 1) * $perPage)->limit($perPage)->toArray(),
        ];

        return htmlspecialchars_array($return);
    }

    public function postSave()
    {
      if (empty($_POST['id'])) {
        $query = $this->db('mlite_snomed')->save($_POST);
      } else {
        $query = $this->db('mlite_snomed')->where('id', $_POST['id'])->save($_POST);
      }
      return $query;
    }

    public function postHapus()
    {
      if (isset($_POST['id'])) {
          return $this->db('mlite_snomed')->where('id', $_POST['id'])->delete();
      }
      if (isset($_POST['kode'])) {
          return $this->db('mlite_snomed')->where('kode', $_POST['kode'])->delete();
      }
      return false;
    }

}
