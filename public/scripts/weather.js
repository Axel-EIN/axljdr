const Weather = (function () {
  const MAX_RATIO = 2;
  const AREA_UNIT = 10000;
  const MAX_STEP = 0.05;
  const RAIN_SLANT = 0.18;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const between = Clouds.between;

  const KINDS = {
    rain: {
      density: 0.9,
      spawn: function (width, height) {
        return { x: between(0, width + height * RAIN_SLANT), y: between(0, height), speed: between(700, 1100), length: between(14, 28), alpha: between(0.35, 0.75) };
      },
      enter: function (drop) {
        drop.y = -drop.length;
      },
      move: function (drop, step) {
        drop.y += drop.speed * step;
        drop.x -= drop.speed * RAIN_SLANT * step;
      },
      out: function (drop, width, height) {
        return drop.y - drop.length > height;
      },
      draw: function (ctx, drop) {
        ctx.globalAlpha = drop.alpha;
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(drop.x, drop.y);
        ctx.lineTo(drop.x + drop.length * RAIN_SLANT, drop.y - drop.length);
        ctx.stroke();
      },
    },
    snow: {
      density: 0.5,
      spawn: function (width, height) {
        return { x: between(0, width), y: between(0, height), radius: between(1, 3), speed: between(25, 70), sway: between(10, 30), phase: between(0, Math.PI * 2), pace: between(0.5, 1.5), alpha: between(0.5, 0.95) };
      },
      enter: function (flake) {
        flake.y = -flake.radius * 2;
      },
      move: function (flake, step) {
        flake.y += flake.speed * step;
        flake.phase += flake.pace * step;
      },
      out: function (flake, width, height) {
        return flake.y - flake.radius > height;
      },
      draw: function (ctx, flake) {
        ctx.globalAlpha = flake.alpha;
        ctx.beginPath();
        ctx.arc(flake.x + Math.sin(flake.phase) * flake.sway, flake.y, flake.radius, 0, Math.PI * 2);
        ctx.fill();
      },
    },
    petals: {
      density: 0.2,
      spawn: function (width, height) {
        return { x: between(-width * 0.3, width), y: between(0, height), size: between(5, 9), speed: between(30, 60), drift: between(20, 60), angle: between(0, Math.PI * 2), spin: between(-2, 2), phase: between(0, Math.PI * 2), alpha: between(0.6, 0.95) };
      },
      enter: function (petal) {
        petal.y = -petal.size * 2;
      },
      move: function (petal, step) {
        petal.y += petal.speed * step;
        petal.x += petal.drift * step;
        petal.angle += petal.spin * step;
        petal.phase += step * 2;
      },
      out: function (petal, width, height) {
        return petal.y - petal.size > height || petal.x - petal.size > width;
      },
      draw: function (ctx, petal) {
        ctx.globalAlpha = petal.alpha;
        ctx.save();
        ctx.translate(petal.x, petal.y);
        ctx.rotate(petal.angle);
        ctx.scale(1, 0.4 + 0.6 * Math.abs(Math.sin(petal.phase)));
        ctx.beginPath();
        ctx.ellipse(0, 0, petal.size, petal.size * 0.55, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      },
    },
    embers: {
      density: 0.6,
      glow: 18,
      spawn: function (width, height) {
        return { x: between(0, width), y: between(0, height), radius: between(2, 4.5), speed: between(25, 75), sway: between(10, 30), phase: between(0, Math.PI * 2), pace: between(1, 3), alpha: between(0.7, 1) };
      },
      enter: function (ember, height) {
        ember.y = height + ember.radius;
      },
      move: function (ember, step) {
        ember.y -= ember.speed * step;
        ember.phase += ember.pace * step;
      },
      out: function (ember) {
        return ember.y + ember.radius < 0;
      },
      draw: function (ctx, ember) {
        ctx.globalAlpha = ember.alpha * (0.75 + 0.25 * Math.sin(ember.phase * 3));
        ctx.beginPath();
        ctx.arc(ember.x + Math.sin(ember.phase) * ember.sway, ember.y, ember.radius, 0, Math.PI * 2);
        ctx.fill();
      },
    },
    flames: {
      density: 2.2,
      composite: 'lighter',
      spawn: function (width, height) {
        const radius = between(height * 0.04, height * 0.1);
        return { x: between(-radius, width + radius), y: between(height * 0.75, height + radius), radius: radius, size: radius, speed: between(60, 150), sway: between(6, 20), phase: between(0, Math.PI * 2), pace: between(3, 7), shrink: between(1.1, 1.8), stretch: between(1.8, 2.8) };
      },
      enter: function (flame, height) {
        flame.y = height + flame.radius * 0.8;
      },
      move: function (flame, step) {
        flame.y -= flame.speed * step;
        flame.phase += flame.pace * step;
        flame.radius = Math.max(0, flame.radius * (1 - flame.shrink * step));
      },
      out: function (flame) {
        return flame.radius < flame.size * 0.2;
      },
      draw: function (ctx, flame) {
        const life = flame.radius / flame.size;
        ctx.save();
        ctx.translate(flame.x + Math.sin(flame.phase) * flame.sway * (1 - life), flame.y);
        ctx.scale(0.5, flame.stretch);
        const gradient = ctx.createRadialGradient(0, flame.radius * 0.25, 0, 0, 0, flame.radius);
        gradient.addColorStop(0, 'rgba(255, 236, 170, ' + 0.6 * life + ')');
        gradient.addColorStop(0.3, 'rgba(255, 150, 40, ' + 0.45 * life + ')');
        gradient.addColorStop(0.65, 'rgba(210, 50, 10, ' + 0.25 * life + ')');
        gradient.addColorStop(1, 'rgba(120, 10, 0, 0)');
        ctx.globalAlpha = 1;
        ctx.fillStyle = gradient;
        ctx.beginPath();
        ctx.arc(0, 0, flame.radius, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      },
    },
  };

  function start(canvas) {
    const kind = KINDS[canvas.dataset.weather];
    if (!kind) return { stop: function () {} };

    const controller = new AbortController();
    const ctx = canvas.getContext('2d');
    let width = 0;
    let height = 0;
    let particles = [];
    let frame = null;
    let last = 0;
    let color = '';

    function paint() {
      ctx.clearRect(0, 0, width, height);
      ctx.fillStyle = color;
      ctx.strokeStyle = color;
      ctx.shadowColor = color;
      ctx.shadowBlur = kind.glow || 0;
      ctx.globalCompositeOperation = kind.composite || 'source-over';
      particles.forEach(function (particle) { kind.draw(ctx, particle); });
      ctx.globalCompositeOperation = 'source-over';
      ctx.globalAlpha = 1;
    }

    function resize() {
      const ratio = Math.min(window.devicePixelRatio || 1, MAX_RATIO);
      width = canvas.clientWidth;
      height = canvas.clientHeight;
      canvas.width = Math.round(width * ratio);
      canvas.height = Math.round(height * ratio);
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      color = getComputedStyle(canvas).color;
      const count = Math.round(width * height / AREA_UNIT * kind.density);
      while (particles.length < count) particles.push(kind.spawn(width, height));
      particles = particles.slice(0, count);
      paint();
    }

    function tick(now) {
      const step = Math.min(MAX_STEP, Math.max(0, now - last) / 1000);
      last = now;
      particles.forEach(function (particle) {
        kind.move(particle, step);
        if (!kind.out(particle, width, height)) return;
        Object.assign(particle, kind.spawn(width, height));
        kind.enter(particle, height);
      });
      paint();
      frame = requestAnimationFrame(tick);
    }

    function play() {
      if (frame !== null || document.hidden || reducedMotion.matches) return;
      last = performance.now();
      frame = requestAnimationFrame(tick);
    }

    function pause() {
      cancelAnimationFrame(frame);
      frame = null;
    }

    const observer = new ResizeObserver(resize);
    observer.observe(canvas);

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        pause();
      } else {
        play();
      }
    }, { signal: controller.signal });

    reducedMotion.addEventListener('change', function () {
      pause();
      paint();
      play();
    }, { signal: controller.signal });

    play();

    return {
      stop: function () {
        pause();
        observer.disconnect();
        controller.abort();
      },
    };
  }

  return { start: start };
})();
