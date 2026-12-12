const CheckList = (function () {
  function summarize(list) {
    const names = Array.from(list.querySelectorAll('[data-check-list-option] input:checked'))
      .map(function (input) { return input.closest('[data-check-list-option]').textContent.trim(); });
    const summary = list.querySelector('[data-check-list-summary]');

    summary.textContent = names.length === 0
      ? 'Aucun coché'
      : names.length + (names.length > 1 ? ' cochés : ' : ' coché : ') + names.join(', ');
  }

  function filter(list, query) {
    const needle = SearchText.normalize(query);
    let visible = 0;

    list.querySelectorAll('[data-check-list-option]').forEach(function (option) {
      option.hidden = !SearchText.normalize(option.textContent).includes(needle);
      if (!option.hidden) visible++;
    });
    list.querySelectorAll('[data-check-list-group]').forEach(function (group) {
      group.hidden = !group.querySelector('[data-check-list-option]:not([hidden])');
    });
    list.querySelector('[data-check-list-empty]').hidden = visible > 0;
  }

  document.addEventListener('input', function (e) {
    const search = e.target.closest('[data-check-list-search]');
    if (search) filter(search.closest('[data-check-list]'), search.value);
  });

  document.addEventListener('change', function (e) {
    const list = e.target.closest('[data-check-list]');
    if (list && e.target.type === 'checkbox') summarize(list);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.closest('[data-check-list-search]')) e.preventDefault();
  });

  function setup(root) {
    root.querySelectorAll('[data-check-list]').forEach(function (list) { summarize(list); });
  }

  setup(document);

  return { setup: setup };
})();
