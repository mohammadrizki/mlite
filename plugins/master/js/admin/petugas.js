$("#notif").hide();
// tombol tambah diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/master/petugasform?t=' + mlite.token);
  $("#bukaform").attr({"aria-expanded": "true", "aria-label": "Tutup formulir", "title": "Tutup formulir"});
  $("#bukaform").attr("id", "tutupform");
});

$("#index").on('click', '#tutupform', function(){
  $("#form").hide();
  $("#tutupform").attr({"aria-expanded": "false", "aria-label": "Tambah petugas", "title": "Tambah petugas"});
  $("#tutupform").attr("id", "bukaform");
});

function isiIdentitasPetugas() {
  var form = $("#petugas-fields");
  var employee = form.find("select[name=nip] option:selected");
  ["nama", "tmp_lahir", "tgl_lahir", "alamat", "gol_darah", "agama", "stts_nikah"].forEach(function (name) {
    var value = employee.attr("data-" + name) || "";
    form.find("[name='" + name + "']").val(value === "0000-00-00" && name === "tgl_lahir" ? "" : value);
  });
  var gender = {Pria: "Laki-laki", Wanita: "Perempuan"};
  form.find("[name=jk]").val(gender[employee.attr("data-jk")] || "");
}

$("#form").on("change", "[name=nip]", isiIdentitasPetugas);

function feedbackPetugas(response) {
  var success = response && response.status === "success";
  var form = $("#petugas-fields");
  var alert = $("<div>", {class: "alert alert-" + (success ? "success" : "danger")});
  $("<p>").text(response && response.message ? response.message :
    "Hasil belum dapat dikonfirmasi. Periksa daftar petugas sebelum mencoba kembali. Jika sesi berakhir, masuk kembali.").appendTo(alert);

  form.find(".petugas-field-error").removeClass("has-error petugas-field-error");
  form.find("[data-petugas-invalid]").removeAttr("aria-invalid data-petugas-invalid");
  if (response && response.errors) {
    var list = $("<ul>").appendTo(alert);
    $.each(response.errors, function (field, message) {
      $("<li>").text(message).appendTo(list);
      form.find("[name='" + field + "']").attr({"aria-invalid": "true", "data-petugas-invalid": "1"})
        .closest(".form-group").addClass("has-error petugas-field-error");
    });
  }
  if (success) {
    $("#notif").empty().append(alert).show();
  } else {
    $("#petugas-feedback").empty().append(alert).show().trigger("focus");
  }
}

function tutupFormPetugas() {
  $("#form").hide();
  $("#tutupform").attr({"aria-expanded": "false", "aria-label": "Tambah petugas", "title": "Tambah petugas"}).attr("id", "bukaform").focus();
}

$("#form").on("click", "#batal", tutupFormPetugas);

$("#form").on("click", "#simpan", function (event) {
  event.preventDefault();
  var baseURL = mlite.url + '/' + mlite.admin;
  var form = $("#petugas-fields");
  var button = $(this).prop("disabled", true);
  var input = {action: form.attr("data-action")};
  ["nip", "kd_jbtn", "status", "no_telp"].forEach(function (field) {
    input[field] = form.find("[name='" + field + "']").val();
  });

  $("#notif").hide();
  $.post(baseURL + '/master/petugassave?t=' + mlite.token, input, function (response) {
    feedbackPetugas(response);
    if (response.status === "success") {
      $("#display").show().load(baseURL + '/master/petugasdisplay?t=' + mlite.token);
      tutupFormPetugas();
    }
  }, "json").fail(function (request) {
    feedbackPetugas(request.responseJSON);
  }).always(function () {
    button.prop("disabled", false);
  });
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/master/petugasform?t=' + mlite.token;
  var nip  = $(this).attr("data-nip");

  $.post(url, {nip: nip} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    $("#bukaform").attr({"aria-expanded": "true", "aria-label": "Tutup formulir", "title": "Tutup formulir"});
    $("#bukaform").attr("id", "tutupform");
  });
});

$("#form").on("click", "#hapus", function (event) {
  event.preventDefault();
  var button = $(this);
  var baseURL = mlite.url + '/' + mlite.admin;
  var nip = $("#petugas-fields select[name=nip]").val();

  bootbox.confirm("Hapus petugas ini?", function (confirmed) {
    if (!confirmed) return;
    button.prop("disabled", true);
    $("#notif").hide();
    $.post(baseURL + '/master/petugashapus?t=' + mlite.token, {nip: nip}, function (response) {
      feedbackPetugas(response);
      if (response.status === "success") {
        tutupFormPetugas();
        $("#display").load(baseURL + '/master/petugasdisplay?t=' + mlite.token);
      }
    }, "json").fail(function (request) {
      feedbackPetugas(request.responseJSON);
    }).always(function () {
      button.prop("disabled", false);
    });
  });
});

// ketika inputbox pencarian diisi
$('input:text[name=cari]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/master/petugasdisplay?t=' + mlite.token;
  var cari = $('input:text[name=cari]').val();

  if(cari!="") {
      $.post(url, {cari: cari} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#display").html(data).show();
      });
  } else {
      $("#display").load(baseURL + '/master/petugasdisplay?t=' + mlite.token);
  }

});
// end pencarian

// ketika tombol halaman ditekan
$("#display").on("click", ".halaman",function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/master/petugasdisplay?t=' + mlite.token;
  kd_hal  = $(this).attr("data-hal");

  $.post(url, {halaman: kd_hal} ,function(data) {
  // tampilkan data
    $("#display").html(data).show();
  });

});
// end halaman
