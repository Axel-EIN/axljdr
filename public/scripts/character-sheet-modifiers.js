window.SheetModifiers = function (cfg, sheet, onChange) {
  const SETTERS = {
    initiative: value => { cfg.initiativeModifier = parseInt(value, 10) || 0; },
    tn: value => { cfg.tnModifier = parseInt(value, 10) || 0; },
    reduction: value => { cfg.reductionModifier = parseInt(value, 10) || 0; },
    attack: value => {
      [cfg.attackRolledMod, cfg.attackKeptMod] = diceModifierParts(value);
      cfg.attackModifierStr = value || null;
    },
    dmg: value => {
      [cfg.damageRolledMod, cfg.damageKeptMod] = diceModifierParts(value);
      cfg.damageModifierStr = value || null;
    },
  };
  const baselines = new Map();

  function diceModifierParts(value) {
    return value ? value.split('g').map(part => parseInt(part, 10) || 0) : [0, 0];
  }

  function readStat(mod) {
    const textNode = document.querySelector(`[data-stat="${mod.dataset.statText}"]`);
    const scoreNode = document.querySelector(`[data-stat="${mod.dataset.statScore}"]`);
    return {
      text: textNode ? textNode.textContent.trim() : '',
      score: scoreNode ? parseFloat(scoreNode.textContent) || 0 : 0,
      shown: !!textNode && !textNode.closest('.d-none'),
    };
  }

  function refreshPreviews() {
    baselines.forEach((before, mod) => {
      const preview = mod.querySelector('.stat-mod-preview');
      const after = readStat(mod);
      preview.hidden = !after.shown || after.text === before.text;
      preview.textContent = `${before.text} → ${after.text}`;
      preview.classList.toggle('up', after.score > before.score);
      preview.classList.toggle('down', after.score < before.score);
    });
  }

  function refreshField(mod) {
    const input = mod.querySelector('input');
    const value = parseInt(input.value, 10) || 0;
    mod.querySelectorAll('[data-mod-step]').forEach(button => {
      const step = parseInt(button.dataset.modStep, 10);
      button.disabled = step < 0 ? value <= Number(input.min) : value >= Number(input.max);
    });
    if (input.checkValidity()) {
      input.classList.remove('is-invalid');
      SETTERS[mod.dataset.mod](input.value.trim());
    }
  }

  function bind() {
    document.querySelectorAll('.stat-mod').forEach(mod => {
      const input = mod.querySelector('input');
      input.addEventListener('input', () => {
        refreshField(mod);
        onChange();
      });
      input.addEventListener('change', () => input.classList.toggle('is-invalid', !input.checkValidity()));
      mod.querySelectorAll('[data-mod-step]').forEach(button => {
        button.addEventListener('click', () => {
          const next = (parseInt(input.value, 10) || 0) + parseInt(button.dataset.modStep, 10);
          input.value = Math.max(Number(input.min), Math.min(Number(input.max), next));
          input.dispatchEvent(new Event('input'));
        });
      });
      refreshField(mod);
    });
  }

  function snapshot() {
    document.querySelectorAll('.stat-mod').forEach(mod => baselines.set(mod, readStat(mod)));
    refreshPreviews();
  }

  function firstInvalidField() {
    const invalid = [...sheet.querySelectorAll('input, textarea')].filter(field => !field.checkValidity());
    invalid.forEach(field => field.classList.add('is-invalid'));
    return invalid[0] || null;
  }

  return { bind, snapshot, refreshPreviews, firstInvalidField };
};
