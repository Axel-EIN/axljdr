(function () {
  const frame = document.querySelector('.map-frame');
  if (!frame) return;

  const map = frame.querySelector('.map-drag');
  const mapImage = map.querySelector('.map-image');
  const view = frame.querySelector('.minimap .minimap-view');
  const zoomLevel = frame.querySelector('.map-zoom-level');
  const mistLayers = Array.from(frame.querySelectorAll('.mist-veil .mist-layer'));
  const world = frame.classList.contains('world');
  const draggable = frame.classList.contains('draggable');
  const markerSize = parseFloat(getComputedStyle(frame).getPropertyValue('--marker-size')) || 1;

  const DRAG_THRESHOLD = 5;
  const WHEEL_PAUSE = 200;
  const ZOOM_LEVELS = [0.25, 0.5, 1, 1.5, 2];
  const MIN_SCALE = ZOOM_LEVELS[0];
  const MAX_SCALE = ZOOM_LEVELS[ZOOM_LEVELS.length - 1];
  const NORMAL_IMAGE_SCALE = 0.5;
  const FOCUS_SCALE = 1;
  const MARKER_MIN_SCALE = 0.5;
  const NEAR_SCALE = ZOOM_LEVELS[ZOOM_LEVELS.length - 2];
  const HOUR_DISTANCE = 24;
  const WALK_BLOCK_HOURS = 4;
  const DAY_HOURS = 24;
  const HALF_DAY_LIMIT_HOURS = 6;
  const REST_CYCLE_HOURS = [1, 1, 10];
  const ROUTE_MARGIN = 0.6;
  const ZOOM_DURATION = 500;
  const FOG_WIDTH = 720;
  const FOG_RADIUS = { region: 0.11, city: 0.09, temple: 0.06, wanderer: 0.04, 'location-pulse-icon': 0.11, other: 0.075 };
  const MIST_DEPTH = { far: 0.4, mid: 0.7, near: 1 };
  const CLOUD_GROUPS = [
    { count: 32, size: [0.7, 1.3], alpha: [0.3, 0.85] },
    { count: 20, size: [0.4, 0.7], alpha: [0.15, 0.5] },
    { count: 12, size: [0.8, 1.3], alpha: [0.85, 1] },
  ];
  const CLOUD_WIDTH = 600;
  const CLOUD_HEIGHT = 240;
  const CLOUD_LANE = 4;
  const CLOUD_BLUR = 3;
  const CLOUD_SHADOW_BLUR = 10;

  let x = 0, y = 0, scale = 1;
  let mapW = 0, mapH = 0;
  let territories = 'territories' in frame.dataset;
  let pendingSrc = null;
  let ready = false;
  let drag = null;
  let pinch = null;
  let dragMoved = false;
  let shown = { x: 0, y: 0, scale: 1 };
  let mistOffset = { x: 0, y: 0 };
  let mistCenter = null;
  let target = null;
  let tween = null;
  let animateNext = false;

  function frameCenter(clientX, clientY) {
    const rect = frame.getBoundingClientRect();
    return { x: clientX - rect.left - rect.width / 2, y: clientY - rect.top - rect.height / 2 };
  }

  function minScale() {
    if (!draggable || !mapW || !mapH) return MIN_SCALE;
    return Math.min(MAX_SCALE, Math.max(MIN_SCALE, frame.clientWidth / mapW, frame.clientHeight / mapH));
  }

  function boundScale(value) {
    return Math.min(MAX_SCALE, Math.max(minScale(), value));
  }

  function nextLevel(direction) {
    const levels = direction > 0 ? ZOOM_LEVELS : ZOOM_LEVELS.slice().reverse();
    const next = levels.find(function (level) {
      return direction > 0 ? level > scale + 0.001 : level < scale - 0.001;
    });
    return next === undefined ? levels[levels.length - 1] : next;
  }

  function nearestLevel() {
    const floor = minScale();
    return ZOOM_LEVELS.filter(function (level) { return level >= floor; }).reduce(function (best, level) {
      return Math.abs(level - scale) < Math.abs(best - scale) ? level : best;
    }, floor);
  }

  function clampAxis(value, size, frameSize) {
    if (size <= frameSize) return -size / 2;
    return Math.min(-frameSize / 2, Math.max(frameSize / 2 - size, value));
  }

  function clamp() {
    if (!draggable) return;
    x = clampAxis(x, mapW * scale, frame.clientWidth);
    y = clampAxis(y, mapH * scale, frame.clientHeight);
  }

  function updateMinimap(dx, dy, ds) {
    const width = mapW * ds;
    const height = mapH * ds;

    if (view) {
      view.style.left = ((-dx - frame.clientWidth / 2) / width * 100) + '%';
      view.style.top = ((-dy - frame.clientHeight / 2) / height * 100) + '%';
      view.style.width = (frame.clientWidth / width * 100) + '%';
      view.style.height = (frame.clientHeight / height * 100) + '%';
    }
  }

  function draw(dx, dy, ds) {
    shown = { x: dx, y: dy, scale: ds };
    map.style.transform = 'translate(' + dx + 'px, ' + dy + 'px) scale(' + ds + ')';
    frame.style.setProperty('--marker-scale', markerSize * Math.min(Math.max(ds, MARKER_MIN_SCALE), 1) / ds);
    frame.style.setProperty('--icon-scale', Math.max(ds, 1));
    frame.style.setProperty('--map-scale', ds);
    frame.style.setProperty('--portrait-scale', 1 / (ds * Math.max(ds, 1)));
    updateMinimap(dx, dy, ds);
    updateMist(dx, dy, ds);
  }

  function wrap(value, size) {
    return ((value % size) + size) % size;
  }

  function updateMist(dx, dy, ds) {
    if (mistLayers.length === 0) return;
    const center = { x: -dx / ds, y: -dy / ds };
    if (mistCenter) {
      mistOffset.x -= (center.x - mistCenter.x) * ds;
      mistOffset.y -= (center.y - mistCenter.y) * ds;
    }
    mistCenter = center;
    const width = frame.clientWidth;
    const height = frame.clientHeight;
    frame.style.setProperty('--veil-x', (-width / 2 - dx) / ds + 'px');
    frame.style.setProperty('--veil-y', (-height / 2 - dy) / ds + 'px');
    frame.style.setProperty('--veil-scale', 1 / ds);
    frame.style.setProperty('--veil-width', width + 'px');
    frame.style.setProperty('--veil-height', height + 'px');
    const unit = height / 100;
    mistLayers.forEach(function (layer) {
      const depth = MIST_DEPTH[Object.keys(MIST_DEPTH).find(function (name) { return layer.classList.contains(name); })];
      const style = getComputedStyle(layer);
      const bottom = parseFloat(style.getPropertyValue('--mist-bottom')) * unit;
      const band = parseFloat(style.getPropertyValue('--mist-height')) * (parseFloat(style.getPropertyValue('--mist-stretch')) || 1) * unit;
      const shift = -mistOffset.y * depth;
      layer.style.setProperty('--mist-shift-x', (mistOffset.x * depth).toFixed(1) + 'px');
      layer.style.setProperty('--mist-shift-y', (wrap(bottom + shift + band, height + band) - band - bottom).toFixed(1) + 'px');
    });
  }

  function stopTween() {
    if (tween === null) return;
    cancelAnimationFrame(tween);
    tween = null;
    x = shown.x;
    y = shown.y;
    scale = shown.scale;
  }

  function render() {
    if (zoomLevel) zoomLevel.textContent = '×' + scale.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
    frame.classList.toggle('zoom-near', scale >= NEAR_SCALE - 0.001);
    frame.classList.toggle('zoom-far', scale < FOCUS_SCALE);
    updateImage();
    cancelAnimationFrame(tween);
    tween = null;
    if (!animateNext) {
      draw(x, y, scale);
      return;
    }
    animateNext = false;
    const from = shown;
    const to = { x: x, y: y, scale: scale };
    const begin = performance.now();
    (function step(now) {
      const progress = Math.min(1, Math.max(0, now - begin) / ZOOM_DURATION);
      const eased = 1 - Math.pow(1 - progress, 4);
      draw(from.x + (to.x - from.x) * eased, from.y + (to.y - from.y) * eased, from.scale + (to.scale - from.scale) * eased);
      tween = progress < 1 ? requestAnimationFrame(step) : null;
    })(begin);
  }

  function imageSource() {
    return mapImage.dataset[(territories ? 'frontier' : 'clean') + (scale > NORMAL_IMAGE_SCALE ? 'Hd' : '')];
  }

  function updateImage() {
    const src = imageSource();
    if (src === pendingSrc || mapImage.getAttribute('src') === src) return;
    pendingSrc = src;
    const loader = new Image();
    loader.src = src;
    loader.decode()
      .then(function () {
        if (imageSource() === src) mapImage.src = src;
      })
      .catch(function () {})
      .finally(function () {
        if (pendingSrc === src) pendingSrc = null;
      });
  }

  function animate() {
    animateNext = true;
  }

  function centerOn(locX, locY, nextScale) {
    scale = boundScale(nextScale);
    x = -locX / 100 * mapW * scale;
    y = -locY / 100 * mapH * scale;
    clamp();
  }

  function zoomAt(nextScale, cx, cy) {
    nextScale = boundScale(nextScale);
    x = cx - (cx - x) * nextScale / scale;
    y = cy - (cy - y) * nextScale / scale;
    scale = nextScale;
    clamp();
    render();
  }

  function flyTo(locX, locY) {
    centerOn(locX, locY, Math.max(scale, FOCUS_SCALE));
    animate();
    render();
  }

  function between(min, max) {
    return min + Math.random() * (max - min);
  }

  function tone(style, name, alpha) {
    return 'rgb(' + style.getPropertyValue(name).trim() + ' / ' + alpha + ')';
  }

  function blob(ctx, cx, cy, radius, inner, outer, core) {
    const gradient = ctx.createRadialGradient(cx, cy, 0, cx, cy, radius);
    gradient.addColorStop(0, inner);
    if (core) gradient.addColorStop(core, inner);
    gradient.addColorStop(1, outer);
    ctx.fillStyle = gradient;
    ctx.fillRect(cx - radius, cy - radius, radius * 2, radius * 2);
  }

  function revealedPoints() {
    return Array.from(map.querySelectorAll('.other-location-marker[href], .map-party.wanderer, .location-pulse-icon')).map(function (element) {
      const size = ['region', 'city', 'temple', 'wanderer', 'location-pulse-icon'].find(function (name) { return element.classList.contains(name); });
      return { x: parseFloat(element.style.left), y: parseFloat(element.style.top), radius: FOG_RADIUS[size || 'other'] };
    });
  }

  function drawFog(fog) {
    const width = FOG_WIDTH;
    const height = Math.round(FOG_WIDTH * mapH / mapW);
    const ctx = fog.getContext('2d');
    fog.width = width;
    fog.height = height;

    ctx.fillStyle = tone(getComputedStyle(fog), '--fog-color', 1);
    ctx.fillRect(0, 0, width, height);
    ctx.globalCompositeOperation = 'destination-out';
    revealedPoints().forEach(function (point) {
      const cx = point.x / 100 * width;
      const cy = point.y / 100 * height;
      const radius = point.radius * width;
      blob(ctx, cx, cy, radius, 'rgb(0 0 0 / 1)', 'rgb(0 0 0 / 0)', 0.4);
      for (let i = 0; i < 5; i++) {
        const angle = between(0, Math.PI * 2);
        const offset = radius * between(0.3, 0.6);
        blob(ctx, cx + Math.cos(angle) * offset, cy + Math.sin(angle) * offset, radius * between(0.4, 0.7), 'rgb(0 0 0 / 0.8)', 'rgb(0 0 0 / 0)');
      }
    });
  }

  function cloudLayer() {
    const layer = document.createElement('canvas');
    layer.width = CLOUD_WIDTH;
    layer.height = CLOUD_HEIGHT;
    return layer;
  }

  function streakWithin(x, width) {
    return Math.min(width, x, CLOUD_WIDTH - x);
  }

  function bandCloud() {
    const base = CLOUD_HEIGHT * 0.55;
    const shape = { base: base, puffs: [], streaks: [], wisps: [] };
    for (let cloudlet = Math.round(between(1, 3)); cloudlet > 0; cloudlet--) {
      const span = CLOUD_WIDTH * between(0.15, 0.35);
      const left = between(CLOUD_WIDTH * 0.05, CLOUD_WIDTH * 0.95 - span);
      const height = CLOUD_HEIGHT * between(0.16, 0.3);
      for (let i = Math.round(between(12, 20)); i > 0; i--) {
        const along = between(0, 1);
        const radius = height * (0.25 + 0.5 * Math.sin(along * Math.PI)) * between(0.5, 1);
        shape.puffs.push({ x: left + span * along, y: base - radius * between(0.3, 1.3), radius: radius });
      }
      for (let i = Math.round(between(2, 3)); i > 0; i--) {
        const x = left + span * between(0.1, 0.9);
        shape.wisps.push({ x: x, y: base - height * between(0, 0.4), width: streakWithin(x, span * between(0.5, 1.2)) });
      }
    }
    return shape;
  }

  function cumulusCloud() {
    const base = CLOUD_HEIGHT * 0.65;
    const shape = { base: base, puffs: [], streaks: [], wisps: [] };
    const cx = CLOUD_WIDTH * between(0.35, 0.65);
    const rx = CLOUD_WIDTH * between(0.1, 0.18);
    const ry = CLOUD_HEIGHT * between(0.3, 0.45);
    for (let i = Math.round(between(22, 32)); i > 0; i--) {
      const angle = between(0, Math.PI);
      const reach = Math.sqrt(between(0.05, 1));
      shape.puffs.push({ x: cx + Math.cos(angle) * rx * reach, y: base - Math.sin(angle) * ry * reach * 0.8, radius: ry * between(0.18, 0.32) });
    }
    shape.wisps.push({ x: cx, y: base - ry * 0.05, width: streakWithin(cx, rx * between(1.3, 1.8)) });
    return shape;
  }

  function scatteredCloud() {
    const shape = { base: null, puffs: [], streaks: [], wisps: [] };
    for (let clump = Math.round(between(7, 12)); clump > 0; clump--) {
      const angle = between(0, Math.PI * 2);
      const reach = Math.sqrt(between(0, 1));
      const cx = CLOUD_WIDTH * (0.5 + Math.cos(angle) * 0.36 * reach);
      const cy = CLOUD_HEIGHT * (0.45 + Math.sin(angle) * 0.28 * reach);
      const size = CLOUD_HEIGHT * between(0.04, 0.08);
      for (let i = Math.round(between(5, 9)); i > 0; i--) {
        shape.puffs.push({ x: cx + between(-2.5, 2.5) * size, y: cy - between(0, 1.2) * size, radius: size * between(0.5, 1.1) });
      }
    }
    return shape;
  }

  function stratusCloud() {
    const shape = { base: null, puffs: [], streaks: [], wisps: [] };
    const cx = CLOUD_WIDTH * between(0.4, 0.6);
    for (let i = Math.round(between(4, 8)); i > 0; i--) {
      const x = cx + CLOUD_WIDTH * between(-0.15, 0.15);
      shape.streaks.push({ x: x, y: CLOUD_HEIGHT * between(0.35, 0.6), width: streakWithin(x, CLOUD_WIDTH * between(0.12, 0.35)), thickness: between(0.05, 0.12) });
    }
    for (let i = Math.round(between(1, 2)); i > 0; i--) {
      shape.wisps.push({ x: cx, y: CLOUD_HEIGHT * between(0.4, 0.55), width: streakWithin(cx, CLOUD_WIDTH * between(0.3, 0.45)) });
    }
    return shape;
  }

  const CLOUD_SHAPES = [bandCloud, bandCloud, cumulusCloud, scatteredCloud, stratusCloud];

  function streak(ctx, x, y, width, thickness, inner, outer, core) {
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(1, thickness);
    blob(ctx, 0, 0, width, inner, outer, core);
    ctx.restore();
  }

  function cloudSprite(style) {
    const sprite = cloudLayer();
    const body = cloudLayer();
    const silhouette = cloudLayer();
    const ctx = sprite.getContext('2d');
    const bodyCtx = body.getContext('2d');
    const silhouetteCtx = silhouette.getContext('2d');
    const shape = CLOUD_SHAPES[Math.floor(Math.random() * CLOUD_SHAPES.length)]();
    const base = shape.base;

    shape.puffs.forEach(function (puff) {
      blob(bodyCtx, puff.x, puff.y, puff.radius, tone(style, '--cloud-light', 1), tone(style, '--cloud-light', 0), 0.55);
    });
    shape.streaks.forEach(function (line) {
      streak(bodyCtx, line.x, line.y, line.width, line.thickness, tone(style, '--cloud-light', 0.95), tone(style, '--cloud-light', 0), 0.5);
    });

    if (base !== null) {
      bodyCtx.globalCompositeOperation = 'destination-out';
      const flat = bodyCtx.createLinearGradient(0, base - CLOUD_HEIGHT * 0.04, 0, base + CLOUD_HEIGHT * 0.06);
      flat.addColorStop(0, 'rgb(0 0 0 / 0)');
      flat.addColorStop(1, 'rgb(0 0 0 / 1)');
      bodyCtx.fillStyle = flat;
      bodyCtx.fillRect(0, base - CLOUD_HEIGHT * 0.04, CLOUD_WIDTH, CLOUD_HEIGHT);
    }

    bodyCtx.globalCompositeOperation = 'source-atop';
    if (base !== null) {
      const shade = bodyCtx.createLinearGradient(0, base - CLOUD_HEIGHT * 0.25, 0, base);
      shade.addColorStop(0, tone(style, '--cloud-shade', 0));
      shade.addColorStop(0.5, tone(style, '--cloud-shade', 0.2));
      shade.addColorStop(1, tone(style, '--cloud-shade', 0.6));
      bodyCtx.fillStyle = shade;
      bodyCtx.fillRect(0, 0, CLOUD_WIDTH, CLOUD_HEIGHT);
    }
    shape.puffs.forEach(function (puff) {
      blob(bodyCtx, puff.x + puff.radius * 0.3, puff.y + puff.radius * 0.35, puff.radius * 0.9, tone(style, '--cloud-shade', 0.15), tone(style, '--cloud-shade', 0));
      blob(bodyCtx, puff.x - puff.radius * 0.25, puff.y - puff.radius * 0.35, puff.radius * 0.6, tone(style, '--cloud-light', 0.4), tone(style, '--cloud-light', 0));
    });
    shape.streaks.forEach(function (line) {
      streak(bodyCtx, line.x, line.y + line.width * line.thickness * 0.5, line.width * 0.9, line.thickness * 0.6, tone(style, '--cloud-shade', 0.45), tone(style, '--cloud-shade', 0));
    });

    silhouetteCtx.drawImage(body, 0, 0);
    silhouetteCtx.globalCompositeOperation = 'source-in';
    silhouetteCtx.fillStyle = tone(style, '--cloud-shadow', 1);
    silhouetteCtx.fillRect(0, 0, CLOUD_WIDTH, CLOUD_HEIGHT);

    ctx.filter = 'blur(' + CLOUD_SHADOW_BLUR + 'px)';
    ctx.globalAlpha = 0.22;
    ctx.drawImage(silhouette, CLOUD_WIDTH * 0.03, CLOUD_HEIGHT * 0.2);
    ctx.globalAlpha = 1;
    ctx.filter = 'blur(' + CLOUD_BLUR + 'px)';
    ctx.drawImage(body, 0, 0);
    ctx.filter = 'none';

    shape.wisps.forEach(function (wisp) {
      streak(ctx, wisp.x, wisp.y, wisp.width, 0.15, tone(style, '--cloud-light', between(0.35, 0.6)), tone(style, '--cloud-light', 0));
    });

    return sprite;
  }

  function addClouds(clouds) {
    const style = getComputedStyle(clouds);
    const points = revealedPoints();
    function cloudTop() {
      if (points.length === 0) return between(-5, 95);
      const point = points[Math.floor(Math.random() * points.length)];
      return point.y - CLOUD_LANE / 2 + between(-CLOUD_LANE, CLOUD_LANE);
    }
    CLOUD_GROUPS.forEach(function (group) {
      for (let i = 0; i < group.count; i++) {
        const cloud = cloudSprite(style);
        const duration = between(300, 480);
        cloud.className = 'map-cloud';
        cloud.style.setProperty('--y', cloudTop() + '%');
        cloud.style.setProperty('--size', between(group.size[0], group.size[1]));
        cloud.style.setProperty('--alpha', between(group.alpha[0], group.alpha[1]));
        cloud.style.setProperty('--duration', duration + 's');
        cloud.style.setProperty('--delay', -between(0, duration) + 's');
        clouds.appendChild(cloud);
      }
    });
  }

  function init() {
    mapW = mapImage.naturalWidth / NORMAL_IMAGE_SCALE;
    mapH = mapImage.naturalHeight / NORMAL_IMAGE_SCALE;
    if (!mapW || !mapH) return;
    mapImage.style.width = mapW + 'px';
    mapImage.style.height = mapH + 'px';

    const locX = parseFloat(frame.dataset.locx);
    const locY = parseFloat(frame.dataset.locy);

    if (world) {
      if (isNaN(locX) || isNaN(locY)) {
        scale = minScale();
        x = -mapW * scale / 2;
        y = -mapH * scale / 2;
      } else {
        centerOn(locX, locY, FOCUS_SCALE);
      }
    } else {
      centerOn(locX, locY, parseFloat(frame.dataset.zoom) || FOCUS_SCALE);
    }

    const fog = map.querySelector('.map-fog');
    const clouds = map.querySelector('.map-clouds');
    if (fog) drawFog(fog);
    if (clouds) addClouds(clouds);

    ready = true;
    render();
    map.classList.add('ready');
  }

  if (mapImage.complete && mapImage.naturalWidth) {
    init();
  } else {
    mapImage.addEventListener('load', init, { once: true });
  }

  function start(clientX, clientY) {
    if (!ready || !draggable) return;
    stopTween();
    drag = { x: clientX, y: clientY, offsetX: x, offsetY: y };
    dragMoved = false;
  }

  function move(clientX, clientY) {
    if (!drag) return;
    const dx = clientX - drag.x;
    const dy = clientY - drag.y;
    if (!dragMoved && (Math.abs(dx) > DRAG_THRESHOLD || Math.abs(dy) > DRAG_THRESHOLD)) {
      dragMoved = true;
    }
    x = drag.offsetX + dx;
    y = drag.offsetY + dy;
    clamp();
    render();
  }

  function end() {
    if (!drag) return;
    drag = null;
  }

  function pinchOf(touches) {
    const center = frameCenter((touches[0].clientX + touches[1].clientX) / 2, (touches[0].clientY + touches[1].clientY) / 2);
    center.distance = Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
    return center;
  }

  map.addEventListener('mousedown', function (e) {
    e.preventDefault();
    start(e.clientX, e.clientY);
  });
  document.addEventListener('mousemove', function (e) {
    move(e.clientX, e.clientY);
  });
  document.addEventListener('mouseup', end);

  map.addEventListener('click', function (e) {
    if (dragMoved) {
      e.preventDefault();
      e.stopPropagation();
      dragMoved = false;
    }
  }, true);

  map.addEventListener('touchstart', function (e) {
    if (e.touches.length === 1) {
      start(e.touches[0].clientX, e.touches[0].clientY);
    } else if (world && ready && e.touches.length === 2) {
      end();
      stopTween();
      pinch = Object.assign(pinchOf(e.touches), { offsetX: x, offsetY: y, scale: scale });
    }
  }, { passive: true });
  document.addEventListener('touchmove', function (e) {
    if (pinch && e.touches.length === 2) {
      const current = pinchOf(e.touches);
      const next = boundScale(pinch.scale * current.distance / pinch.distance);
      x = current.x - (pinch.x - pinch.offsetX) * next / pinch.scale;
      y = current.y - (pinch.y - pinch.offsetY) * next / pinch.scale;
      scale = next;
      pinch.last = current;
      dragMoved = true;
      clamp();
      render();
      return;
    }
    if (!drag || e.touches.length !== 1) return;
    move(e.touches[0].clientX, e.touches[0].clientY);
  }, { passive: true });
  function touchEnd(e) {
    end();
    if (!pinch || e.touches.length >= 2) return;
    const last = pinch.last;
    pinch = null;
    if (!last) return;
    animate();
    zoomAt(nearestLevel(), last.x, last.y);
  }
  document.addEventListener('touchend', touchEnd);
  document.addEventListener('touchcancel', touchEnd);

  map.addEventListener('dragstart', function (e) { e.preventDefault(); });

  function stored(key) {
    try {
      return localStorage.getItem('map.' + key);
    } catch (e) {
      return null;
    }
  }

  function store(key, on) {
    try {
      localStorage.setItem('map.' + key, on ? '1' : '0');
    } catch (e) {}
  }

  const toggles = {
    labels: function (on) {
      frame.classList.toggle('labels-hidden', !on);
    },
    territories: function (on) {
      territories = on;
      if (ready) updateImage();
    },
    party: function (on) {
      frame.classList.toggle('party-hidden', !on);
    },
    fog: function (on) {
      frame.classList.toggle('fog-hidden', !on);
    },
  };

  frame.querySelectorAll('[data-map-toggle]').forEach(function (button) {
    const key = button.dataset.mapToggle;
    const apply = toggles[key];
    if (!apply) return;

    function set(on) {
      apply(on, button);
      button.classList.toggle('active', on);
      button.setAttribute('aria-pressed', on);
      if (world) store(key, on);
    }

    const saved = world ? stored(key) : null;
    if (saved !== null) set(saved === '1');

    button.addEventListener('click', function () {
      set(button.getAttribute('aria-pressed') !== 'true');
    });
  });

  const fullscreenBtn = frame.querySelector('[data-map-toggle="fullscreen"]');
  if (fullscreenBtn) {
    if (!frame.requestFullscreen) {
      fullscreenBtn.hidden = true;
    } else {
      fullscreenBtn.addEventListener('click', function () {
        if (document.fullscreenElement) {
          document.exitFullscreen();
        } else {
          frame.requestFullscreen();
        }
      });
      document.addEventListener('fullscreenchange', function () {
        const active = document.fullscreenElement === frame;
        fullscreenBtn.classList.toggle('active', active);
        fullscreenBtn.setAttribute('aria-pressed', active);
      });
    }
  }

  const recenterBtn = frame.querySelector('[data-map-recenter]');
  if (recenterBtn) {
    recenterBtn.addEventListener('click', function () {
      if (ready) flyTo(parseFloat(recenterBtn.dataset.locx), parseFloat(recenterBtn.dataset.locy));
    });
  }

  if (!world) return;

  window.addEventListener('resize', function () {
    if (!ready) return;
    zoomAt(scale, 0, 0);
  });

  frame.querySelectorAll('[data-map-zoom]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!ready) return;
      animate();
      zoomAt(nextLevel(button.dataset.mapZoom === 'in' ? 1 : -1), 0, 0);
    });
  });

  let wheelLock = 0;
  frame.addEventListener('wheel', function (e) {
    if (!ready || e.target.closest('.map-panel, .map-search, .map-route')) return;
    e.preventDefault();
    const now = Date.now();
    const locked = now < wheelLock;
    wheelLock = now + WHEEL_PAUSE;
    if (locked || e.deltaY === 0) return;
    const center = frameCenter(e.clientX, e.clientY);
    animate();
    zoomAt(nextLevel(e.deltaY < 0 ? 1 : -1), center.x, center.y);
  }, { passive: false });

  const controls = frame.querySelector('.map-controls');
  const controlsToggle = controls.querySelector('.map-controls-toggle');
  controlsToggle.addEventListener('click', function () {
    const open = controls.classList.toggle('open');
    controlsToggle.setAttribute('aria-expanded', open);
  });

  function selectPortrait(portrait) {
    frame.querySelectorAll('.map-portrait.selected').forEach(function (other) {
      if (other === portrait) return;
      other.classList.remove('selected');
      other.querySelector('.map-portrait-toggle').setAttribute('aria-expanded', 'false');
    });
    if (!portrait) return;
    portrait.classList.add('selected');
    portrait.querySelector('.map-portrait-toggle').setAttribute('aria-expanded', 'true');
  }

  const panel = frame.querySelector('.map-panel');
  const panelContent = panel.querySelector('.map-panel-content');
  let panelRequest = 0;

  function setTarget(element) {
    if (target) target.classList.remove('target');
    target = element;
    if (target) target.classList.add('target');
  }

  function closePanel() {
    panelRequest++;
    panel.hidden = true;
    panelContent.innerHTML = '';
    selectPortrait(null);
    setTarget(null);
  }

  function openPanel(trigger) {
    if (!trigger || !trigger.dataset.panel) return;
    setTarget(trigger.closest('.map-party, .other-location-marker'));
    const current = ++panelRequest;
    const portrait = trigger.closest('.map-portrait');
    selectPortrait(portrait);
    fetch(trigger.dataset.panel)
      .then(function (response) { return response.ok ? response.text() : Promise.reject(response); })
      .then(function (html) {
        if (current !== panelRequest) return;
        panelContent.innerHTML = html;
        panel.hidden = false;
        panel.scrollTop = 0;
      })
      .catch(function () {
        if (current === panelRequest) closePanel();
      });
  }

  map.addEventListener('click', function (e) {
    const trigger = e.target.closest('.other-location-marker[data-panel], .map-portrait-toggle');
    if (!trigger || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    openPanel(trigger);
  });

  panel.querySelector('.map-panel-close').addEventListener('click', closePanel);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closePanel();
  });

  const search = frame.querySelector('.map-search');
  const input = search.querySelector('.search-bar-input');
  const list = search.querySelector('.search-bar-suggestions');
  const empty = list.querySelector('.search-suggestion-empty');
  const items = Array.from(list.querySelectorAll('.search-suggestion'));
  const sections = Array.from(list.querySelectorAll('.search-suggestions-section'));

  function normalize(text) {
    return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  }

  items.forEach(function (item) {
    item.dataset.search = normalize(item.querySelector('.search-suggestion-label').textContent);
  });

  function visibleItems() {
    return items.filter(function (item) { return !item.hidden; });
  }

  function filter() {
    const term = normalize(input.value);
    items.forEach(function (item) {
      item.hidden = !item.dataset.search.includes(term);
      item.classList.remove('active');
    });
    sections.forEach(function (section) {
      section.hidden = !section.querySelector('.search-suggestion:not([hidden])');
    });
    empty.hidden = visibleItems().length > 0;
    list.classList.add('show');
  }

  function openPortrait(portrait) {
    if (frame.classList.contains('party-hidden')) frame.querySelector('[data-map-toggle="party"]').click();
    openPanel(portrait.querySelector('.map-portrait-toggle'));
  }

  function choose(item) {
    input.value = item.querySelector('.search-suggestion-label').textContent;
    list.classList.remove('show');
    input.blur();
    if (!ready) return;
    flyTo(parseFloat(item.dataset.locx), parseFloat(item.dataset.locy));
    if (item.dataset.character) {
      const portrait = frame.querySelector('.map-portrait[data-character="' + item.dataset.character + '"]');
      if (portrait) openPortrait(portrait);
    } else {
      const marker = frame.querySelector('.other-location-marker[data-location="' + item.dataset.location + '"]');
      setTarget(marker);
      openPanel(marker);
    }
  }

  function moveActive(step) {
    const visible = visibleItems();
    if (visible.length === 0) return;
    let index = visible.findIndex(function (item) { return item.classList.contains('active'); });
    visible.forEach(function (item) { item.classList.remove('active'); });
    index = index === -1 ? (step > 0 ? 0 : visible.length - 1) : (index + step + visible.length) % visible.length;
    visible[index].classList.add('active');
    visible[index].scrollIntoView({ block: 'nearest' });
  }

  input.addEventListener('input', filter);
  input.addEventListener('focus', filter);

  input.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      moveActive(e.key === 'ArrowDown' ? 1 : -1);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const item = list.querySelector('.search-suggestion.active') || visibleItems()[0];
      if (item) choose(item);
    } else if (e.key === 'Escape') {
      list.classList.remove('show');
    }
  });

  list.addEventListener('click', function (e) {
    const item = e.target.closest('.search-suggestion');
    if (item) choose(item);
  });

  document.addEventListener('click', function (e) {
    if (!search.contains(e.target)) list.classList.remove('show');
  });

  const routeToggle = frame.querySelector('[data-map-route-toggle]');
  const route = frame.querySelector('.map-route');
  const routeLine = frame.querySelector('.map-route-line');
  const routeSegment = routeLine.querySelector('line');
  const routeResult = route.querySelector('.map-route-result');

  function showRoute(open) {
    route.hidden = !open;
    routeToggle.classList.toggle('active', open);
    routeToggle.setAttribute('aria-expanded', open);
    if (open) return;
    routeLine.classList.remove('shown');
    routeResult.textContent = '';
  }

  function selectedPlace(select) {
    const option = select.selectedOptions[0];
    if (!option || !option.value) return null;
    return { id: option.value, x: parseFloat(option.dataset.locx), y: parseFloat(option.dataset.locy) };
  }

  function samePlace(from, to) {
    if (from.id === to.id) return true;
    return [from.id, to.id].includes('personnage') && from.x === to.x && from.y === to.y;
  }

  function hoursLabel(hours) {
    return hours + (hours > 1 ? ' heures' : ' heure');
  }

  function duration(hours) {
    if (hours < DAY_HOURS) return hoursLabel(hours);
    const rest = hours % DAY_HOURS;
    const days = Math.floor(hours / DAY_HOURS) + (rest > HALF_DAY_LIMIT_HOURS ? 1 : 0);
    const half = rest > 0 && rest <= HALF_DAY_LIMIT_HOURS;
    return days + (days > 1 ? ' jours' : ' jour') + (half ? ' et demi' : '');
  }

  function travelTime(walkHours) {
    const walk = Math.max(1, Math.round(walkHours));
    let total = walk;
    for (let i = 0; i < Math.ceil(walk / WALK_BLOCK_HOURS) - 1; i++) {
      total += REST_CYCLE_HOURS[i % REST_CYCLE_HOURS.length];
    }
    return duration(total) + ' de voyage';
  }

  function fitBetween(from, to) {
    const width = Math.abs(to.x - from.x) / 100 * mapW;
    const height = Math.abs(to.y - from.y) / 100 * mapH;
    const level = ZOOM_LEVELS.slice().reverse().find(function (candidate) {
      return width * candidate <= frame.clientWidth * ROUTE_MARGIN && height * candidate <= frame.clientHeight * ROUTE_MARGIN;
    });
    centerOn((from.x + to.x) / 2, (from.y + to.y) / 2, level === undefined ? MIN_SCALE : level);
    animate();
    render();
  }

  routeToggle.addEventListener('click', function () {
    showRoute(route.hidden);
  });

  route.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!ready) return;
    const from = selectedPlace(route.elements.from);
    const to = selectedPlace(route.elements.to);
    if (!from || !to || samePlace(from, to)) {
      routeLine.classList.remove('shown');
      routeResult.textContent = !from || !to ? 'Choisissez un départ et une arrivée.' : 'Choisissez deux lieux différents.';
      return;
    }
    const distance = Math.hypot((to.x - from.x) / 100 * mapW, (to.y - from.y) / 100 * mapH);
    routeSegment.setAttribute('x1', from.x + '%');
    routeSegment.setAttribute('y1', from.y + '%');
    routeSegment.setAttribute('x2', to.x + '%');
    routeSegment.setAttribute('y2', to.y + '%');
    routeLine.classList.add('shown');
    routeResult.textContent = travelTime(distance / HOUR_DISTANCE);
    fitBetween(from, to);
  });
})();
