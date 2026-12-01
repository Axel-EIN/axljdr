document.querySelectorAll('.level-stage').forEach(function (stage) {

    const SETTLE_DELAY = 120;

    const line = stage.closest('.episodes-line');
    const track = stage.querySelector('.level-track');
    const cards = Array.from(track.children);
    if (!cards.length) return;
    const pictures = cards.map(function (card) { return card.querySelector('.level-picture'); });
    const arrows = stage.querySelectorAll('.level-arrow');
    const pips = Array.from(line.querySelectorAll('.pip'));
    const caption = line.querySelector('.level-caption');
    const number = caption.querySelector('.level-caption-number');
    const title = caption.querySelector('.level-caption-title');
    let selected = Math.max(0, cards.findIndex(function (card) { return card.classList.contains('current'); }));
    let frame = null;

    function go(index, behavior) {
        const bounded = Math.min(cards.length - 1, Math.max(0, index));
        const card = cards[bounded];
        track.scrollTo({ left: card.offsetLeft + card.offsetWidth / 2 - track.clientWidth / 2, behavior: behavior || 'auto' });
        return bounded;
    }

    function describe() {
        const card = cards[selected];
        cards.forEach(function (item, i) { item.classList.toggle('selected', i === selected); });
        pips.forEach(function (pip, i) { pip.classList.toggle('active', i === selected); });
        toggleArrows(selected);
        pictures.forEach(function (picture, i) { if (picture.href) picture.tabIndex = i === selected ? 0 : -1; });
        if (pictures.includes(document.activeElement) && document.activeElement !== pictures[selected]) {
            const target = pictures[selected].href ? pictures[selected] : stage.querySelector('.level-arrow:not(:disabled)');
            if (target) target.focus({ preventScroll: true });
        }
        if (number.textContent === card.dataset.number && title.textContent === card.dataset.title) return;
        number.textContent = card.dataset.number;
        title.textContent = card.dataset.title;
        caption.classList.remove('changed');
        void caption.offsetWidth;
        caption.classList.add('changed');
    }

    function toggleArrows(index) {
        arrows.forEach(function (arrow) {
            arrow.disabled = arrow.dataset.direction < 0 ? index === 0 : index === cards.length - 1;
        });
    }

    function render() {
        frame = null;
        const middle = track.scrollLeft + track.clientWidth / 2;
        const step = cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : 1;
        let nearest = selected;
        let best = Infinity;
        cards.forEach(function (card, i) {
            const offset = (card.offsetLeft + card.offsetWidth / 2 - middle) / step;
            card.style.setProperty('--offset', Math.max(-3, Math.min(3, offset)).toFixed(3));
            card.style.setProperty('--tilt', Math.max(-1, Math.min(1, offset)).toFixed(3));
            card.style.setProperty('--pull', (Math.sign(offset) * Math.min(2, Math.max(0, Math.abs(offset) - 1))).toFixed(3));
            card.style.setProperty('--distance', Math.min(3, Math.abs(offset)).toFixed(3));
            if (Math.abs(offset) < best) {
                best = Math.abs(offset);
                nearest = i;
            }
        });
        if (nearest !== selected) {
            selected = nearest;
            describe();
        }
    }

    function schedule() {
        if (frame === null) frame = requestAnimationFrame(render);
    }

    function move(step) {
        const focused = stage.contains(document.activeElement);
        const index = go(selected + step);
        toggleArrows(index);
        if (focused && (document.activeElement.disabled || !stage.contains(document.activeElement))) {
            const arrow = Array.from(arrows).find(function (item) { return !item.disabled; });
            if (arrow) arrow.focus();
        }
    }

    arrows.forEach(function (arrow) {
        arrow.addEventListener('click', function () { move(Number(arrow.dataset.direction)); });
    });

    stage.addEventListener('keydown', function (event) {
        const step = { ArrowLeft: -1, ArrowRight: 1, Home: -cards.length, End: cards.length }[event.key];
        if (!step) return;
        event.preventDefault();
        move(step);
    });

    track.addEventListener('scroll', schedule, { passive: true });
    function settle() {
        render();
        go(selected);
    }

    if ('onscrollend' in window) {
        track.addEventListener('scrollend', settle);
    } else {
        let settleTimer = null;
        track.addEventListener('scroll', function () {
            clearTimeout(settleTimer);
            settleTimer = setTimeout(settle, SETTLE_DELAY);
        }, { passive: true });
    }
    new ResizeObserver(function () {
        go(selected);
        schedule();
    }).observe(track);
    go(selected, 'instant');
    render();
    describe();
    caption.classList.remove('changed');

});
