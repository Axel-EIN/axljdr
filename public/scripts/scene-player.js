const ScenePlayerView = (function () {
  const POLL_INTERVAL = 2000;
  const DECODE_LIMIT = 3000;
  const FADE_LIMIT = 2000;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

  function mountBattle(element, options) {
    let mounted = false;

    function start() {
      window.BattleIsland.mount(element, { view: options.battleView, csrf: options.battleToken, embedded: true });
      mounted = true;
    }

    if (window.BattleIsland) {
      start();
    } else {
      document.addEventListener('battle-island:ready', start, { once: true });
    }

    return {
      destroy: function () {
        document.removeEventListener('battle-island:ready', start);
        if (mounted) window.BattleIsland.unmount(element);
      },
    };
  }

  function reveal(frame, previous) {
    const stage = frame.querySelector('[data-stage]');
    const before = previous ? previous.querySelector('[data-stage]') : null;
    if (!stage || !before || stage.dataset.stage !== before.dataset.stage) return;
    const seen = new Set();
    before.querySelectorAll('[data-character]:not(.unknown)').forEach(function (member) { seen.add(member.dataset.character); });
    stage.querySelectorAll('[data-character]:not(.unknown)').forEach(function (member) {
      if (!seen.has(member.dataset.character)) member.classList.add('revealed');
    });
  }

  function mount(frame, options, previous) {
    reveal(frame, previous);
    const parts = [];
    frame.querySelectorAll('[data-battle-island]').forEach(function (element) {
      parts.push(mountBattle(element, options || {}));
    });
    frame.querySelectorAll('[data-exploration][data-live]').forEach(function (root) {
      parts.push(Exploration.setup(root, previous ? previous.querySelector('[data-exploration][data-live]') : null));
    });
    frame.querySelectorAll('canvas.scene-player-weather[data-weather]').forEach(function (canvas) {
      const weather = Weather.start(canvas);
      parts.push({ destroy: weather.stop });
    });
    return {
      destroy: function () {
        parts.forEach(function (part) { part.destroy(); });
      },
    };
  }

  function wait(delay) {
    return new Promise(function (resolve) { setTimeout(resolve, delay); });
  }

  function preload(frame) {
    const image = frame.querySelector('.scene-player-image');
    if (!image) return Promise.resolve();
    return Promise.race([image.decode().catch(function () {}), wait(DECODE_LIMIT)]);
  }

  function attach(player) {
    const screen = player.querySelector('[data-scene-player-screen]');
    const versionUrl = player.dataset.versionUrl;
    const frameUrl = player.dataset.frameUrl;
    let layer = screen.querySelector('.scene-player-layer');
    let frame = layer.querySelector('[data-scene-frame]');
    const options = player.dataset;
    let mounted = mount(frame, options);
    let version = frame.dataset.version;
    let timer = null;
    let pending = false;
    let again = false;

    function retire(oldLayer, oldMounted, newLayer) {
      let done = false;

      function remove() {
        if (done) return;
        done = true;
        oldMounted.destroy();
        oldLayer.remove();
      }

      oldLayer.setAttribute('aria-hidden', 'true');
      oldLayer.setAttribute('inert', '');
      if (reducedMotion.matches) {
        remove();
        return;
      }
      newLayer.addEventListener('animationend', function (e) {
        if (e.target === newLayer) remove();
      });
      setTimeout(remove, FADE_LIMIT);
    }

    function swap() {
      return fetch(frameUrl, { cache: 'no-store' })
        .then(function (response) { return response.ok ? response.text() : Promise.reject(response); })
        .then(function (html) {
          const next = document.createElement('div');
          next.className = 'scene-player-layer animation-fade';
          next.innerHTML = html;
          const nextFrame = next.querySelector('[data-scene-frame]');
          if (!nextFrame) return Promise.reject();
          if (screen.hasAttribute('aria-live')) screen.setAttribute('aria-busy', 'true');
          return preload(nextFrame).then(function () {
            screen.appendChild(next);
            const nextMounted = mount(nextFrame, options, frame);
            retire(layer, mounted, next);
            layer = next;
            frame = nextFrame;
            mounted = nextMounted;
            version = nextFrame.dataset.version;
            screen.removeAttribute('aria-busy');
          });
        });
    }

    function schedule() {
      clearTimeout(timer);
      if (!document.hidden) timer = setTimeout(check, POLL_INTERVAL);
    }

    function check() {
      clearTimeout(timer);
      if (pending) {
        again = true;
        return;
      }
      if (document.hidden) return;
      pending = true;
      fetch(versionUrl, { cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (response) { return response.ok ? response.json() : Promise.reject(response); })
        .then(function (data) {
          if (String(data.version) !== version) return swap();
        })
        .catch(function () {
          screen.removeAttribute('aria-busy');
        })
        .finally(function () {
          pending = false;
          if (again) {
            again = false;
            check();
          } else {
            schedule();
          }
        });
    }

    if (versionUrl) {
      document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
          clearTimeout(timer);
        } else {
          check();
        }
      });
      schedule();
    }

    const toggle = player.querySelector('[data-scene-player-panel-toggle]');
    const panel = toggle ? document.getElementById(toggle.getAttribute('aria-controls')) : null;

    function openPanel(open) {
      panel.hidden = !open;
      toggle.setAttribute('aria-expanded', open);
    }

    if (panel) {
      toggle.addEventListener('click', function () { openPanel(panel.hidden); });
      screen.addEventListener('click', function () {
        if (!panel.hidden) openPanel(false);
      });
      document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || panel.hidden) return;
        openPanel(false);
        toggle.focus();
      });
    }

    return { check: check };
  }

  document.querySelectorAll('[data-scene-player]').forEach(function (player) {
    if (!player.closest('[data-scene-manager]')) attach(player);
  });

  return { attach: attach, mount: mount };
})();
