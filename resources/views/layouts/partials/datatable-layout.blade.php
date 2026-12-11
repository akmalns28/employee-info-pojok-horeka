dom: "<'d-flex flex-wrap align-items-center gap-2 mb-2'fl<'datatable-actions ms-sm-auto'>>rt<'d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2'ip>",
searchDelay: 350,
language: {
    search: 'Cari',
    lengthMenu: '_MENU_ / halaman'
},
initComplete: function() {
    const actions = document.getElementById('list-actions');
    if (actions) {
        this.api().table().container().querySelector('.datatable-actions').append(actions);
        actions.hidden = false;
    }
},
