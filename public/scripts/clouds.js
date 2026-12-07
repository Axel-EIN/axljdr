const Clouds = (function () {
  const CLOUD_GROUPS = [
    { count: 32, size: [0.7, 1.3], alpha: [0.3, 0.85] },
    { count: 20, size: [0.4, 0.7], alpha: [0.15, 0.5] },
    { count: 12, size: [0.8, 1.3], alpha: [0.85, 1] },
  ];
  const CLOUD_WIDTH = 600;
  const CLOUD_HEIGHT = 240;
  const CLOUD_BLUR = 3;
  const CLOUD_SHADOW_BLUR = 10;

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

  function fill(container, top, density) {
    const style = getComputedStyle(container);
    CLOUD_GROUPS.forEach(function (group) {
      for (let i = 0; i < Math.round(group.count * (density || 1)); i++) {
        const cloud = cloudSprite(style);
        const duration = between(300, 480);
        cloud.className = 'cloud';
        cloud.style.setProperty('--y', top() + '%');
        cloud.style.setProperty('--size', between(group.size[0], group.size[1]));
        cloud.style.setProperty('--alpha', between(group.alpha[0], group.alpha[1]));
        cloud.style.setProperty('--duration', duration + 's');
        cloud.style.setProperty('--delay', -between(0, duration) + 's');
        container.appendChild(cloud);
      }
    });
  }

  function fog(canvas, points, width, height) {
    const ctx = canvas.getContext('2d');
    canvas.width = width;
    canvas.height = height;

    ctx.fillStyle = tone(getComputedStyle(canvas), '--fog-color', 1);
    ctx.fillRect(0, 0, width, height);
    ctx.globalCompositeOperation = 'destination-out';
    points.forEach(function (point) {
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

  return { between: between, tone: tone, blob: blob, fill: fill, fog: fog };
})();
