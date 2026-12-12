/* app.js - shared front-end behaviour (runs on every page) */

document.addEventListener('DOMContentLoaded', function () {

  // 1) Bootstrap client-side validation: forms with class "needs-validation"
  //    show red/green hints and are blocked from submitting when invalid.
  document.querySelectorAll('form.needs-validation').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
    });
  });

  // 2) Live table search: <input data-filter-table="#tableId"> hides rows that don't match.
  document.querySelectorAll('input[data-filter-table]').forEach(function (input) {
    input.addEventListener('input', function () {
      var term = input.value.toLowerCase();
      document.querySelectorAll(input.dataset.filterTable + ' tbody tr').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().indexOf(term) > -1 ? '' : 'none';
      });
    });
  });

  // 3) Success messages fade away after 5 seconds (errors stay).
  document.querySelectorAll('.alert.auto-dismiss.alert-success').forEach(function (alertBox) {
    setTimeout(function () {
      var inst = bootstrap.Alert.getOrCreateInstance(alertBox);
      inst.close();
    }, 5000);
  });

  // 4) Buttons with data-confirm ask "Are you sure?" before submitting.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (event) {
      if (!window.confirm(el.dataset.confirm)) {
        event.preventDefault();
      }
    });
  });
});
