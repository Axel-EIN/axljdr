(function () {
  const banner = document.querySelector('.banner-scene');
  if (!banner) return;

  const QUOTE_INTERVAL = 12000;
  const QUOTE_SWAP_DELAY = 1800;
  const QUOTE_AFTER_RISE = 600;
  const QUOTE_RISE_MARGIN = 1500;
  const QUOTE_START_DELAY = 1000;
  const PETALS_FIRST_DELAY = 2600;
  const PETALS_RETRY_DELAY = 1000;
  const PETALS_PAUSE_MIN = 5000;
  const PETALS_PAUSE_MAX = 12000;

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const title = banner.querySelector('.heading-category');
  const quoteBox = banner.querySelector('.banner-quotes');
  const quotes = quoteBox ? quoteBox.querySelectorAll('.banner-quote') : [];
  let titleText = title;
  let index = 0;
  let wordIndex = 0;

  function splitLetters(node) {
    Array.from(node.childNodes).forEach(function (child) {
      if (child.nodeType === Node.ELEMENT_NODE) {
        splitLetters(child);
        return;
      }
      if (child.nodeType !== Node.TEXT_NODE || !child.textContent.trim()) return;
      const fragment = document.createDocumentFragment();
      child.textContent.split(/(\s+)/).forEach(function (part) {
        if (!part) return;
        if (/^\s+$/.test(part)) {
          fragment.append(part);
          return;
        }
        const word = document.createElement('span');
        word.className = 'ink-word';
        word.style.setProperty('--w', wordIndex++);
        Array.from(part).forEach(function (letter) {
          const span = document.createElement('span');
          span.className = index % 3 === 1 ? 'ink-letter stroke-tb' : 'ink-letter';
          span.style.setProperty('--i', index++);
          span.textContent = letter;
          word.append(span);
        });
        fragment.append(word);
      });
      child.replaceWith(fragment);
    });
  }

  if (title && !reducedMotion) {
    const letters = document.createElement('span');
    letters.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span');
    label.className = 'sr-only';
    label.textContent = title.textContent.replace(/\s+/g, ' ').trim();
    letters.append(...title.childNodes);
    splitLetters(letters);
    title.append(letters, label);
    titleText = letters;
    banner.style.setProperty('--letters', Math.max(0, index - 1));
    banner.style.setProperty('--words', Math.max(0, wordIndex - 1));
  }
  banner.classList.remove('ink-pending');

  function alignQuotes() {
    const walker = document.createTreeWalker(titleText, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        return node.textContent.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
      },
    });
    let last = null;
    while (walker.nextNode()) last = walker.currentNode;
    if (!last) return;
    const range = document.createRange();
    range.setStart(last, 0);
    range.setEnd(last, last.textContent.trimEnd().length);
    const lines = range.getClientRects();
    if (!lines.length) return;
    const end = lines[lines.length - 1].right;
    const container = quoteBox.parentElement.getBoundingClientRect();
    quoteBox.style.setProperty('--title-end', container.right - end + 'px');
    quoteBox.style.setProperty('--quote-top', lines[lines.length - 1].bottom - container.top + 10 + 'px');
  }

  if (title && quotes.length) {
    let current = Math.floor(Math.random() * quotes.length);
    let started = false;

    function show() {
      alignQuotes();
      quotes[current].classList.add('active');
    }

    function start() {
      if (started) return;
      started = true;
      show();
      if (reducedMotion) return;
      setInterval(function () {
        quotes[current].classList.remove('active');
        current = (current + 1) % quotes.length;
        setTimeout(show, QUOTE_SWAP_DELAY);
      }, QUOTE_INTERVAL);
    }

    document.fonts.ready.then(alignQuotes);
    window.addEventListener('resize', alignQuotes);
    const upLabel = banner.querySelector('.banner-up');
    const rise = upLabel && upLabel.getAnimations()[0];
    if (rise) {
      rise.finished.then(function () { setTimeout(start, QUOTE_AFTER_RISE); }, start);
      setTimeout(start, rise.effect.getComputedTiming().endTime + QUOTE_RISE_MARGIN);
    } else {
      setTimeout(start, reducedMotion ? 0 : QUOTE_START_DELAY);
    }
  }

  if (reducedMotion) return;

  const petals = banner.querySelector('.banner-petals');
  if (!petals) return;

  function random(min, max) {
    return min + Math.random() * (max - min);
  }

  function lerp(a, b, t) {
    return a + (b - a) * t;
  }

  function tint(crimson, vivid) {
    const roll = Math.random();
    return roll < crimson ? ' crimson' : roll < crimson + vivid ? ' vivid' : '';
  }

  function fly(petal) {
    const element = document.createElement('span');
    element.className = 'banner-petal' + petal.tint + (petal.blur ? ' blurred' : '');
    element.style.setProperty('--size', petal.size + 'px');
    if (petal.blur) element.style.setProperty('--blur', petal.blur + 'px');
    petals.append(element);

    const width = petals.clientWidth;
    const flutterPhase = random(0, Math.PI * 2);
    const frames = [];
    const steps = 60;
    for (let i = 0; i <= steps; i++) {
      const t = i / steps;
      const point = petal.path(t);
      const x = petal.mirror ? width - point.x - petal.size : point.x;
      const flip = Math.cos(t * petal.flutter * Math.PI * 2 + flutterPhase);
      const scaleY = Math.sign(flip || 1) * Math.max(0.15, Math.abs(flip));
      const angle = (petal.mirror ? -1 : 1) * petal.spin * t;
      const fade = Math.min(1, t / 0.06, (1 - t) / 0.08);
      frames.push({
        offset: t,
        opacity: petal.opacity * Math.max(0, fade),
        transform: 'translate(' + x.toFixed(1) + 'px, ' + point.y.toFixed(1) + 'px) rotate(' + angle.toFixed(1) + 'deg) scaleY(' + scaleY.toFixed(2) + ')',
      });
    }

    const animation = element.animate(frames, { duration: petal.duration, delay: petal.delay, easing: 'linear', fill: 'both' });
    animation.onfinish = function () { element.remove(); };
    return petal.delay + petal.duration;
  }

  function breeze() {
    const width = petals.clientWidth;
    const height = petals.clientHeight;
    const mirror = Math.random() < 0.3;
    const slope = random(0.1, 0.4);
    const count = Math.round(random(4, 10));
    let length = 0;
    for (let i = 0; i < count; i++) {
      const size = Math.random() < 0.25 ? random(15, 21) : random(8, 14);
      const startY = random(-0.1, 0.6) * height;
      const sway = random(12, 32);
      const waves = random(1.5, 3);
      const phase = random(0, Math.PI * 2);
      const drop = (slope + random(-0.08, 0.08)) * height;
      length = Math.max(length, fly({
        size,
        tint: tint(0.1, 0.25),
        opacity: random(0.75, 0.95),
        duration: random(9000, 14000) * (size > 15 ? 0.85 : 1),
        delay: random(0, 6500),
        mirror,
        spin: random(180, 540),
        flutter: random(2, 4),
        path: function (t) {
          return {
            x: lerp(-0.06 * width, 1.06 * width, t) + Math.sin(t * Math.PI * waves * 0.5 + phase) * sway * 0.6,
            y: startY + drop * t + Math.sin(t * Math.PI * 2 * waves + phase) * sway,
          };
        },
      }));
    }
    return length;
  }

  function storm() {
    const width = petals.clientWidth;
    const height = petals.clientHeight;
    const mirror = Math.random() < 0.3;
    const count = Math.round(random(85, 120) * Math.min(1, width / 992));
    const peak = random(1800, 3200);
    let length = 0;
    for (let i = 0; i < count; i++) {
      const depth = Math.random();
      const near = depth < 0.18;
      const far = depth > 0.7;
      const size = near ? random(22, 34) : far ? random(5, 8) : random(9, 17);
      const startX = random(-0.15, 0.75) * width;
      const startY = random(-0.35, 0.2) * height;
      const reach = random(0.45, 0.8);
      const fall = random(0.9, 1.35) * height;
      const sway = near ? random(20, 45) : random(8, 22);
      const waves = random(1, 2.5);
      const phase = random(0, Math.PI * 2);
      const delay = Math.max(0, peak + (Math.random() + Math.random() + Math.random() - 1.5) * 2200);
      length = Math.max(length, fly({
        size,
        tint: tint(0.25, 0.35),
        blur: near ? random(1.5, 3) : far ? 0.6 : 0,
        opacity: near ? random(0.8, 0.95) : far ? random(0.4, 0.6) : random(0.7, 0.95),
        duration: near ? random(2400, 3600) : far ? random(5500, 7500) : random(3600, 5500),
        delay,
        mirror,
        spin: random(360, 900),
        flutter: random(3, 6),
        path: function (t) {
          return {
            x: startX + reach * width * t + Math.sin(t * Math.PI * 2 * waves + phase) * sway * 0.5,
            y: startY + fall * t + Math.sin(t * Math.PI * 2 * waves + phase + 1) * sway,
          };
        },
      }));
    }
    return length;
  }

  function loop() {
    const width = petals.clientWidth;
    const height = petals.clientHeight;
    const count = Math.round(random(8, 15));
    const loopRadius = random(0.1, 0.15) * height;
    const loopShift = random(-0.08, 0.08) * width;
    let length = 0;
    for (let i = 0; i < count; i++) {
      const dx = loopShift + random(-0.03, 0.03) * width;
      const dy = random(-0.04, 0.04) * height;
      const radius = loopRadius * random(0.92, 1.08);
      const centerX = 0.66 * width + dx;
      const centerY = 0.66 * height + dy - radius;
      const start = { x: -0.06 * width + dx, y: -0.12 * height + dy };
      const end = { x: 1.12 * width + dx, y: 1.08 * height + dy };
      const bottom = { x: centerX, y: centerY + radius };
      length = Math.max(length, fly({
        size: Math.random() < 0.3 ? random(16, 24) : random(8, 15),
        tint: tint(0.15, 0.25),
        opacity: 0.95,
        duration: random(7000, 9500),
        delay: random(0, 2200),
        mirror: false,
        spin: random(-720, 720),
        flutter: random(2, 4),
        path: function (t) {
          if (t < 0.4) {
            const k = t / 0.4;
            return { x: lerp(start.x, bottom.x, k), y: lerp(start.y, bottom.y, k) };
          }
          if (t < 0.76) {
            const angle = ((t - 0.4) / 0.36) * Math.PI * 2;
            return { x: centerX + radius * Math.sin(angle), y: centerY + radius * Math.cos(angle) };
          }
          const k = (t - 0.76) / 0.24;
          return { x: lerp(bottom.x, end.x, k), y: lerp(bottom.y, end.y, k) };
        },
      }));
    }
    return length;
  }

  const scenes = [
    { play: breeze, weight: 0.45 },
    { play: storm, weight: 0.25 },
    { play: loop, weight: 0.3 },
  ];
  let previous = scenes[0];

  function choose() {
    const options = scenes.filter(function (scene) { return scene !== previous; });
    const total = options.reduce(function (sum, scene) { return sum + scene.weight; }, 0);
    let roll = Math.random() * total;
    for (const scene of options) {
      roll -= scene.weight;
      if (roll <= 0) return scene;
    }
    return options[options.length - 1];
  }

  function play(scene) {
    if (document.hidden || petals.childElementCount) {
      setTimeout(function () { play(scene); }, PETALS_RETRY_DELAY);
      return;
    }
    previous = scene;
    const length = scene.play();
    setTimeout(function () { play(choose()); }, length + random(PETALS_PAUSE_MIN, PETALS_PAUSE_MAX));
  }

  setTimeout(function () { play(scenes[0]); }, PETALS_FIRST_DELAY);
})();
