(function () {
  const manager = document.querySelector('[data-scene-manager]');
  if (!manager) return;

  const FAILURE = 'La commande n\'a pas abouti. Réessayez.';
  const LEAVE = 'Fermer la fenêtre ? Les modifications non enregistrées seront perdues.';
  const token = manager.dataset.token;
  const followUrl = manager.dataset.followUrl;
  const preview = ScenePlayerView.attach(manager.querySelector('[data-scene-player]'));
  const gmScreen = manager.querySelector('[data-scene-manager-gm]');
  const drawer = manager.querySelector('[data-drawer-panel]');
  const stack = document.querySelector('.flash-stack');
  const modal = document.querySelector('[data-modal]');
  const modalBody = modal.querySelector('[data-modal-body]');
  const modalTitle = modal.querySelector('[data-modal-title]');
  const loading = document.querySelector('[data-modal-loading]');
  const deleteTemplate = document.querySelector('[data-stage-delete-template]');
  const screens = manager.querySelector('[data-screens]');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const mounted = new Map();
  let following = false;
  let gmOnlyImage = false;
  let published = null;
  let editing = null;
  let dirty = false;
  let opened = null;
  let resizing = 0;

  function notify(type, message) {
    const template = document.querySelector('[data-flash-template="' + type + '"]');
    const flash = template.content.firstElementChild.cloneNode(true);
    flash.querySelector('.flash-message').textContent = message;
    stack.appendChild(flash);
    Flash.bind(flash);
  }

  function fail(error) {
    notify('danger', error && error.message ? error.message : FAILURE);
  }

  function read(response) {
    return response.json()
      .catch(function () { return {}; })
      .then(function (data) {
        if (response.ok) return data;
        const error = new Error(data.error || FAILURE);
        error.data = data;
        return Promise.reject(error);
      });
  }

  function post(url, fields) {
    const body = new FormData();
    Object.keys(fields).forEach(function (key) {
      const value = fields[key];
      if (value !== null && value !== undefined && value !== '') body.append(key, value);
    });
    return fetch(url, { method: 'POST', body: body, headers: { Accept: 'application/json', 'X-CSRF-Token': token } }).then(read);
  }

  function mount(part, previous) {
    if (!gmScreen.contains(part)) return;
    following = false;
    mounted.set(part.dataset.part, ScenePlayerView.mount(part, { battleToken: manager.dataset.battleToken }, previous));
    following = true;
  }

  function filter(search) {
    const query = SearchText.normalize(search.value);
    search.closest('[data-part]').querySelectorAll('[data-candidate]').forEach(function (item) {
      item.hidden = query !== '' && !SearchText.normalize(item.dataset.candidate).includes(query);
    });
  }

  function showGmOnly() {
    const note = gmScreen.querySelector('[data-gm-only-image]');
    if (note) note.hidden = !gmOnlyImage;
  }

  function tileOf(name) {
    return manager.querySelector('[data-drawer="' + name + '"]');
  }

  function syncTiles() {
    manager.querySelectorAll('[data-drawer]').forEach(function (tile) {
      tile.setAttribute('aria-expanded', tile.dataset.drawer === opened ? 'true' : 'false');
    });
  }

  function openDrawer(name) {
    const back = drawer.contains(document.activeElement) ? tileOf(name || opened) : null;
    opened = name;
    drawer.querySelectorAll('[data-pane]').forEach(function (pane) {
      pane.hidden = pane.dataset.pane !== name;
    });
    drawer.hidden = name === null;
    drawer.scrollTop = 0;
    syncTiles();
    if (back) back.focus();
  }

  function replace(parts) {
    Object.keys(parts).forEach(function (name) {
      const old = manager.querySelector('[data-part="' + name + '"]');
      if (!old) return;
      const holder = document.createElement('template');
      holder.innerHTML = parts[name].trim();
      const next = holder.content.firstElementChild;
      const search = old.querySelector('[data-cast-search]');
      const query = search ? search.value : '';
      const focused = search && document.activeElement === search;
      const focusedTile = old.contains(document.activeElement) ? document.activeElement.dataset.drawer : null;
      if (mounted.has(name)) {
        mounted.get(name).destroy();
        mounted.delete(name);
      }
      old.replaceWith(next);
      if (name === 'gm_scene') gmOnlyImage = false;
      mount(next, old);
      const nextSearch = next.querySelector('[data-cast-search]');
      if (nextSearch && query) {
        nextSearch.value = query;
        filter(nextSearch);
      }
      if (nextSearch && focused) nextSearch.focus();
      if (focusedTile) tileOf(focusedTile).focus();
    });
  }

  function syncScreens() {
    const toggle = manager.querySelector('[data-screens-toggle]');
    if (!toggle) return;
    const single = screens.classList.contains('single');
    toggle.querySelector('[data-screens-icon]').className = 'fa-solid ' + (single ? 'fa-table-columns' : 'fa-square');
    toggle.querySelector('[data-screens-label]').textContent = single ? 'Deux écrans' : 'Un écran';
  }

  function apply(data) {
    replace(data.parts || {});
    syncTiles();
    syncScreens();
    showGmOnly();
    if (data.message) notify('success', data.message);
    if (data.warning) notify('warning', data.warning);
    preview.check();
  }

  function run(url, fields, controls) {
    controls.forEach(function (control) { control.disabled = true; });
    return post(url, fields)
      .then(apply)
      .catch(fail)
      .finally(function () {
        controls.forEach(function (control) {
          if (control.isConnected) control.disabled = false;
        });
      });
  }

  function controlsOf(action) {
    const group = action.closest('[data-action-group]');
    return group ? Array.from(group.querySelectorAll('button')) : [action];
  }

  function revealMarker(button) {
    if (!window.confirm('Révéler ce marqueur à tous ? Le changement est permanent.')) return;
    button.disabled = true;
    post(button.dataset.revealMarker, {})
      .then(function (data) {
        gmScreen.querySelectorAll('[data-reveal-marker][data-marker="' + button.dataset.marker + '"]').forEach(function (reveal) {
          const tip = reveal.closest('.plan-marker-tip');
          const actions = reveal.parentElement;
          tip.querySelectorAll('.plan-marker.gm-only').forEach(function (marker) { marker.classList.remove('gm-only'); });
          tip.querySelectorAll('[data-gm-only-note]').forEach(function (note) { note.remove(); });
          const marker = gmScreen.querySelector('[aria-controls="' + tip.id + '"]');
          if (marker) marker.classList.remove('gm-only');
          reveal.remove();
          if (actions.children.length === 0) actions.remove();
        });
        apply(data);
      })
      .catch(function (error) {
        button.disabled = false;
        fail(error);
      });
  }

  function previewImage() {
    const input = modalBody.querySelector('[data-image-input]');
    const image = modalBody.querySelector('[data-image-preview]');
    if (!input || !image) return;
    const error = modalBody.querySelector('[data-image-error]');
    const accepted = input.accept.split(',');
    let shown = image.src;

    function release(url) {
      if (url.startsWith('blob:')) URL.revokeObjectURL(url);
    }

    function warn(wrong) {
      input.classList.toggle('is-invalid', wrong);
      error.hidden = !wrong;
    }

    function reject() {
      input.value = '';
      image.src = shown;
      warn(true);
    }

    input.addEventListener('change', function () {
      const file = input.files[0];
      warn(false);
      if (!file) return;
      if (!accepted.includes(file.type)) {
        reject();
        return;
      }
      const url = URL.createObjectURL(file);
      image.onload = function () {
        release(shown);
        shown = url;
        image.onload = null;
        image.onerror = null;
      };
      image.onerror = function () {
        image.onload = null;
        image.onerror = null;
        release(url);
        reject();
      };
      image.src = url;
    });
  }

  function addDelete() {
    const actions = modalBody.querySelector('.scene-manager-form-actions');
    if (!editing || !editing.delete || !actions) return;
    const button = deleteTemplate.content.firstElementChild.cloneNode(true);
    button.dataset.stageDelete = editing.delete;
    button.dataset.confirm = editing.deleteConfirm;
    actions.prepend(button);
  }

  function focusFirst() {
    if (!modal.classList.contains('show') || modalBody.hasAttribute('aria-busy')) return;
    const field = modalBody.querySelector('input:not([type="hidden"]), select, textarea');
    if (field) field.focus();
  }

  function fillModal(html) {
    modalBody.innerHTML = html;
    CheckList.setup(modalBody);
    modalBody.removeAttribute('aria-busy');
    previewImage();
    addDelete();
  }

  function openForm(button) {
    editing = Object.assign({}, button.dataset);
    dirty = false;
    modalTitle.textContent = editing.title;
    modalBody.replaceChildren(loading.content.cloneNode(true));
    modalBody.setAttribute('aria-busy', 'true');
    $(modal).modal('show');
    fetch(editing.modalForm, { headers: { Accept: 'text/html' } })
      .then(function (response) { return response.ok ? response.text() : Promise.reject(new Error(FAILURE)); })
      .then(function (html) {
        fillModal(html);
        focusFirst();
      })
      .catch(function (error) {
        $(modal).modal('hide');
        fail(error);
      });
  }

  function closeModal() {
    dirty = false;
    $(modal).modal('hide');
  }

  function highlight(id) {
    const card = manager.querySelector('[data-stage="' + id + '"]');
    if (!card) return;
    card.classList.add('animation-light-on');
    card.scrollIntoView({ block: 'nearest', behavior: reducedMotion.matches ? 'auto' : 'smooth' });
  }

  function deleteStage(button) {
    if (!window.confirm(button.dataset.confirm)) return;
    button.disabled = true;
    post(button.dataset.stageDelete, {})
      .then(function (data) {
        closeModal();
        apply(data);
      })
      .catch(function (error) {
        button.disabled = false;
        fail(error);
      });
  }

  manager.addEventListener('click', function (e) {
    const tile = e.target.closest('[data-drawer]');
    if (tile) {
      openDrawer(tile.dataset.drawer === opened ? null : tile.dataset.drawer);
      return;
    }
    if (e.target.closest('[data-screens-toggle]')) {
      screens.classList.toggle('single');
      syncScreens();
      return;
    }
    const action = e.target.closest('[data-action]');
    if (action) {
      if (action.dataset.confirm && !window.confirm(action.dataset.confirm)) return;
      run(action.dataset.action, action.dataset.fields ? JSON.parse(action.dataset.fields) : {}, controlsOf(action));
      return;
    }
    const reveal = e.target.closest('[data-reveal-marker]');
    if (reveal) {
      revealMarker(reveal);
      return;
    }
    const formButton = e.target.closest('[data-modal-form]');
    if (formButton) openForm(formButton);
  });

  manager.addEventListener('submit', function (e) {
    const form = e.target.closest('[data-action-form]');
    if (!form) return;
    e.preventDefault();
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
    run(form.action, Object.fromEntries(new FormData(form)), [form.querySelector('[type="submit"]')]);
  });

  manager.addEventListener('input', function (e) {
    if (e.target.matches('[data-cast-search]')) filter(e.target);
  });

  modal.addEventListener('submit', function (e) {
    const form = e.target.closest('[data-modal-submit]');
    if (!form) return;
    e.preventDefault();
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })
      .then(read)
      .then(function (data) {
        if (data.form) {
          dirty = false;
          modalTitle.textContent = data.title;
          fillModal(data.form);
        } else {
          closeModal();
        }
        apply(data);
        if (data.stage) highlight(data.stage);
      })
      .catch(function (error) {
        if (error.data && error.data.form) {
          fillModal(error.data.form);
          return;
        }
        button.disabled = false;
        fail(error);
      });
  });

  modal.addEventListener('click', function (e) {
    const remove = e.target.closest('[data-stage-delete]');
    if (remove) {
      deleteStage(remove);
      return;
    }
    const action = e.target.closest('[data-action]');
    if (action) {
      closeModal();
      run(action.dataset.action, {}, [action]);
      return;
    }
    const formButton = e.target.closest('[data-modal-form]');
    if (formButton) openForm(formButton);
  });

  ['input', 'change'].forEach(function (type) {
    modal.addEventListener(type, function (e) {
      if (e.target.name) dirty = true;
    });
  });

  $(modal)
    .on('hide.bs.modal', function (e) {
      if (dirty && !window.confirm(LEAVE)) e.preventDefault();
    })
    .on('shown.bs.modal', focusFirst);

  document.addEventListener('keydown', function (e) {
    if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || modal.classList.contains('show')) return;
    if (e.key === 'Escape') {
      if (opened) openDrawer(null);
      return;
    }
    if (e.repeat || !/^[1-5]$/.test(e.key) || document.activeElement.closest('input, select, textarea, [contenteditable]')) return;
    const tile = manager.querySelectorAll('[data-drawer]')[Number(e.key) - 1];
    openDrawer(tile.dataset.drawer === opened ? null : tile.dataset.drawer);
  });

  new ResizeObserver(function () {
    cancelAnimationFrame(resizing);
    resizing = requestAnimationFrame(function () { window.dispatchEvent(new Event('resize')); });
  }).observe(gmScreen);

  gmScreen.addEventListener('exploration:change', function (e) {
    gmOnlyImage = e.detail.gmOnly;
    showGmOnly();
    if (gmOnlyImage) return;
    const key = e.detail.location + '/' + e.detail.level + '/' + e.detail.marker;
    if (!following) {
      published = key;
      return;
    }
    if (key === published) return;
    published = key;
    post(followUrl, { location: e.detail.location, level: e.detail.level, marker: e.detail.marker })
      .then(apply)
      .catch(function (error) {
        published = null;
        fail(error);
      });
  });

  gmScreen.addEventListener('battle:status', function () {
    fetch(manager.dataset.battlesUrl, { headers: { Accept: 'application/json' } })
      .then(read)
      .then(apply)
      .catch(fail);
  });

  gmScreen.querySelectorAll('[data-part]').forEach(function (part) { mount(part); });
})();
