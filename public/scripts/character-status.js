(function () {
  document.querySelectorAll('[data-status-hp]').forEach(function (bar) {
    const key = 'status.hp.' + bar.dataset.statusHp;
    const segments = Array.from(bar.children);
    const filled = segments.filter(function (segment) { return segment.classList.contains('filled'); }).length;
    let seen = null;

    try {
      seen = localStorage.getItem(key);
      localStorage.setItem(key, filled);
    } catch (error) {
      return;
    }

    const previous = parseInt(seen, 10);
    if (isNaN(previous) || previous <= filled) return;

    segments.slice(segments.length - previous, segments.length - filled).forEach(function (segment, index) {
      segment.classList.add('lost');
      segment.style.setProperty('--lost', index);
    });
  });
})();
