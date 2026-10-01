(function ($) {
  "use strict";

  if (!$) {
    return;
  }

  $(document).ready(function () {
    const table = $("#myDataTable");

    if (!table.length || !$.fn.DataTable) {
      return;
    }

    table.DataTable({
      paging: true,
      pageLength: 10,
      searching: true,
      ordering: true,
      info: true,
      autoWidth: false,
      retrieve: true,
      lengthMenu: [10, 20, 30, 50],
      language: {
        info: "_START_–_END_ sur _TOTAL_ éléments",
        infoEmpty: "Aucun élément à afficher",
        lengthMenu: "Afficher _MENU_ éléments",
        search: "",
        searchPlaceholder: "Rechercher dans la liste",
        paginate: {
          first: "Première",
          last: "Dernière",
          next: "Suivante",
          previous: "Précédente",
        },
        zeroRecords: "Aucun résultat ne correspond à votre recherche",
      },
    });
  });
})(window.jQuery);
