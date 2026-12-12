(function () {
  const DICE = /^(\d+)g(\d+)$/;
  const DICE_STEP = /^(-?)(\d+)g(\d+)$/;

  function shiftDice(value, step) {
    const current = DICE.exec(value.trim());
    const delta = DICE_STEP.exec(step);
    const sign = delta[1] ? -1 : 1;
    const rolled = Math.max(1, (current ? Number(current[1]) : 0) + sign * Number(delta[2]));
    const kept = Math.min(rolled, Math.max(1, (current ? Number(current[2]) : 0) + sign * Number(delta[3])));
    return rolled + 'g' + kept;
  }

  function shiftNumber(value, step) {
    const number = parseInt(value, 10);
    return String(Math.max(0, (Number.isNaN(number) ? 0 : number) + parseInt(step, 10)));
  }

  function showHp(input) {
    const hp = input.closest('.quick-stat').querySelector('[data-quick-hp]');
    const table = JSON.parse(input.closest('[data-hp-table]').dataset.hpTable);
    const terre = /^\d+$/.test(input.value.trim()) ? Number(input.value) : null;
    hp.textContent = (terre !== null && table[terre] !== undefined ? table[terre] : '—') + ' PV';
  }

  document.addEventListener('click', function (e) {
    const button = e.target.closest('.quick-stat-step');
    if (!button) return;
    const input = button.closest('.quick-stat').querySelector('[data-quick-stat]');
    input.value = input.hasAttribute('data-dice') ? shiftDice(input.value, button.dataset.step) : shiftNumber(input.value, button.dataset.step);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  document.addEventListener('input', function (e) {
    if (e.target.matches('[data-quick-stat="terre"]')) showHp(e.target);
  });
})();
