import { useEffect, useRef, useState } from 'react';

export default function ActionsPanel({ frame, resetKey, children }) {
    const [open, setOpen] = useState(true);
    const [at, setAt] = useState(null);
    const panel = useRef(null);

    useEffect(() => {
        setOpen(true);
    }, [resetKey]);

    const drag = (event) => {
        if (event.button !== 0 || event.target.closest('button')) {
            return;
        }

        const box = panel.current.getBoundingClientRect();
        const scale = box.width / panel.current.offsetWidth || 1;
        const grabX = event.clientX - box.left;
        const grabY = event.clientY - box.top;

        const move = (moveEvent) => {
            const origin = frame.current.getBoundingClientRect();
            const x = (moveEvent.clientX - origin.left - grabX) / scale;
            const y = (moveEvent.clientY - origin.top - grabY) / scale;

            setAt({
                x: Math.min(Math.max(0, x), frame.current.offsetWidth - panel.current.offsetWidth),
                y: Math.min(Math.max(0, y), frame.current.offsetHeight - panel.current.offsetHeight),
            });
        };

        const stop = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', stop);
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', stop);
        event.preventDefault();
    };

    if (!open) {
        return (
            <button type="button" className="battle-actions-toggle" aria-expanded="false" aria-controls="battle-actions" onClick={() => setOpen(true)}>
                <i className="fa-solid fa-hand-fist" aria-hidden="true"></i>
                Actions
            </button>
        );
    }

    return (
        <section
            ref={panel}
            className={`battle-actions${at ? ' moved' : ''}`}
            id="battle-actions"
            aria-labelledby="battle-actions-title"
            style={at ? { left: `${at.x}px`, top: `${at.y}px` } : undefined}
        >
            <div className="battle-actions-head" title="Glisser pour déplacer, double-cliquer pour replacer" onPointerDown={drag} onDoubleClick={() => setAt(null)}>
                <h2 id="battle-actions-title">Actions</h2>
                <button type="button" className="battle-actions-close" title="Réduire" aria-label="Réduire les actions" aria-expanded="true" aria-controls="battle-actions" onClick={() => setOpen(false)}>
                    <i className="fa-solid fa-minus" aria-hidden="true"></i>
                </button>
            </div>
            {children}
        </section>
    );
}
