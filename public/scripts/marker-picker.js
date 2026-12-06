function bindMarkerPicker(stage, form, dot) {
    const fields = Array.from(form.elements);
    const field = function (name) {
        return fields.find(function (element) { return element.name.endsWith('[' + name + ']'); });
    };
    const picture = stage.querySelector('.plan-stage-picture');
    const dotLabel = dot.querySelector('.plan-marker-label');
    const fieldX = field(dot.dataset.fieldX || stage.dataset.fieldX || 'x');
    const fieldY = field(dot.dataset.fieldY || stage.dataset.fieldY || 'y');
    const fieldLabel = field('label');
    const colors = fields.filter(function (element) { return element.name.endsWith('[color]'); });

    function number(input) {
        return parseFloat(input.value.replace(',', '.'));
    }

    function within(input, value) {
        const min = input.min === '' ? 0 : parseFloat(input.min);
        const max = input.max === '' ? 100 : parseFloat(input.max);
        return Math.min(max, Math.max(min, value)).toFixed(2);
    }

    function sync() {
        const x = number(fieldX);
        const y = number(fieldY);
        dot.hidden = Number.isNaN(x) || Number.isNaN(y);
        if (!dot.hidden) {
            dot.style.setProperty('--x', x + '%');
            dot.style.setProperty('--y', y + '%');
        }
        if (fieldLabel) dotLabel.textContent = fieldLabel.value || '•';
        const checked = colors.find(function (radio) { return radio.checked; });
        if (checked) dot.className = dot.className.replace(/\btint-\S+/, 'tint-' + checked.value);
    }

    fields.forEach(function (element) {
        element.addEventListener('input', sync);
        element.addEventListener('change', sync);
    });

    return {
        sync: sync,
        pick: function (event) {
            const box = picture.getBoundingClientRect();
            fieldX.value = within(fieldX, (event.clientX - box.left) / box.width * 100);
            fieldY.value = within(fieldY, (event.clientY - box.top) / box.height * 100);
            sync();
        },
    };
}

document.querySelectorAll('[data-marker-picker]').forEach(function (stage) {
    stage.querySelectorAll('[data-marker-dot]').forEach(function (dot) {
        dot.markerPicker = bindMarkerPicker(stage, stage.closest('form'), dot);
        stage.markerPicker = stage.markerPicker || dot.markerPicker;
    });

    stage.querySelector('.plan-stage-picture').addEventListener('click', function (event) {
        if (!stage.classList.contains('picker') || !stage.markerPicker) return;
        event.preventDefault();
        stage.markerPicker.pick(event);
    });
});

document.querySelectorAll('[data-picker-dot]').forEach(function (radio) {
    function select() {
        const dot = document.getElementById(radio.dataset.pickerDot);
        if (radio.checked) dot.closest('[data-marker-picker]').markerPicker = dot.markerPicker;
    }

    radio.addEventListener('change', select);
    select();
});

document.querySelectorAll('[data-marker-panel]').forEach(function (panel) {
    const stage = document.getElementById(panel.dataset.stage);
    const form = document.getElementById(panel.dataset.form);
    const picker = bindMarkerPicker(stage, form, document.getElementById(panel.dataset.dot));
    const toggle = document.querySelector('[aria-controls="' + panel.id + '"]');
    const banner = document.getElementById(stage.id + '-mode');

    function close() {
        form.reset();
        picker.sync();
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        stage.classList.remove('picker');
        banner.hidden = true;
        stage.markerPicker = null;
        stage.markerPanel = null;
    }

    function open() {
        if (stage.markerPanel) stage.markerPanel.close();
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        stage.classList.add('picker');
        banner.querySelector('[data-plan-mode-text]').textContent = panel.dataset.hint;
        banner.hidden = false;
        stage.markerPicker = picker;
        stage.markerPanel = { close: close };
    }

    toggle.addEventListener('click', function () {
        if (panel.hidden) open(); else close();
    });

    panel.querySelector('[data-marker-panel-cancel]').addEventListener('click', close);
});
