document.querySelectorAll('[data-marker-picker]').forEach(function (stage) {
    const form = stage.closest('form');
    const picture = stage.querySelector('.plan-stage-picture');
    const dot = stage.querySelector('[data-marker-dot]');
    const dotLabel = dot.querySelector('.plan-marker-label');
    const fieldX = form.querySelector('[name$="[x]"]');
    const fieldY = form.querySelector('[name$="[y]"]');
    const fieldPlan = form.querySelector('[name$="[plan]"]');
    const fieldLabel = form.querySelector('[name$="[label]"]');

    function place(x, y) {
        if (Number.isNaN(x) || Number.isNaN(y)) return;
        dot.hidden = false;
        dot.style.setProperty('--x', x + '%');
        dot.style.setProperty('--y', y + '%');
    }

    picture.addEventListener('click', function (event) {
        const box = picture.getBoundingClientRect();
        const x = Math.min(100, Math.max(0, (event.clientX - box.left) / box.width * 100)).toFixed(2);
        const y = Math.min(100, Math.max(0, (event.clientY - box.top) / box.height * 100)).toFixed(2);
        fieldX.value = x;
        fieldY.value = y;
        place(x, y);
    });

    [fieldX, fieldY].forEach(function (field) {
        field.addEventListener('input', function () {
            place(parseFloat(fieldX.value.replace(',', '.')), parseFloat(fieldY.value.replace(',', '.')));
        });
    });

    fieldLabel.addEventListener('input', function () {
        dotLabel.textContent = fieldLabel.value || '•';
    });

    fieldPlan.addEventListener('change', function () {
        const source = stage.dataset['plan' + fieldPlan.value.charAt(0).toUpperCase() + fieldPlan.value.slice(1)];
        if (source) picture.src = source;
    });
});
