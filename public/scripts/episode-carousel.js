document.querySelectorAll('.level-stage').forEach(function (stage) {

    const SETTLE_DELAY = 120;

    const line = stage.closest('.episodes-line');
    const track = stage.querySelector('.level-track');
    const cards = Array.from(track.children);
    if (!cards.length) return;
    const arrows = stage.querySelectorAll('.level-arrow');
    const pips = Array.from(line.querySelectorAll('.level-pip'));
    const caption = line.querySelector('.level-caption');
    const number = caption.querySelector('.level-caption-number');
    const title = caption.querySelector('.level-caption-title');
    let selected = Math.max(0, cards.findIndex(function (card) { return card.classList.contains('current'); }));
    let frame = null;
    let drag = null;
    let dragged = false;

    function link(index) {
        return cards[index].querySelector('.level-link');
    }

    function go(index, behavior) {
        const bounded = Math.min(cards.length - 1, Math.max(0, index));
        const card = cards[bounded];
        track.scrollTo({ left: card.offsetLeft + card.offsetWidth / 2 - track.clientWidth / 2, behavior: behavior || 'auto' });
        return bounded;
    }

    function describe(index) {
        const card = cards[index];
        cards.forEach(function (item, i) { item.classList.toggle('selected', i === selected); });
        pips.forEach(function (pip, i) { pip.classList.toggle('selected', i === selected); });
        number.textContent = card.dataset.number;
        title.textContent = card.dataset.title;
        caption.classList.remove('changed');
        void caption.offsetWidth;
        caption.classList.add('changed');
        arrows.forEach(function (arrow) {
            arrow.disabled = arrow.dataset.direction < 0 ? selected === 0 : selected === cards.length - 1;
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
            card.style.setProperty('--distance', Math.min(3, Math.abs(offset)).toFixed(3));
            if (Math.abs(offset) < best) {
                best = Math.abs(offset);
                nearest = i;
            }
        });
        if (nearest !== selected) {
            selected = nearest;
            describe(selected);
        }
    }

    function schedule() {
        if (frame === null) frame = requestAnimationFrame(render);
    }

    arrows.forEach(function (arrow) {
        arrow.addEventListener('click', function () {
            link(go(selected + Number(arrow.dataset.direction))).focus({ preventScroll: true });
        });
    });

    track.addEventListener('click', function (event) {
        const card = event.target.closest('.level-card');
        if (!card) {
            dragged = false;
            return;
        }
        const index = cards.indexOf(card);
        if (dragged || index !== selected) {
            event.preventDefault();
            if (!dragged) go(index);
        }
        dragged = false;
    });

    track.addEventListener('keydown', function (event) {
        const step = { ArrowLeft: -1, ArrowRight: 1, Home: -cards.length, End: cards.length }[event.key];
        if (!step) return;
        event.preventDefault();
        link(go(selected + step)).focus({ preventScroll: true });
    });

    track.addEventListener('focusin', function (event) {
        const card = event.target.closest('.level-card');
        if (card && cards.indexOf(card) !== selected) go(cards.indexOf(card));
    });

    track.addEventListener('pointerdown', function (event) {
        if (event.pointerType !== 'mouse' || event.button !== 0) return;
        drag = { x: event.clientX, left: track.scrollLeft };
        dragged = false;
    });

    window.addEventListener('pointermove', function (event) {
        if (!drag) return;
        const delta = event.clientX - drag.x;
        if (!dragged && Math.abs(delta) > 6) {
            dragged = true;
            track.classList.add('dragging');
        }
        if (dragged) track.scrollLeft = drag.left - delta;
    });

    function release() {
        if (!drag) return;
        drag = null;
        if (dragged) {
            track.classList.remove('dragging');
            go(selected);
            setTimeout(function () { dragged = false; });
        }
    }

    window.addEventListener('pointerup', release);
    window.addEventListener('pointercancel', release);
    track.addEventListener('dragstart', function (event) { event.preventDefault(); });

    track.addEventListener('scroll', schedule, { passive: true });
    function settle() {
        if (drag) return;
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
    cards.forEach(function (card, i) {
        card.addEventListener('mouseenter', function () { describe(i); });
        card.addEventListener('mouseleave', function () { describe(selected); });
    });

    render();
    describe(selected);
    caption.classList.remove('changed');

});
