// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/laboratorium/form?t=' + mlite.token);
  $("#bukaform").val("Tutup Form");
  $("#bukaform").attr("id", "tutupform");
});

// tombol tutup form diklik
$("#index").on('click', '#tutupform', function(){
  $("#form").hide();
  $("#tutupform").val("Buka Form");
  $("#tutupform").attr("id", "bukaform");
});

// tombol batal diklik
$("#form").on("click", "#batal", function(event){
  $("#pasien").hide();
  $('input:text[name=pasien]').val("");
  $('input:text[name=jk]').val("");
  $('input:text[name=stts_daftar]').val("");
  $('input:text[name=no_tlp]').val("");
  $('input:text[name=no_rawat]').removeAttr("disabled", true);
  $('input:text[name=no_reg]').removeAttr("disabled", true);
  bersih();
});

$("#form").on("click","#no_rawat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/laboratorium/maxid?t=' + mlite.token;
  $.post(url, {
  } ,function(data) {
    $("#no_rawat").val(data);
  });
});

$("#form").on("click","#no_reg", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/laboratorium/maxantrian?t=' + mlite.token;
  var kd_poli = $('select[name=kd_poli]').val();

  $.post(url, {
    kd_poli: kd_poli
  } ,function(data) {
    $("#no_reg").val(data);
  });
});

function tampilkanStatusLab(response, form) {
  var sukses = response && response.status === "success";
  var message = response && response.message
    ? response.message
    : "Penyimpanan belum dapat dikonfirmasi. Periksa daftar sebelum mencoba kembali. Jika sesi berakhir, masuk kembali.";

  form.find(".lab-field-error").removeClass("has-error lab-field-error");
  form.find("[data-lab-invalid]").removeAttr("aria-invalid data-lab-invalid");
  var alert = $("<div>", {class: "alert alert-" + (sukses ? "success" : "danger"), role: sukses ? "status" : "alert"});
  $("<p>").text(message).appendTo(alert);
  var errors = response && response.errors;
  if (errors && Object.keys(errors).length) {
    var list = $("<ul>").appendTo(alert);
    var targets = {no_rkm_medis: "pasien", kd_jenis_prw: "layanan", jam_rawat: "jam_reg", jml_tindakan: "jml_tindakan[]"};
    $.each(errors, function (field, text) {
      $("<li>").text(text).appendTo(list);
      var input = form.find("[name]").filter(function () {
        return this.name === (targets[field] || field);
      }).first();
      input.attr({"aria-invalid": "true", "data-lab-invalid": "1"}).closest(".form-group").addClass("has-error lab-field-error");
    });
  }
  var feedback = form.find(".lab-save-feedback").first();
  if (!feedback.length) feedback = $("#notif");
  feedback.empty().append(alert).show();
  if (!sukses) alert.attr("tabindex", "-1").trigger("focus");
}

$("#form").on("click", "#simpan", function (event) {
  event.preventDefault();
  var form = $(this).closest("#form");
  var button = $(this).prop("disabled", true);
  var baseURL = mlite.url + '/' + mlite.admin;
  var input = {};
  ["no_rawat", "no_reg", "tgl_registrasi", "jam_reg", "no_rkm_medis", "kd_dokter", "kd_pj"].forEach(function (field) {
    input[field] = form.find("[name='" + field + "']").val();
  });
  input.registration_action = form.find("[name=no_rawat]").prop("disabled") ? "update" : "create";

  $.post(baseURL + '/laboratorium/save?t=' + mlite.token, input, function (response) {
    tampilkanStatusLab(response, form);
    if (response.status !== "success") return;
    $("#display").show().load(baseURL + '/laboratorium/display?t=' + mlite.token);
    bersih();
    form.find("[name=no_rawat], [name=no_reg]").prop("disabled", false);
    $("#stts_daftar").empty().hide();
  }, "json").fail(function (request) {
    tampilkanStatusLab(request.responseJSON, form);
  }).always(function () {
    button.prop("disabled", false);
  });
});

$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/laboratorium/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#rincian").on("click","#cetak_hasil", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  window.open(baseURL + '/laboratorium/cetakhasil?no_rawat=' + no_rawat + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("click",".cetak_hasil", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  var tgl_periksa = $(this).attr("data-tgl_periksa");
  var jam = $(this).attr("data-jam_periksa");
  window.open(baseURL + '/laboratorium/cetakhasil?no_rawat=' + no_rawat + '&tgl_periksa=' + tgl_periksa + '&jam=' + jam + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("click","#cetak_permintaan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  window.open(baseURL + '/laboratorium/cetakpermintaan?no_rawat=' + no_rawat + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("click",".cetak_permintaan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  var noorder = $(this).attr("data-noorder");
  window.open(baseURL + '/laboratorium/cetakpermintaan?noorder=' + noorder + '&no_rawat=' + no_rawat + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("keyup", ".parsial_amount_lab", function(event){
  event.preventDefault();
  var v = (this.value || '').replace(/[^0-9]/g, '');
  this.value = v.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
});

$("#rincian").on("click", ".bayar_parsial_lab", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_periksa = $(this).attr("data-tgl_periksa");
  var jam = $(this).attr("data-jam");
  var metode = $('#parsial_metode_lab').val() || 'Tunai';
  var jumlah_bayar = $(this).closest('.input-group').find('.parsial_amount_lab').val();
  jumlah_bayar = (jumlah_bayar || '0').replace(/[^0-9]/g,'');
  if (Number(jumlah_bayar) <= 0) {
    alert('Jumlah bayar wajib diisi.');
    return;
  }

  bootbox.confirm("Simpan pembayaran parsial untuk tindakan laboratorium ini?", function(result){
    if (result) {
      var url = baseURL + '/laboratorium/bayarparsial?t=' + mlite.token;
      $.post(url, {
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw,
        tgl_periksa: tgl_periksa,
        jam: jam,
        status: status,
        metode: metode,
        jumlah_bayar: jumlah_bayar
      }, function(data) {
        var response = {};
        try { response = (typeof data === 'string') ? JSON.parse(data) : data; } catch(e) { response = data; }
        if (response && response.status === 'error') {
          alert(response.message || 'Gagal menyimpan pembayaran parsial.');
          return;
        }
        if (response && response.pembayaran_id) {
          window.open(baseURL + '/laboratorium/notaparsial?show=kecil&pembayaran_id=' + response.pembayaran_id + '&t=' + mlite.token);
        }
        var refreshUrl = baseURL + '/laboratorium/rincian?t=' + mlite.token;
        $.post(refreshUrl, {no_rawat : no_rawat, status: status}, function(html) {
          $("#rincian").html(html).show();
        });
        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
          (response && response.message ? response.message : "Pembayaran parsial berhasil disimpan.")+
          "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
          "</div>").show();
      });
    }
  });
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'laboratorium') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/laboratorium/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/laboratorium/statusdaftar?t=' + mlite.token;

    $.post(url, {no_rawat: no_rawat} ,function(data) {
      $("#stts_daftar").html(data).show();
    });
  });
  {/if}
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/laboratorium/hapus?t=' + mlite.token;
  //var no_rawat = $(this).attr("data-no_rawat");
  var no_rawat = $('input:text[name=no_rawat]').val();

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat
      } ,function(data) {
        // sembunyikan form, tampilkan data yang sudah di perbaharui, tampilkan notif
        $("#display").load(baseURL + '/laboratorium/display?t=' + mlite.token);
        bersih();
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pasien telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

$("#display").on("click", ".sep", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");
  var no_peserta = $(this).attr("data-no_peserta");

  var url = baseURL + '/vclaim/bynokartu/' + no_peserta + '/{?=date('Y-m-d')?}?t=' + mlite.token;

  $.get(url,function(data) {
    var data = JSON.parse(data);
    var json_obj = [data];
    if(!json_obj[0]) {
      alert('Koneksi ke server BPJS terputus. Silahkan ulangi lagi!');
    } else if(json_obj[0].metaData.code == 200) {
      $('.nama_peserta').text(json_obj[0].response.peserta.nama);
      $('#no_kartu_peserta').text(json_obj[0].response.peserta.noKartu);
      $('#no_mr_peserta').text(no_rkm_medis);
      $('#nik_peserta').text(json_obj[0].response.peserta.nik);
      $('#tgl_lahir_peserta').text(json_obj[0].response.peserta.tglLahir);
      $('#status_peserta').text(json_obj[0].response.peserta.statusPeserta.keterangan);
      $('#jenis_peserta').text(json_obj[0].response.peserta.jenisPeserta.keterangan);
      $('.prolainis_peserta').text(json_obj[0].response.peserta.informasi.prolanisPRB);

      var jenis_kelamin = 'Laki-Laki';
      if(json_obj[0].response.peserta.sex == 'P') {
        var jenis_kelamin = 'Perempuan';
      }

      $('input:text[name=sep_jenis_kelamin_nama]').val(jenis_kelamin);
      $('input:text[name=sep_jenis_kelamin_kode]').val(json_obj[0].response.peserta.sex);
      $('input:text[name=sep_tanggal_lahir]').val(json_obj[0].response.peserta.tglLahir);
      $('input:text[name=sep_jenis_peserta]').val(json_obj[0].response.peserta.jenisPeserta.keterangan);
      $('input:text[name=sep_no_kartu]').val(json_obj[0].response.peserta.noKartu);
      $('input:text[name=sep_norm]').val(json_obj[0].response.peserta.mr.noMR);
      $('input:text[name=sep_eksekutif_kode]').val("0");
      $('input:text[name=sep_eksekutif_nama]').val("Tidak");
      $('input:text[name=sep_cob_kode]').val("0");
      $('input:text[name=sep_cob_nama]').val("Tidak");
      $('input:text[name=sep_katarak_kode]').val("0");
      $('input:text[name=sep_katarak_nama]').val("Tidak");
      $('input:text[name=sep_status_kecelakaan_kode]').val("0");
      $('input:text[name=sep_status_kecelakaan_nama]').val("Tidak");
      $('input:text[name=sep_penjamin_kecelakaan_kode]').val("0");
      $('input:text[name=sep_penjamin_kecelakaan_nama]').val("Tidak");
      $('input:text[name=sep_suplesi_kode]').val("0");
      $('input:text[name=sep_suplesi_nama]').val("Tidak");
      $('input:text[name=sep_kelas_kode]').val(json_obj[0].response.peserta.hakKelas.kode);
      $('input:text[name=sep_kelas_nama]').val(json_obj[0].response.peserta.hakKelas.keterangan);
      $('input:text[name=sep_nomor_telepon]').val(json_obj[0].response.peserta.mr.noTelepon);

    } else {
      alert(json_obj[0].metaData.message);
    }
  });

  $('input:text[name=sep_no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $('input:text[name=tgl_registrasi]').val(tgl_registrasi);
  $('input:text[name=nomor_asuransi]').val(no_peserta);
  $('input:text[name=no_kartu_pcare]').val(no_peserta);
  $('input:text[name=no_kartu_rs]').val(no_peserta);
  $("#display").hide();
  $("#form_rincian").hide();
  $("#form").hide();
  $("#notif").hide();
  $("#form_soap").hide();
  $("#form_sep").show();
  $("#bukaform").hide();
});


$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/laboratorium/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status: status} ,function(data) {
    console.log(data);
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/laboratorium/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status } ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/laboratorium/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'selesai';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/laboratorium/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'lunas';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
});

// tombol batal diklik
$("#form_soap").on("click", "#selesai_soap", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
});

// ketika baris data diklik
//$("#display").on("click", ".layanan_obat", function(event){

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/laboratorium/layananlab?t=' + mlite.token;
  var layanan = $('input:text[name=layanan]').val();

  if(layanan!="") {
      $.post(url, {layanan: layanan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#layanan").html(data).show();
        $("#obat").hide();
      });
  }

});
// end pencarian

// ketika baris data diklik
$("#layanan").on("click", ".pilih_layanan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var nm_perawatan = $(this).attr("data-nm_perawatan");
  var biaya = $(this).attr("data-biaya");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_jenis_prw);
  $('input:text[name=nm_perawatan]').val(nm_perawatan);
  $('input:text[name=biaya]').val(biaya);
  $('input:hidden[name=kat]').val(kat);

  var performer = $("#form_rincian [name=performer]");
  var selected = $(this).attr("data-performer");
  performer.val(performer.find("option").toArray().some(function (option) {return option.value === selected;}) ? selected : "default");
  $("#layanan").hide();
  $('#provider').show();
  $('#aturan_pakai').hide();
});

// Tambahkan pemeriksaan dan pertahankan formulir jika penyimpanan gagal.
$("#form_rincian").on("click", "#simpan_rincian", function (event) {
  event.preventDefault();
  var form = $(this).closest("#form_rincian");
  var button = $(this).prop("disabled", true);
  var baseURL = mlite.url + '/' + mlite.admin;
  var input = {};
  ["no_rawat", "kd_jenis_prw", "kode_provider", "tgl_perawatan", "status", "kat", "performer"].forEach(function (field) {
    input[field] = form.find("[name='" + field + "']").val();
  });
  input.jam_rawat = form.find("[name='jam_reg']").val();
  input.jml_tindakan = form.find("[name='jml_tindakan[]']").val();

  $.post(baseURL + '/laboratorium/savedetail?t=' + mlite.token, input, function (response) {
    tampilkanStatusLab(response, form);
    if (response.status !== "success") return;

    $("#display").hide();
    $.post(baseURL + '/laboratorium/rincian?t=' + mlite.token, {
      no_rawat: input.no_rawat, status: input.status
    }, function (data) {
      $("#rincian").html(data).show();
    }).fail(function () {
      tampilkanStatusLab({status: "error", message: "Pemeriksaan sudah disimpan, tetapi daftar belum dapat dimuat ulang. Buka kembali kunjungan untuk melihatnya."}, form);
    });

    form.find("[name='kd_jenis_prw'], [name='nm_perawatan'], [name='kat'], [name='biaya'], [name='nama_provider'], [name='kode_provider'], [name='layanan']").val("");
    form.find("[name='jml_tindakan[]']").val(1);
    form.find("[name=performer]").val("default");
  }, "json").fail(function (request) {
    tampilkanStatusLab(request.responseJSON, form);
  }).always(function () {
    button.prop("disabled", false);
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_laboratorium", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/laboratorium/hapuslaboratorium?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_perawatan = $(this).attr("data-tgl_periksa");
  var jam_rawat = $(this).attr("data-jam_periksa");
  var provider = $(this).attr("data-provider");
  var status = $('input:text[name=status]').val();

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat,
        provider: provider
      }, function (response) {
        if (response.status !== "success") return;
        var url = baseURL + '/laboratorium/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat, status: status
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Pemeriksaan laboratorium berhasil dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }, "json").fail(function (request) {
        tampilkanStatusLab(request.responseJSON, $("#form_rincian"));
      });
    }
  });
});


function bersih(){
  $('input:text[name=no_rawat]').val("");
  $('input:text[name=no_rkm_medis]').val("");
  $('input:text[name=nm_pasien]').val("");
  $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_lahir]').val("");
  $('input:text[name=jenis_kelamin]').val("");
  $('input:text[name=alamat]').val("");
  $('input:text[name=telepon]').val("");
  $('input:text[name=pekerjaan]').val("");
  $('input:text[name=layanan]').val("");
  $('input:text[name=obat]').val("");
  $('input:text[name=nama_jenis]').val("");
  $('input:text[name=jumlah_jual]').attr("disabled", true);
  $('input:text[name=potongan]').attr("disabled", true);
  $('input:text[name=harga_jual]').val("");
  $('input:text[name=total]').val("");
  $('input:text[name=no_reg]').val("");
}

$(document).click(function (event) {
    $('.dropdown-menu[data-parent]').hide();
});
$(document).on('click', '.table-responsive [data-toggle="dropdown"]', function () {
    if ($('body').hasClass('modal-open')) {
        throw new Error("This solution is not working inside a responsive table inside a modal, you need to find out a way to calculate the modal Z-index and add it to the element")
        return true;
    }

    $buttonGroup = $(this).parent();
    if (!$buttonGroup.attr('data-attachedUl')) {
        var ts = +new Date;
        $ul = $(this).siblings('ul');
        $ul.attr('data-parent', ts);
        $buttonGroup.attr('data-attachedUl', ts);
        $(window).resize(function () {
            $ul.css('display', 'none').data('top');
        });
    } else {
        $ul = $('[data-parent=' + $buttonGroup.attr('data-attachedUl') + ']');
    }
    if (!$buttonGroup.hasClass('open')) {
        $ul.css('display', 'none');
        return;
    }
    dropDownFixPosition($(this).parent(), $ul);
    function dropDownFixPosition(button, dropdown) {
        var dropDownTop = button.offset().top + button.outerHeight();
        dropdown.css('top', dropDownTop-60 + "px");
        dropdown.css('left', button.offset().left+7 + "px");
        dropdown.css('position', "absolute");

        dropdown.css('width', dropdown.width());
        dropdown.css('heigt', dropdown.height());
        dropdown.css('display', 'block');
        dropdown.appendTo('body');
    }
});

$('body').on('hidden.bs.modal', '.modal', function () {
    $(this).removeData('bs.modal');
});

$("#form").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/laboratorium/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/laboratorium/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

{if: $mlite.websocket == 'ya'}

  {if: $mlite.websocket_proxy != ''}
    var URL_WEBSOCKET = "{$mlite.websocket_proxy}";
  {else}
    var URL_WEBSOCKET = "wss://<?php echo $_SERVER['HTTP_HOST'] ?>:3892";
  {/if}

  var ws = new WebSocket(URL_WEBSOCKET);
  var baseURL = mlite.url + '/' + mlite.admin;
  
  ws.onmessage = function(response){
    try{
      output = JSON.parse(response.data);
      if(output['action'] == 'simpan'){
        if(output['modul'] == 'rawat_jalan' || output['modul'] == 'igd'){
          $("#laboratorium #display").show().load(baseURL + '/laboratorium/display?t=' + mlite.token);
        }
      }
      if(output['action'] == 'permintaan_laboratorium'){
        if(output['modul'] == 'dokter_ralan'){
          var audio = new Audio('{?=url()?}/assets/sound/alarm.mp3');
          audio.play();    
        }
      }
    }catch(e){
      console.log(e);
    }
  }
  
  
  ws.onclose = function(){
    // Jika terputus dari websocket server, maka mencoba terhubung kembali.
    var interval_reconnect_ws = setInterval(function(){
      if(ws.readyState != 0){
        if(ws.readyState == 1){ // readyState = 1 (Open) , berarti sudah terhubung dengan websocket. Maka gak perlu interval lagi.
          clearInterval(interval_reconnect_ws);
        }else{
          ws = new WebSocket(URL_WEBSOCKET);	
        }
      }
      
    },5000);
  }   

{/if}

$("#rincian").on("change", ".lab-result-input", function () {
  var input = $(this);
  var current = this.value;
  if (current === input.attr("data-saved")) return;
  var data = this.dataset;
  var message = input.siblings(".lab-result-feedback");
  var url = mlite.url + '/' + mlite.admin + '/laboratorium/' + (data.field === "nilai" ? "savenilai" : "saveketerangan");
  input.prop("disabled", true);
  message.text("Menyimpan…");
  $.post(url + '?t=' + mlite.token, {
    no_rawat: data.no_rawat, tgl_periksa: data.tgl_periksa, jam: data.jam,
    id_template: data.id_template, value: current
  }, function (response) {
    input.val(response.value).attr("data-saved", response.value).removeAttr("aria-invalid");
    message.text(response.message).removeClass("text-danger");
  }, "json").fail(function (request) {
    input.attr("aria-invalid", "true");
    message.text(request.responseJSON?.message || "Hasil belum dapat dikonfirmasi. Periksa koneksi dan coba lagi.")
      .addClass("text-danger");
  }).always(function () {
    input.prop("disabled", false);
  });
});

$("#rincian").on("click", ".lab-finalize", function () {
  var button = $(this);
  var data = this.dataset;
  var feedback = $("#lab-final-feedback");
  var hasPending = $("#rincian .lab-result-input").toArray().some(function (input) {
    return input.dataset.no_rawat === data.no_rawat && input.dataset.kd_jenis_prw === data.kd_jenis_prw &&
      input.dataset.tgl_periksa === data.tgl_periksa && input.dataset.jam === data.jam &&
      (input.disabled || input.value !== input.dataset.saved);
  });
  if (hasPending) {
    feedback.attr("class", "alert alert-danger").text("Tunggu penyimpanan hasil selesai atau perbaiki isian yang gagal disimpan.").trigger("focus");
    return;
  }
  bootbox.confirm("Finalkan hasil pemeriksaan ini? Hasil yang difinalkan akan dikunci.", function (confirm) {
    if (!confirm) return;
    var base = mlite.url + '/' + mlite.admin + '/laboratorium/';
    button.prop("disabled", true);
    $.post(base + 'finalisasihasil?t=' + mlite.token, {
      no_rawat: data.no_rawat, kd_jenis_prw: data.kd_jenis_prw, tgl_periksa: data.tgl_periksa, jam: data.jam
    }, function (response) {
      var status = $("#form_rincian [name=status]").val();
      $.post(base + 'rincian?t=' + mlite.token, {no_rawat: data.no_rawat, status: status}, function (html) {
        $("#rincian").html(html);
        $("#lab-final-feedback").addClass("alert alert-success").text(response.message);
      }).fail(function () {
        feedback.attr("class", "alert alert-success").text(response.message + " Muat ulang rincian untuk melihat hasil.");
      });
    }, "json").fail(function (request) {
      feedback.attr("class", "alert alert-danger").text(request.responseJSON?.message || "Finalisasi belum dapat dikonfirmasi. Muat ulang rincian.")
        .trigger("focus");
      button.prop("disabled", false);
    });
  });
});

$("#rincian").on("click", ".validasi_permintaan_lab", function () {
  var button = $(this);
  var data = this.dataset;
  var base = mlite.url + '/' + mlite.admin + '/laboratorium/';
  bootbox.confirm("Validasi permintaan laboratorium ini?", function (confirmed) {
    if (!confirmed) return;
    button.prop("disabled", true);
    var performers = Object.create(null);
    $("#rincian .lab-order-performer").each(function () {
      if (this.dataset.order === data.noorder) performers[this.dataset.treatment] = this.value;
    });
    $.post(base + 'validasipermintaanlab?t=' + mlite.token, {
      no_rawat: data.no_rawat, noorder: data.noorder, performers: performers
    }, function (response) {
      var status = $("#form_rincian [name=status]").val();
      $.post(base + 'rincian?t=' + mlite.token, {no_rawat: data.no_rawat, status: status}, function (html) {
        $("#rincian").html(html);
        $("#lab-final-feedback").addClass("alert alert-success").text(response.message);
      });
    }, "json").fail(function (request) {
      $("#lab-final-feedback").attr("class", "alert alert-danger")
        .text(request.responseJSON?.message || "Validasi belum dapat dikonfirmasi. Muat ulang rincian.").trigger("focus");
      button.prop("disabled", false);
    });
  });
});
