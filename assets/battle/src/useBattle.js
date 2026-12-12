import { useCallback, useEffect, useRef, useState } from 'react';
import { DELAYS, describe, effectOf } from './format.js';

const POLL_INTERVAL = 1000;
const NOT_FOUND = 404;
const LOG_SIZE = 150;

function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

function changeCombatant(state, id, change) {
    return {
        ...state,
        combatants: state.combatants.map((combatant) => (combatant.id === id ? { ...combatant, ...change(combatant) } : combatant)),
    };
}

function applyEvent(state, event) {
    const p = event.payload;

    switch (event.type) {
        case 'damage-dealt':
        case 'wounds-adjusted':
            return changeCombatant(state, (p.target ?? p.combatant).id, (combatant) => ({
                wounds: p.wounds,
                woundLevel: p.woundLevel ?? { ...combatant.woundLevel, label: p.level },
            }));
        case 'void-adjusted':
            return changeCombatant(state, p.combatant.id, (combatant) => ({
                voidSpent: combatant.void - p.left,
            }));
        case 'knocked-out':
            return changeCombatant(state, p.combatant.id, () => ({ out: true }));
        default:
            return state;
    }
}

export function useBattle(initialState, api) {
    const [state, setState] = useState(initialState);
    const [log, setLog] = useState([]);
    const [effect, setEffect] = useState({});
    const [busy, setBusy] = useState(false);
    const [deleted, setDeleted] = useState(false);
    const lastId = useRef(initialState.lastEventId);
    const queue = useRef([]);
    const playing = useRef(false);
    const polling = useRef(false);

    const refresh = useCallback(() => api.state().then(setState).catch(() => {}), [api]);

    const play = useCallback(async () => {
        if (playing.current) {
            return;
        }

        playing.current = true;
        setBusy(true);

        do {
            while (queue.current.length > 0) {
                const event = queue.current.shift();
                const line = { id: event.id, ...describe(event) };

                setLog((lines) => (event.type === 'reset' ? [line] : [line, ...lines].slice(0, LOG_SIZE)));
                setState((current) => applyEvent(current, event));
                setEffect({ ...effectOf(event), id: event.id });

                if (event.type === 'turn-started' || event.type === 'round-started') {
                    await refresh();
                }

                await wait(DELAYS[event.type] ?? 600);
            }

            setEffect({});
            await refresh();
        } while (queue.current.length > 0);

        playing.current = false;
        setBusy(false);
    }, [refresh]);

    const poll = useCallback(() => {
        if (polling.current || document.hidden) {
            return Promise.resolve();
        }

        polling.current = true;

        return api.events(lastId.current)
            .then(({ events }) => {
                if (events.length > 0) {
                    lastId.current = events[events.length - 1].id;
                    queue.current.push(...events);
                    play();
                }
            })
            .catch((error) => {
                if (error.status === NOT_FOUND) {
                    setDeleted(true);
                }
            })
            .finally(() => {
                polling.current = false;
            });
    }, [api, play]);

    useEffect(() => {
        refresh();
        api.events(0)
            .then(({ events }) => {
                const history = events.filter((event) => event.id <= initialState.lastEventId);
                const start = history.map((event) => event.type).lastIndexOf('reset');

                setLog(history.slice(Math.max(0, start)).map((event) => ({ id: event.id, ...describe(event) })).reverse().slice(0, LOG_SIZE));
            })
            .catch(() => {});

    }, []);

    useEffect(() => {
        if (deleted) {
            return undefined;
        }

        const timer = setInterval(poll, POLL_INTERVAL);

        return () => clearInterval(timer);
    }, [deleted, poll]);

    return { state, log, effect, busy, poll, deleted };
}
