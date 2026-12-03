$(function () {
  var base = mlite.url + '/' + mlite.admin + '/master/snomed';
  var form = $('#form');
  var display = $('#display');
  var search = $('input:text[name=cari]');
  var notice = $('#notif');
  var toggle = $('#bukaform');

  function endpoint(action) {
    return base + action + '?t=' + mlite.token;
  }

  function showNotice(message, error) {
    notice.empty().append($('<div>', { class: 'alert alert-' + (error ? 'danger' : 'success'), text: message }));
  }

  function refresh(page) {
    display.load(endpoint('display'), { halaman: page || 1, cari: search.val() });
  }

  function closeForm() {
    form.empty().hide();
    toggle.attr('aria-expanded', 'false').focus();
  }

  function openForm(data) {
    form.show().load(endpoint('form'), data || {}, function (_, status) {
      if (status === 'error') {
        closeForm();
        showNotice('Formulir SNOMED CT gagal dimuat.', true);
        return;
      }
      toggle.attr('aria-expanded', 'true');
      form.find('input:not([type=hidden]):not([readonly]), textarea').first().focus();
    });
  }

  toggle.on('click', function () {
    if (toggle.attr('aria-expanded') === 'true') closeForm();
    else openForm();
  });

  form.on('click', '#batal', closeForm).on('click', '#simpan', function () {
    var data = {
      id: form.find('[name=id]').val(),
      kode: form.find('[name=kode]').val().trim(),
      istilah: form.find('[name=istilah]').val().trim()
    };
    if (!data.kode || !data.istilah) {
      showNotice('Isi kode dan istilah SNOMED CT.', true);
      form.find(data.kode ? '[name=istilah]' : '[name=kode]').focus();
      return;
    }
    $.post(endpoint('save'), data).done(function () {
      closeForm();
      refresh();
      showNotice('Istilah SNOMED CT disimpan.');
    }).fail(function () {
      showNotice('Istilah SNOMED CT gagal disimpan.', true);
    });
  });

  display.on('click', '.edit', function () {
    openForm({ id: $(this).attr('data-id') });
  }).on('click', '.hapus', function () {
    var id = $(this).attr('data-id');
    bootbox.confirm('Hapus istilah SNOMED CT ini?', function (confirmed) {
      if (!confirmed) return;
      $.post(endpoint('hapus'), { id: id }).done(function () {
        if (form.find('[name=id]').val() === id) closeForm();
        refresh();
        showNotice('Istilah SNOMED CT dihapus.');
      }).fail(function () {
        showNotice('Istilah SNOMED CT gagal dihapus.', true);
      });
    });
  }).on('click', '.halaman', function (event) {
    event.preventDefault();
    refresh($(this).attr('data-hal'));
  });
  search.on('input', function () { refresh(); });
});
