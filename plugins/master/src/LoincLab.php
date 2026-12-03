<?php

namespace Plugins\Master\Src;

use Systems\Lib\QueryWrapper;

class LoincLab
{

    protected function db($table)
    {
        return new QueryWrapper($table);
    }

    public function getIndex()
    {
      $totalRecords = $this->db('mlite_loinc_lab')->count();
      $offset         = 10;
      $return['halaman']    = 1;
      $return['jml_halaman']    = ceil($totalRecords / $offset);
      $return['jumlah_data']    = $totalRecords;

      $return['list'] = $this->db('mlite_loinc_lab')
        ->desc('Code')
        ->limit(10)
        ->toArray();

      return htmlspecialchars_array($return);
    }

    public function anyForm()
    {
        if (isset($_POST['Code'])){
          $return['form'] = $this->db('mlite_loinc_lab')->where('Code', $_POST['Code'])->oneArray();
        } else {
          $return['form'] = [
            'Code' => '',
            'Display' => '',
            'Component' => '',
            'Property' => '',
            'Timing' => '',
            'System' => '',
            'Scale' => '',
            'Method' => '',
            'CodeSystem' => 'http://loinc.org'
          ];
        }

        return htmlspecialchars_array($return);
    }

    public function anyDisplay()
    {
        $perPage = 10;
        $search = is_string($_POST['cari'] ?? null) ? trim($_POST['cari']) : '';
        $query = $this->db('mlite_loinc_lab');
        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->like('Code', $term)->orLike('Display', $term)->orLike('Component', $term);
        }

        $total = $query->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, (int) ($_POST['halaman'] ?? 1)));
        $return = [
            'jumlah_data' => $total,
            'jml_halaman' => $pages,
            'halaman' => $page,
            'list' => $query->desc('Code')->offset(($page - 1) * $perPage)->limit($perPage)->toArray(),
        ];

        return htmlspecialchars_array($return);
    }

    public function postSave()
    {
      if (!$this->db('mlite_loinc_lab')->where('Code', $_POST['Code'])->oneArray()) {
        $query = $this->db('mlite_loinc_lab')->save($_POST);
      } else {
        $query = $this->db('mlite_loinc_lab')->where('Code', $_POST['Code'])->save($_POST);
      }
      return $query;
    }

    public function postHapus()
    {
      return $this->db('mlite_loinc_lab')->where('Code', $_POST['Code'])->delete();
    }

}
