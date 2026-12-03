// Avatar
var reader  = new FileReader();
reader.addEventListener("load", function() {
  $("#photoPreview").attr('src', reader.result);
}, false);
$("input[name=photo]").change(function() {
  if (this.files.length) reader.readAsDataURL(this.files[0]);
});
$( function() {
  $('.tanggal').datetimepicker({
    format: 'YYYY-MM-DD',
    locale: 'id'
  });
} );
$(document).ready(function(){
  $('.display').DataTable({
    "language": { "search": "", "searchPlaceholder": "Cari pegawai", "emptyTable": "Belum ada data pegawai", "zeroRecords": "Pegawai tidak ditemukan" },
    "lengthChange": false,
    "scrollX": true,
    dom: "<'lab-datatable-tools'<'data-table-title'><'datatable-search'f>><'row'<'col-sm-12'tr>><<'pmd-datatable-pagination' l i p>>"
  });
});

$(function () {
  var errors = $("#pegawai-errors");
  if (!errors.length) return;

  errors.find("[data-field]").each(function () {
    var input = document.getElementById("pegawai-" + this.dataset.field);
    if (!input) return;
    $(input).attr({"aria-invalid": "true", "aria-describedby": this.id})
      .closest(".form-group").addClass("has-error");
  });
  errors.on("click", "a", function (event) {
    var input = document.getElementById(this.hash.slice(1));
    if (input) {
      event.preventDefault();
      input.focus();
    }
  });
  errors.trigger("focus");
});
