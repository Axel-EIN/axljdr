const Exploration = (function () {
  const ZOOM_LEVELS = [1, 1.5, 2, 3, 4];
  const GAUGE_STEPS = 2;
  const GAUGE_DECAY = 1500;
  const TRANSITION = 900;
  const REDUCED_TRANSITION = 250;
  const WHEEL_PAUSE = 200;
  const DRAG_THRESHOLD = 5;
  const PINCH_BEYOND = 0.8;
  const IMAGE_DIVE_ZOOM = 2;
  const CLOUD_DENSITY = 0.9;
  const FULLSCREEN_PARAM = 'fullscreen';
  const PINCH_IMAGE = 1.2;
  const TIP_MARGIN = 8;
  const TIP_POINTER = 20;
  const TIP_TEXT_MIN = 48;
  const TIP_IMAGE_MIN = 60;
  const TIP_IMAGE_PENALTY = 20000;
  const PEEK_DELAY = 200;
  const FOG_WIDTH = 720;
  const FOG_RADIUS = 0.09;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

  document.querySelectorAll('[data-exploration]:not([data-live])').forEach(function (root) { setup(root); });

  function setup(root, previous) {
    const controller = new AbortController();
    const signal = controller.signal;
    const maps = [];
    const handle = {
      destroy: function () {
        controller.abort();
        maps.forEach(function (map) { map.destroy(); });
      },
    };
    const frame = root.querySelector('.exploration-frame');
    if (!frame) return handle;

    const zoomColumn = frame.querySelector('.exploration-zoom');
    const zoomLabel = zoomColumn.querySelector('.exploration-zoom-level');
    const zoomIn = zoomColumn.querySelector('[data-exploration-zoom="in"]');
    const zoomOut = zoomColumn.querySelector('[data-exploration-zoom="out"]');
    const gauge = frame.querySelector('.exploration-gauge');
    const gaugeText = gauge.querySelector('.exploration-gauge-text');
    const curtain = frame.querySelector('.exploration-curtain');
    const trail = frame.querySelector('.exploration-trail');
    const switches = new Map();
    const options = frame.querySelector('.exploration-options');
    const labelsButton = options.querySelector('[data-exploration-labels]');
    const texts = Array.from(root.querySelectorAll('[data-level-text]'));
    const fullscreenButtons = Array.from(root.querySelectorAll('[data-exploration-fullscreen]'));
    const world = root.classList.contains('world');
    const live = 'live' in root.dataset;
    const withHistory = 'history' in root.dataset;
    const rootLevels = Array.from(frame.querySelectorAll(':scope > .exploration-level'));
    const viewers = new Map();
    const markerLevels = new Map();
    const overviews = new Map();
    const loaded = {};

    let path = rootLevels.slice();
    let index = root.dataset.start ? Math.max(0, rootLevels.findIndex(function (level) { return level.dataset.level === root.dataset.start; })) : 0;
    let busy = false;
    let pressure = { count: 0, direction: 0, timer: null };

    if (path.length === 0) return handle;

    rootLevels.forEach(prepare);
    if (root.dataset.location) loaded[root.dataset.location] = rootLevels.filter(isImage);

    function tipOf(marker) {
      return frame.querySelector('[id="' + marker.getAttribute('aria-controls') + '"]');
    }

    function isImage(level) {
      return level.classList.contains('image');
    }

    function current() {
      return path[index];
    }

    function expanded() {
      return root.classList.contains('expanded');
    }

    function pointOf(element) {
      const box = frame.getBoundingClientRect();
      if (!element) return { x: box.width / 2, y: box.height / 2 };
      const rect = element.getBoundingClientRect();
      return { x: rect.left + rect.width / 2 - box.left, y: rect.top + rect.height / 2 - box.top };
    }

    function prepare(level) {
      if (!isImage(level) || viewers.has(level)) return;
      viewers.set(level, imageViewer(level));
      const thumbnail = level.querySelector('.exploration-overview img');
      const spot = level.querySelector('.exploration-overview-spot');
      if (thumbnail) {
        overviews.set(level, {
          src: thumbnail.getAttribute('src'),
          spot: spot ? { x: spot.style.getPropertyValue('--x'), y: spot.style.getPropertyValue('--y') } : null,
        });
      }
      if (thumbnail && !thumbnail.complete) {
        thumbnail.addEventListener('load', function () {
          if (current() === level) syncOptions();
        });
      }
    }

    function imageViewer(level) {
      const steps = 'noZoom' in level.dataset ? ZOOM_LEVELS.slice(0, 1) : ZOOM_LEVELS;
      const diveZoom = Math.min(IMAGE_DIVE_ZOOM, steps[steps.length - 1]);
      const filled = !('fit' in level.dataset);
      const stage = level.querySelector('.exploration-stage');
      const picture = level.querySelector('.exploration-picture');
      let x = 0, y = 0, zoom = 1;
      let drag = null;
      let pinch = null;
      let moved = false;
      let wheelLock = 0;
      let animationTimer = null;

      function loadFullImage() {
        if (!picture.hasAttribute('srcset')) return;
        picture.removeAttribute('srcset');
        picture.removeAttribute('sizes');
      }

      function fit() {
        if (!picture.naturalWidth) return;
        const ratio = picture.naturalWidth / picture.naturalHeight;
        const cover = filled && (world || expanded());
        const width = (cover ? Math.max : Math.min)(level.clientWidth, level.clientHeight * ratio);
        const height = width / ratio;
        stage.style.width = width + 'px';
        stage.style.height = height + 'px';
        stage.style.left = (level.clientWidth - width) / 2 + 'px';
        stage.style.top = (level.clientHeight - height) / 2 + 'px';
      }

      function clampAxis(offset, size, frameSize, value) {
        const scaled = size * zoom;
        if (scaled <= frameSize) return (size - scaled) / 2;
        return Math.min(-offset, Math.max(frameSize - scaled - offset, value));
      }

      function clamp() {
        x = clampAxis(stage.offsetLeft, stage.offsetWidth, level.clientWidth, x);
        y = clampAxis(stage.offsetTop, stage.offsetHeight, level.clientHeight, y);
      }

      function pannable() {
        return stage.offsetWidth * zoom > level.clientWidth + 1 || stage.offsetHeight * zoom > level.clientHeight + 1;
      }

      function render() {
        stage.style.transform = 'translate(' + x + 'px, ' + y + 'px) scale(' + zoom + ')';
        level.style.setProperty('--viewer-zoom', zoom);
        level.classList.toggle('pannable', pannable());
        syncCurrent();
        placeTips();
      }

      function syncCurrent() {
        if (current() === level) syncZoom();
      }

      function obstacles() {
        return Array.from(level.querySelectorAll('.exploration-overview'))
          .concat(Array.from(frame.querySelectorAll('.exploration-zoom, .exploration-switch, .exploration-trail')))
          .filter(function (element) { return !element.hidden && element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden'; })
          .map(function (element) { return element.getBoundingClientRect(); });
      }

      function overlap(a, b) {
        return Math.max(0, Math.min(a.right, b.right) - Math.max(a.left, b.left))
          * Math.max(0, Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top));
      }

      function resetTip(tip) {
        tip.classList.remove('below', 'left', 'right', 'no-image');
        ['--tip-anchor', '--tip-text-max', '--tip-image-max'].forEach(function (name) {
          tip.style.removeProperty(name);
        });
      }

      function shrink(tip, room) {
        let excess = tip.getBoundingClientRect().height - room;
        if (excess <= 0) return 0;
        const text = tip.querySelector('.plan-marker-tip-text');
        if (text) {
          const height = text.getBoundingClientRect().height;
          const kept = Math.max(TIP_TEXT_MIN, height - excess);
          tip.style.setProperty('--tip-text-max', kept + 'px');
          excess -= height - kept;
        }
        const image = tip.querySelector('.plan-marker-tip-image');
        if (excess > 0 && image) {
          const height = image.getBoundingClientRect().height;
          if (height - excess < TIP_IMAGE_MIN) {
            tip.classList.add('no-image');
          } else {
            tip.style.setProperty('--tip-image-max', height - excess + 'px');
          }
        }
        return Math.max(0, tip.getBoundingClientRect().height - room);
      }

      function fitAnchor(length, point, start, end, preferred) {
        let anchor = Math.min(Math.max(TIP_POINTER, length - TIP_POINTER), Math.max(Math.min(TIP_POINTER, length / 2), preferred));
        anchor = Math.max(anchor, point + length - (end - TIP_MARGIN));
        return Math.min(anchor, point - (start + TIP_MARGIN));
      }

      function placeTip(marker, tip) {
        resetTip(tip);
        const bounds = level.getBoundingClientRect();
        const dot = marker.getBoundingClientRect();
        const cx = dot.left + dot.width / 2;
        const cy = dot.top + dot.height / 2;
        const card = tip.querySelector('.plan-marker-tip-card');
        const blocks = obstacles();
        const downward = cy < bounds.top + bounds.height / 2;
        const leftward = cx > bounds.left + bounds.width / 2;
        const sides = [downward ? 'below' : 'above', leftward ? 'left' : 'right', downward ? 'above' : 'below', leftward ? 'right' : 'left'];
        let best = null;

        function apply(side, anchor) {
          resetTip(tip);
          if (side !== 'above') tip.classList.add(side);
          const vertical = side === 'above' || side === 'below';
          const room = {
            above: cy - bounds.top - TIP_MARGIN,
            below: bounds.bottom - cy - TIP_MARGIN,
            left: cx - bounds.left - TIP_MARGIN,
            right: bounds.right - cx - TIP_MARGIN,
          }[side];
          const cut = vertical
            ? shrink(tip, room) + Math.max(0, tip.getBoundingClientRect().width - (bounds.width - 2 * TIP_MARGIN))
            : shrink(tip, bounds.height - 2 * TIP_MARGIN) + Math.max(0, tip.getBoundingClientRect().width - room);
          const box = tip.getBoundingClientRect();
          const length = vertical ? box.width : box.height;
          const point = vertical ? cx : cy;
          const preferred = anchor === 'toward'
            ? ((vertical ? leftward : !downward) ? length - TIP_POINTER : TIP_POINTER)
            : anchor === 'away'
              ? ((vertical ? leftward : !downward) ? TIP_POINTER : length - TIP_POINTER)
              : length / 2;
          const value = vertical
            ? fitAnchor(length, point, bounds.left, bounds.right, preferred)
            : fitAnchor(length, point, bounds.top, bounds.bottom, preferred);
          tip.style.setProperty('--tip-anchor', value + 'px');
          return cut;
        }

        sides.forEach(function (side, order) {
          ['toward', 'center', 'away'].forEach(function (anchor) {
            const cut = apply(side, anchor);
            const rect = card.getBoundingClientRect();
            const hidden = tip.classList.contains('no-image') ? TIP_IMAGE_PENALTY : 0;
            const score = cut * rect.width + hidden + blocks.reduce(function (sum, block) { return sum + overlap(rect, block); }, 0) + order;
            if (best === null || score < best.score) best = { score: score, side: side, anchor: anchor };
          });
        });
        apply(best.side, best.anchor);
      }

      function placeTips() {
        level.querySelectorAll('.plan-marker[aria-expanded="true"]').forEach(function (marker) {
          placeTip(marker, tipOf(marker));
        });
      }

      function animate() {
        level.classList.add('animated');
        clearTimeout(animationTimer);
        animationTimer = setTimeout(function () { level.classList.remove('animated'); }, 400);
      }

      function zoomAt(next, cx, cy) {
        const px = (cx - stage.offsetLeft - x) / zoom;
        const py = (cy - stage.offsetTop - y) / zoom;
        zoom = next;
        x = cx - stage.offsetLeft - px * zoom;
        y = cy - stage.offsetTop - py * zoom;
        if (zoom > 1) loadFullImage();
        clamp();
        render();
      }

      function selectedImage() {
        const marker = level.querySelector('.plan-marker[aria-expanded="true"]');
        if (!marker) return null;
        const button = tipOf(marker).querySelector('[data-marker-image]');
        return button ? { marker: marker, button: button } : null;
      }

      function step(direction, cx, cy) {
        if (direction < 0 && zoom <= steps[0] + 0.001) {
          climbPressure();
          return;
        }
        const target = direction > 0 ? selectedImage() : null;
        if (target && zoom >= diveZoom - 0.001) {
          press(1, pointOf(target.marker), function () { openMarkerImage(target.button, target.marker); });
          return;
        }
        if (target) {
          const rect = target.marker.getBoundingClientRect();
          const point = localPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
          cx = point.x;
          cy = point.y;
        }
        const levels = direction > 0 ? steps : steps.slice().reverse();
        const next = levels.find(function (candidate) {
          return direction > 0 ? candidate > zoom + 0.001 : candidate < zoom - 0.001;
        });
        if (next === undefined) {
          if (direction > 0 && deeperOf(level)) diveDeeper(level);
          return;
        }
        animate();
        zoomAt(next, cx === undefined ? level.clientWidth / 2 : cx, cy === undefined ? level.clientHeight / 2 : cy);
      }

      function refresh() {
        fit();
        clamp();
        render();
      }

      function center() {
        if (!('focusX' in level.dataset) || !picture.naturalWidth) return;
        x = level.clientWidth / 2 - stage.offsetLeft - stage.offsetWidth * zoom * parseFloat(level.dataset.focusX) / 100;
        y = level.clientHeight / 2 - stage.offsetTop - stage.offsetHeight * zoom * parseFloat(level.dataset.focusY) / 100;
      }

      function reset() {
        zoom = steps[0];
        x = 0;
        y = 0;
        fit();
        center();
        clamp();
        render();
      }

      function localPoint(clientX, clientY) {
        const rect = level.getBoundingClientRect();
        return { x: clientX - rect.left, y: clientY - rect.top };
      }

      function start(clientX, clientY) {
        moved = false;
        if (!pannable()) return;
        drag = { x: clientX, y: clientY, offsetX: x, offsetY: y };
        level.classList.add('dragging');
      }

      function move(clientX, clientY) {
        if (!drag) return;
        const dx = clientX - drag.x;
        const dy = clientY - drag.y;
        if (Math.abs(dx) > DRAG_THRESHOLD || Math.abs(dy) > DRAG_THRESHOLD) moved = true;
        x = drag.offsetX + dx;
        y = drag.offsetY + dy;
        clamp();
        render();
      }

      function end() {
        drag = null;
        level.classList.remove('dragging');
      }

      function pinchOf(touches) {
        const center = localPoint((touches[0].clientX + touches[1].clientX) / 2, (touches[0].clientY + touches[1].clientY) / 2);
        center.distance = Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
        return center;
      }

      stage.addEventListener('mousedown', function (e) {
        if (e.target.closest('.plan-marker, .plan-marker-tip')) return;
        e.preventDefault();
        start(e.clientX, e.clientY);
      });
      document.addEventListener('mousemove', function (e) { move(e.clientX, e.clientY); }, { signal: signal });
      document.addEventListener('mouseup', end, { signal: signal });

      stage.addEventListener('click', function (e) {
        if (!moved) return;
        e.preventDefault();
        e.stopPropagation();
        moved = false;
      }, true);

      level.addEventListener('touchstart', function (e) {
        if (e.target.closest('.plan-marker-tip, .exploration-overview')) return;
        if (e.touches.length === 1) {
          start(e.touches[0].clientX, e.touches[0].clientY);
        } else if (e.touches.length === 2) {
          end();
          pinch = Object.assign(pinchOf(e.touches), { zoom: zoom });
        }
      }, { passive: true });
      level.addEventListener('touchmove', function (e) {
        if (pinch && e.touches.length === 2) {
          const now = pinchOf(e.touches);
          pinch.requested = pinch.zoom * now.distance / pinch.distance;
          const next = Math.min(steps[steps.length - 1], Math.max(steps[0], pinch.requested));
          zoomAt(next, now.x, now.y);
          return;
        }
        if (drag && e.touches.length === 1) move(e.touches[0].clientX, e.touches[0].clientY);
      }, { passive: true });
      function touchEnd(e) {
        end();
        if (!pinch || e.touches.length >= 2) return;
        const climb = pinch.zoom <= steps[0] + 0.001 && pinch.requested < PINCH_BEYOND;
        const target = pinch.requested > diveZoom * PINCH_IMAGE ? selectedImage() : null;
        const deeper = !target && pinch.requested > steps[steps.length - 1] * PINCH_IMAGE && deeperOf(level);
        pinch = null;
        if (climb) climbPressure(true);
        if (target) press(1, pointOf(target.marker), function () { openMarkerImage(target.button, target.marker); }, true);
        if (deeper) diveDeeper(level, true);
      }
      level.addEventListener('touchend', touchEnd);
      level.addEventListener('touchcancel', touchEnd);

      level.addEventListener('wheel', function (e) {
        if (!world && !expanded()) return;
        if (e.target.closest('.plan-marker-tip')) return;
        e.preventDefault();
        const now = Date.now();
        const locked = now < wheelLock;
        wheelLock = now + WHEEL_PAUSE;
        if (locked || e.deltaY === 0) return;
        const point = localPoint(e.clientX, e.clientY);
        step(e.deltaY < 0 ? 1 : -1, point.x, point.y);
      }, { passive: false });

      let peekTimer = null;

      function closeTips(except) {
        clearTimeout(peekTimer);
        level.querySelectorAll('.plan-marker[aria-expanded="true"]').forEach(function (marker) {
          if (marker === except) return;
          marker.setAttribute('aria-expanded', 'false');
          delete marker.dataset.peek;
          tipOf(marker).hidden = true;
        });
        syncCurrent();
      }

      function openTip(marker, tip) {
        closeTips(marker);
        tip.hidden = false;
        marker.setAttribute('aria-expanded', 'true');
        placeTip(marker, tip);
        syncCurrent();
      }

      level.querySelectorAll('.plan-marker[aria-controls]').forEach(function (marker) {
        const tip = tipOf(marker);

        function peek(e) {
          if (e.pointerType !== 'mouse' || drag) return;
          clearTimeout(peekTimer);
          if (!tip.hidden) return;
          openTip(marker, tip);
          marker.dataset.peek = '';
        }

        function unpeek(e) {
          if (e.pointerType !== 'mouse' || marker.dataset.peek === undefined) return;
          clearTimeout(peekTimer);
          peekTimer = setTimeout(function () { closeTips(); }, PEEK_DELAY);
        }

        marker.addEventListener('pointerenter', peek);
        marker.addEventListener('pointerleave', unpeek);
        tip.addEventListener('pointerenter', function (e) {
          if (e.pointerType === 'mouse') clearTimeout(peekTimer);
        });
        tip.addEventListener('pointerleave', unpeek);
        marker.addEventListener('dblclick', function (e) {
          e.stopPropagation();
          const image = tip.querySelector('[data-marker-image]');
          const destination = tip.querySelector('[data-explore]');
          if (image) {
            openMarkerImage(image, marker);
          } else if (destination) {
            explore(destination.dataset.explore, destination.dataset.location, pointOf(marker), marker);
          }
        });

        marker.addEventListener('click', function (e) {
          e.stopPropagation();
          if (marker.dataset.peek !== undefined) {
            clearTimeout(peekTimer);
            delete marker.dataset.peek;
          } else if (tip.hidden) {
            openTip(marker, tip);
          } else {
            closeTips();
          }
        });
      });

      document.addEventListener('click', function (e) {
        if (!e.target.closest('.plan-marker-tip, .plan-marker, .exploration-zoom')) closeTips();
      }, { signal: signal });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeTips();
      }, { signal: signal });

      if (!picture.complete || !picture.naturalWidth) picture.addEventListener('load', reset, { once: true });

      return {
        step: step,
        reset: reset,
        refresh: refresh,
        closeTips: closeTips,
        zoom: function () { return zoom; },
        maxZoom: steps[steps.length - 1],
        diveReady: function () { return selectedImage() !== null || deeperOf(level) !== null; },
      };
    }

    function syncZoom() {
      const level = current();
      const viewer = viewers.get(level);
      zoomColumn.hidden = !viewer;
      if (!viewer) return;
      const zoom = viewer.zoom();
      zoomLabel.textContent = '×' + zoom.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
      zoomIn.disabled = zoom >= viewer.maxZoom - 0.001 && !viewer.diveReady();
      zoomOut.disabled = zoom <= ZOOM_LEVELS[0] + 0.001 && index === 0;
    }

    function stored(key) {
      try {
        return localStorage.getItem('exploration.' + key);
      } catch (e) {
        return null;
      }
    }

    function store(key, on) {
      try {
        localStorage.setItem('exploration.' + key, on ? '1' : '0');
      } catch (e) {}
    }

    let labelsOn = stored('labels') !== '0';

    function syncOptions() {
      const level = current();
      const overview = level.querySelector(':scope > .exploration-overview');
      options.hidden = !isImage(level) || !level.querySelector('.plan-marker[aria-controls]');
      frame.style.setProperty('--overview-offset', overview ? overview.offsetWidth + 'px' : '0px');
      frame.style.setProperty('--overview-lift', overview ? overview.offsetHeight + 'px' : '0px');
      labelsButton.classList.toggle('active', labelsOn);
      labelsButton.setAttribute('aria-pressed', labelsOn);
      viewers.forEach(function (viewer, image) {
        image.classList.toggle('labels-hidden', !labelsOn);
      });
    }

    const uiButton = frame.querySelector('[data-exploration-ui]');
    uiButton.addEventListener('click', function () {
      const hidden = root.classList.toggle('ui-hidden');
      uiButton.setAttribute('aria-pressed', hidden);
      uiButton.classList.toggle('active', hidden);
      uiButton.title = hidden ? 'Afficher l\'interface' : 'Masquer l\'interface';
      uiButton.setAttribute('aria-label', uiButton.title);
    });

    labelsButton.addEventListener('click', function () {
      labelsOn = !labelsOn;
      store('labels', labelsOn);
      syncOptions();
    });

    function scope() {
      const level = current();
      if (!isImage(level)) {
        return root.dataset.location && loaded[root.dataset.location] ? { location: root.dataset.location, base: path.slice(0, index + 1) } : null;
      }
      let entry = index;
      while (entry > 0 && isImage(path[entry - 1]) && path[entry - 1].dataset.location === level.dataset.location) entry--;
      return { location: level.dataset.location, base: path.slice(0, entry) };
    }

    function mapOf(base) {
      return base.length === 1 && !isImage(base[0]) ? base[0] : null;
    }

    function withoutMap(levels, before) {
      if (!before || !before.dataset.source) return levels;
      return levels.filter(function (level) {
        return level.dataset.source !== before.dataset.source;
      });
    }

    function levelsOf(location, before) {
      return withoutMap(loaded[location], before);
    }

    function levelOf(here, key) {
      if (key === 'map') return mapOf(here.base);
      return levelsOf(here.location, here.base[here.base.length - 1]).find(function (level) { return level.dataset.level === key; }) || null;
    }

    function deeperOf(level) {
      const levels = loaded[level.dataset.location];
      const position = Array.isArray(levels) ? levels.indexOf(level) : -1;
      return position < 0 ? null : levels[position + 1] || null;
    }

    function choose(key, origin) {
      const here = scope();
      const target = here ? levelOf(here, key) : null;
      if (busy || !target || target === current()) return;
      const levels = here.base.concat(levelsOf(here.location, here.base[here.base.length - 1]));
      const next = levels.lastIndexOf(target);
      if (path[next] === target) {
        navigate(next, origin);
      } else if (next > index) {
        path = levels;
        navigate(next, origin);
      } else {
        go(next, null, levels);
      }
    }

    function diveDeeper(level, force) {
      press(1, pointOf(null), function () { choose(deeperOf(level).dataset.level); }, force);
    }

    function addSwitch(levelSwitch) {
      switches.set(levelSwitch.dataset.location, levelSwitch);
      levelSwitch.querySelectorAll('[data-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () { choose(tab.dataset.tab); });
      });
    }

    function syncTabs() {
      const level = current();
      const here = scope();
      switches.forEach(function (levelSwitch, location) {
        const tabs = Array.from(levelSwitch.querySelectorAll('[data-tab]'));
        const shown = here !== null && here.location === location;
        tabs.forEach(function (tab) {
          tab.hidden = !shown || levelOf(here, tab.dataset.tab) === null;
        });
        levelSwitch.hidden = tabs.filter(function (tab) { return !tab.hidden; }).length < 2;
        tabs.forEach(function (tab) {
          const selected = !levelSwitch.hidden && levelOf(here, tab.dataset.tab) === level;
          tab.classList.toggle('active', selected);
          tab.setAttribute('aria-selected', selected);
          if (selected) {
            levelSwitch.style.setProperty('--switch-x', tab.offsetLeft + 'px');
            levelSwitch.style.setProperty('--switch-width', tab.offsetWidth + 'px');
          }
        });
      });
      const key = rootLevels.includes(level) ? level.dataset.level : null;
      texts.forEach(function (text) {
        text.hidden = text.dataset.levelText !== key;
      });
    }

    function syncTrail() {
      const level = current();
      trail.hidden = world && !isImage(level);
      trail.innerHTML = '';
      if (trail.hidden) return;
      const home = root.dataset.mapUrl;
      if (live) {
        const map = path.findIndex(function (step) { return step.dataset.level === 'map'; });
        if (map >= 0) {
          addCrumb('Empire', map);
        } else {
          addText('Empire');
        }
      } else if (home) {
        addLink('Empire', expanded() ? home + (home.includes('?') ? '&' : '?') + FULLSCREEN_PARAM + '=1' : home);
      } else if (!isImage(path[0])) {
        addCrumb(path[0].dataset.label, 0);
      }
      if (!isImage(level)) {
        addAncestors(root.dataset.trail);
        addCurrent(root.dataset.name);
        return;
      }
      const here = scope();
      const entry = mapOf(here.base) ? 0 : here.base.length;
      addAncestors(level.dataset.trail);
      if (entry < index) {
        addCrumb(level.dataset.name, entry);
      } else {
        addText(level.dataset.name);
      }
      if (level.dataset.level === 'marker') addCrumb(path[index - 1].dataset.label, index - 1);
      addCurrent(level.dataset.label);
    }

    function lastPositionOf(location) {
      for (let position = index - 1; position >= 0; position--) {
        const step = path[position];
        if ((isImage(step) ? step.dataset.location : root.dataset.location) === location) return position;
      }
      return -1;
    }

    function addAncestors(json) {
      JSON.parse(json || '[]').forEach(function (ancestor) {
        const position = lastPositionOf(String(ancestor.id));
        if (position >= 0) {
          addCrumb(ancestor.name, position);
        } else if (live) {
          if (ancestor.explorable && root.dataset.fragmentUrl) {
            addButton(ancestor.name, function () { explore(null, String(ancestor.id), pointOf(null)); });
          } else {
            addText(ancestor.name);
          }
        } else if (ancestor.url) {
          addLink(ancestor.name, ancestor.url);
        } else {
          addText(ancestor.name);
        }
      });
    }

    function addText(label) {
      const text = document.createElement('span');
      text.className = 'exploration-crumb plain';
      text.textContent = label;
      trail.appendChild(text);
    }

    function addCurrent(label) {
      const here = document.createElement('span');
      here.className = 'exploration-crumb current';
      here.setAttribute('aria-current', 'location');
      here.textContent = label;
      trail.appendChild(here);
    }

    function addLink(label, href) {
      const link = document.createElement('a');
      link.className = 'exploration-crumb';
      link.href = href;
      link.textContent = label;
      trail.appendChild(link);
    }

    function addCrumb(label, position) {
      addButton(label, function () { navigate(position); });
    }

    function addButton(label, action) {
      const crumb = document.createElement('button');
      crumb.type = 'button';
      crumb.className = 'exploration-crumb';
      crumb.textContent = label;
      crumb.addEventListener('click', action);
      trail.appendChild(crumb);
    }

    function sync() {
      syncZoom();
      syncTabs();
      syncTrail();
      syncOptions();
    }

    function drawFog(level) {
      const fog = level.querySelector('.exploration-stage > .fog-layer');
      const picture = level.querySelector('.exploration-picture');
      if (!fog || fog.dataset.drawn !== undefined) return;
      if (!picture.naturalWidth) {
        picture.addEventListener('load', function () { drawFog(level); }, { once: true });
        return;
      }
      const points = Array.from(level.querySelectorAll('.plan-marker[aria-controls]:not(.gm-only)')).map(function (marker) {
        return { x: parseFloat(marker.style.getPropertyValue('--x')), y: parseFloat(marker.style.getPropertyValue('--y')), radius: FOG_RADIUS };
      });
      Clouds.fog(fog, points, FOG_WIDTH, Math.round(FOG_WIDTH * picture.naturalHeight / picture.naturalWidth));
      fog.dataset.drawn = '';
    }

    function activate(level, child) {
      level.classList.add('active');
      level.removeAttribute('inert');
      drawFog(level);
      const clouds = level.querySelector('.cloud-layer.picture');
      if (clouds && clouds.childElementCount === 0) {
        Clouds.fill(clouds, function () { return Clouds.between(-5, 95); }, CLOUD_DENSITY);
      }
      const viewer = viewers.get(level);
      if (viewer) {
        viewer.reset();
      } else if (child) {
        const map = level.querySelector('.map-frame');
        if (map) map.dispatchEvent(new CustomEvent('map:focus', { detail: { location: child.dataset.location || null } }));
      }
    }

    function deactivate(level) {
      level.classList.remove('active', 'leaving', 'entering', 'down', 'up');
      level.setAttribute('inert', '');
      const viewer = viewers.get(level);
      if (viewer) viewer.closeTips();
    }

    function go(next, origin, nextPath) {
      const target = (nextPath || path)[next];
      const from = current();
      if (busy || !target || target === from) return;
      const direction = next > index || nextPath ? 'down' : 'up';
      const child = direction === 'up' ? path[next + 1] : null;
      if (nextPath) path = nextPath;
      index = next;
      resetPressure();
      transition(from, target, direction, origin || pointOf(null), child);
      sync();
      announce();
    }

    function announce() {
      const level = current();
      const child = path[index + 1];
      const location = isImage(level) ? level.dataset.location : (child && isImage(child) ? child.dataset.location : root.dataset.location);
      root.dispatchEvent(new CustomEvent('exploration:change', { bubbles: true, detail: { location: location, level: level.dataset.level, marker: level.dataset.marker || null, gmOnly: isGmOnly(level) } }));
    }

    function isGmOnly(level) {
      const button = level.dataset.marker ? root.querySelector('[data-marker-image][data-marker="' + level.dataset.marker + '"]') : null;
      const marker = button ? markerOfTip(button) : null;
      return marker !== null && marker.classList.contains('gm-only');
    }

    function transition(from, to, direction, origin, child) {
      const duration = reducedMotion.matches ? REDUCED_TRANSITION : TRANSITION;
      busy = true;
      frame.style.setProperty('--origin-x', origin.x + 'px');
      frame.style.setProperty('--origin-y', origin.y + 'px');
      activate(to, child);
      from.classList.add('leaving', direction);
      to.classList.add('entering', direction);
      curtain.classList.add('sweeping', direction);
      setTimeout(function () {
        deactivate(from);
        to.classList.remove('entering', 'down', 'up');
        curtain.classList.remove('sweeping', 'down', 'up');
        busy = false;
        if (!isImage(to)) window.dispatchEvent(new Event('resize'));
      }, duration);
    }

    function navigate(next, origin) {
      if (busy || next === index || !path[next]) return;
      if (!withHistory) {
        go(next, origin);
      } else if (next > index) {
        history.pushState({ exploration: next }, '');
        go(next, origin);
      } else {
        history.go(next - index);
      }
    }

    function climb() {
      if (index > 0) navigate(index - 1);
    }

    function resetPressure() {
      clearTimeout(pressure.timer);
      pressure = { count: 0, direction: 0, timer: null };
      gauge.hidden = true;
      gauge.style.setProperty('--progress', 0);
    }

    function press(direction, point, action, force) {
      if (busy) return;
      if (force) {
        resetPressure();
        action();
        return;
      }
      if (pressure.direction !== direction) resetPressure();
      pressure.direction = direction;
      pressure.count++;
      clearTimeout(pressure.timer);
      gauge.style.setProperty('--gx', point.x + 'px');
      gauge.style.setProperty('--gy', point.y + 'px');
      gauge.style.setProperty('--progress', Math.min(1, pressure.count / GAUGE_STEPS));
      gaugeText.textContent = direction > 0 ? 'Continuer pour explorer' : 'Continuer pour remonter';
      gauge.hidden = false;
      if (pressure.count >= GAUGE_STEPS) {
        setTimeout(function () {
          resetPressure();
          action();
        }, 150);
        return;
      }
      pressure.timer = setTimeout(resetPressure, GAUGE_DECAY);
    }

    function climbPressure(force) {
      if (index === 0) return;
      press(-1, pointOf(null), climb, force);
    }

    function explore(url, location, origin, marker) {
      const here = current();
      if (isImage(here) && here.dataset.location === location) {
        const deeper = deeperOf(here);
        if (deeper) choose(deeper.dataset.level, origin);
        return;
      }
      if (loaded[location] instanceof Promise) return;
      if (loaded[location]) {
        enter(loaded[location], origin, marker);
        return;
      }
      const source = root.dataset.fragmentUrl ? root.dataset.fragmentUrl + '?location=' + encodeURIComponent(location) : url;
      loaded[location] = fetch(source)
        .then(function (response) { return response.ok ? response.text() : Promise.reject(response); })
        .then(function (html) {
          const holder = document.createElement('div');
          holder.innerHTML = html;
          const levels = Array.from(holder.querySelectorAll(':scope > .exploration-level'));
          if (levels.length === 0) return Promise.reject();
          levels.forEach(function (level) {
            level.setAttribute('inert', '');
            frame.insertBefore(level, trail);
            prepare(level);
          });
          const levelSwitch = holder.querySelector(':scope > .exploration-switch');
          if (levelSwitch) {
            frame.insertBefore(levelSwitch, trail);
            addSwitch(levelSwitch);
          }
          loaded[location] = levels;
          enter(levels, origin, marker);
        })
        .catch(function () { delete loaded[location]; });
    }

    function markerLevel(button, marker) {
      if (markerLevels.has(button)) return markerLevels.get(button);
      const parent = marker.closest('.exploration-level');
      const parentPicture = parent.querySelector('.exploration-picture');
      const level = document.createElement('div');
      level.className = 'exploration-level image';
      level.dataset.level = 'marker';
      level.dataset.label = button.dataset.markerTitle;
      level.dataset.marker = button.dataset.marker;
      level.dataset.location = parent.dataset.location;
      level.dataset.name = parent.dataset.name;
      level.dataset.trail = parent.dataset.trail || '';
      level.dataset.noZoom = '';
      level.setAttribute('inert', '');
      const stage = document.createElement('div');
      stage.className = 'exploration-stage';
      const picture = document.createElement('img');
      picture.className = 'exploration-picture';
      picture.src = button.dataset.markerImage;
      picture.alt = button.dataset.markerTitle;
      picture.draggable = false;
      stage.appendChild(picture);
      const overview = document.createElement('button');
      overview.type = 'button';
      overview.className = 'exploration-overview';
      overview.dataset.explorationUp = '';
      overview.title = 'Remonter d\'un niveau';
      overview.setAttribute('aria-label', overview.title);
      const thumbnail = document.createElement('img');
      thumbnail.src = parentPicture.currentSrc || parentPicture.src;
      thumbnail.alt = '';
      overview.appendChild(thumbnail);
      const spot = document.createElement('span');
      spot.className = 'exploration-overview-spot';
      spot.style.setProperty('--x', marker.style.getPropertyValue('--x'));
      spot.style.setProperty('--y', marker.style.getPropertyValue('--y'));
      overview.appendChild(spot);
      level.append(stage, overview);
      frame.insertBefore(level, trail);
      prepare(level);
      markerLevels.set(button, level);
      return level;
    }

    function openMarkerImage(button, marker) {
      enter([markerLevel(button, marker)], pointOf(marker), marker);
    }

    function markerOfTip(element) {
      return frame.querySelector('[aria-controls="' + element.closest('.plan-marker-tip').id + '"]');
    }

    function imageButtonOf(id) {
      return id ? current().querySelector('[data-marker-image][data-marker="' + id + '"]') : null;
    }

    function startOnMarker(id) {
      const button = imageButtonOf(id);
      if (!button) return;
      path = path.slice(0, index + 1).concat([markerLevel(button, markerOfTip(button))]);
      index++;
    }

    function followMarker(id) {
      if (isImage(current()) && current().dataset.level === 'marker') {
        climb();
        return;
      }
      const button = imageButtonOf(id);
      if (button) openMarkerImage(button, markerOfTip(button));
    }

    function setOverview(level, from, marker) {
      const overview = level.querySelector(':scope > .exploration-overview');
      const original = overviews.get(level);
      if (!overview || !original) return;
      const picture = from && isImage(from) ? from.querySelector('.exploration-picture') : null;
      const spot = picture ? (marker ? { x: marker.style.getPropertyValue('--x'), y: marker.style.getPropertyValue('--y') } : null) : original.spot;
      overview.querySelector('img').src = picture ? picture.currentSrc || picture.src : original.src;
      let dot = overview.querySelector('.exploration-overview-spot');
      if (!spot) {
        if (dot) dot.remove();
        return;
      }
      if (!dot) {
        dot = document.createElement('span');
        dot.className = 'exploration-overview-spot';
        overview.appendChild(dot);
      }
      dot.style.setProperty('--x', spot.x);
      dot.style.setProperty('--y', spot.y);
    }

    function enter(levels, origin, marker) {
      if (busy) return;
      const from = current();
      const entered = withoutMap(levels, from);
      if (entered.length === 0) return;
      setOverview(entered[0], from, marker);
      path = path.slice(0, index + 1).concat(entered);
      navigate(index + 1, origin);
    }

    frame.addEventListener('map:beyond', function (e) {
      if (busy || isImage(current())) return;
      const location = e.detail.location;
      if (location) {
        const button = root.querySelector('.map-panel [data-explore][data-location="' + location + '"]');
        if (!button) return;
        const marker = frame.querySelector('.other-location-marker[data-location="' + location + '"]');
        const origin = pointOf(marker);
        press(1, origin, function () { explore(button.dataset.explore, location, origin); }, e.detail.force);
      } else if (!world && path[index + 1]) {
        const origin = pointOf(frame.querySelector('.location-current-icon'));
        press(1, origin, function () { navigate(index + 1, origin); }, e.detail.force);
      }
    });

    frame.addEventListener('dblclick', function (e) {
      if (busy || isImage(current())) return;
      const place = e.target.closest('.other-location-marker[data-dive]');
      if (place) {
        e.preventDefault();
        explore(place.dataset.dive, place.dataset.location, pointOf(place));
        return;
      }
      const here = e.target.closest('.location-current-icon.explorable');
      if (here && path[index + 1]) navigate(index + 1, pointOf(here));
    });

    root.addEventListener('click', function (e) {
      const view = e.target.closest('[data-marker-image]');
      if (view) {
        openMarkerImage(view, markerOfTip(view));
        return;
      }
      const button = e.target.closest('[data-explore]');
      if (button) {
        e.preventDefault();
        const tip = button.closest('.plan-marker-tip');
        const marker = tip
          ? markerOfTip(button)
          : frame.querySelector('.other-location-marker[data-location="' + button.dataset.location + '"]');
        explore(button.dataset.explore, button.dataset.location, pointOf(marker), tip ? marker : null);
        return;
      }
      if (e.target.closest('[data-exploration-dive]')) {
        if (!busy && path[index + 1]) navigate(index + 1, pointOf(frame.querySelector('.location-current-icon')));
        return;
      }
      if (e.target.closest('[data-exploration-up]')) climb();
    });

    zoomIn.addEventListener('click', function () {
      const viewer = viewers.get(current());
      if (viewer) viewer.step(1);
    });
    zoomOut.addEventListener('click', function () {
      const viewer = viewers.get(current());
      if (viewer) viewer.step(-1);
    });

    frame.querySelectorAll('.exploration-switch').forEach(addSwitch);

    function setupFullscreen() {
      let placeholder = null;

      function setExpanded(on) {
        root.classList.toggle('expanded', on);
        if (!on && placeholder) {
          root.classList.remove('pseudo');
          placeholder.replaceWith(root);
          placeholder = null;
        }
        fullscreenButtons.forEach(function (button) {
          button.classList.toggle('active', on);
          button.setAttribute('aria-pressed', on);
        });
        window.dispatchEvent(new Event('resize'));
        sync();
      }

      function openPseudo() {
        placeholder = document.createComment('exploration');
        root.before(placeholder);
        document.body.appendChild(root);
        root.classList.add('pseudo');
        setExpanded(true);
      }

      fullscreenButtons.forEach(function (button) {
        button.addEventListener('click', function () {
          if (expanded()) {
            if (document.fullscreenElement === root) {
              document.exitFullscreen();
            } else {
              setExpanded(false);
            }
          } else if (root.requestFullscreen) {
            root.requestFullscreen().catch(openPseudo);
          } else {
            openPseudo();
          }
        });
      });

      document.addEventListener('fullscreenchange', function () {
        if (root.classList.contains('pseudo')) return;
        setExpanded(document.fullscreenElement === root);
      }, { signal: signal });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && root.classList.contains('pseudo')) setExpanded(false);
      }, { signal: signal });

      function stopUpgrade() {
        document.removeEventListener('pointerdown', upgradeToFullscreen, true);
        document.removeEventListener('keydown', upgradeToFullscreen, true);
      }

      function upgradeToFullscreen(e) {
        if (!root.classList.contains('pseudo') || !root.requestFullscreen) {
          stopUpgrade();
          return;
        }
        if (e.key === 'Escape' || (e.target.closest && e.target.closest('[data-exploration-fullscreen]'))) return;
        stopUpgrade();
        placeholder.replaceWith(root);
        placeholder = null;
        root.classList.remove('pseudo');
        root.requestFullscreen().catch(openPseudo);
      }

      const address = new URL(window.location.href);
      if (address.searchParams.has(FULLSCREEN_PARAM)) {
        address.searchParams.delete(FULLSCREEN_PARAM);
        history.replaceState(history.state, '', address.pathname + address.search + address.hash);
        openPseudo();
        document.addEventListener('pointerdown', upgradeToFullscreen, { capture: true, signal: signal });
        document.addEventListener('keydown', upgradeToFullscreen, { capture: true, signal: signal });
      }
    }

    if (live) {
      fullscreenButtons.forEach(function (button) { button.hidden = true; });
      root.querySelectorAll('.map-frame').forEach(function (map) { maps.push(MapView.setup(map)); });
    } else {
      setupFullscreen();
    }

    window.addEventListener('resize', function () {
      viewers.forEach(function (viewer, level) {
        if (level.classList.contains('active')) viewer.refresh();
      });
      syncOptions();
    }, { signal: signal });

    if (withHistory) {
      history.replaceState({ exploration: 0 }, '');
      window.addEventListener('popstate', function (e) {
        const next = e.state && typeof e.state.exploration === 'number' ? e.state.exploration : 0;
        if (next !== index && path[next]) go(next);
      }, { signal: signal });
    }

    const startMarker = root.dataset.startMarker || '';
    const sameSpot = previous && previous.dataset.location === root.dataset.location && previous.dataset.start === root.dataset.start;
    const shownMarker = sameSpot ? previous.dataset.startMarker || '' : startMarker;
    const animated = (shownMarker === '') !== (startMarker === '');
    startOnMarker(animated ? shownMarker : startMarker);

    path.forEach(function (level, position) {
      if (position === index) {
        activate(level);
      } else {
        deactivate(level);
      }
    });
    sync();
    announce();
    if (animated) followMarker(startMarker);
    return handle;
  }

  return { setup: setup };
})();
