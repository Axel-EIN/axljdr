import { useEffect, useMemo, useRef, useState } from 'react';
import { createApi } from './api.js';
import { useBattle } from './useBattle.js';
import Cartouche from './components/Cartouche.jsx';
import TurnForm from './components/TurnForm.jsx';
import InitiativeForm from './components/InitiativeForm.jsx';
import StancePhase from './components/StancePhase.jsx';
import QuickTurn from './components/QuickTurn.jsx';
import GmBar from './components/GmBar.jsx';
import Journal from './components/Journal.jsx';
import Victory from './components/Victory.jsx';
import ActionsPanel from './components/ActionsPanel.jsx';

const VERSUS_DURATION = 20000;

function stepTitle(battle) {
    if (battle.status === 'finished') {
        return 'Fin du combat';
    }

    if (battle.status === 'waiting') {
        return 'Combat en attente';
    }

    const step = battle.round === 0
        ? `Début du combat · ${battle.phase === 'initiative' ? 'Initiative' : 'Postures'}`
        : `Round ${battle.round} · Tours`;

    return battle.status === 'paused' ? `${step} (en pause)` : step;
}

function waitingText(battle, current) {
    switch (battle.status) {
        case 'waiting': return "Le combat n'a pas encore commencé.";
        case 'paused': return 'Le combat est en pause.';
        case 'finished': return 'Le combat est terminé.';
        default:
            if (current) {
                return `Au tour de ${current.name}.`;
            }

            return battle.phase === 'stances' ? 'Choix des postures.' : 'En attente des jets d\'initiative.';
    }
}

export default function BattleApp({ initialState, baseUrl, csrf, deadMark, view, embedded }) {
    const api = useMemo(() => createApi(baseUrl, csrf, view), [baseUrl, csrf, view]);
    const element = useRef(null);
    const status = useRef(initialState.battle.status);
    const { state, log, effect, busy, poll, deleted } = useBattle(initialState, api);
    const [error, setError] = useState(null);
    const [takeOver, setTakeOver] = useState(false);
    const [hidden, setHidden] = useState(false);
    const [journalOpen, setJournalOpen] = useState(false);
    const [versus, setVersus] = useState(true);

    const { battle, combatants, viewer, currentId, stances } = state;
    const current = combatants.find((combatant) => combatant.id === currentId) || null;
    const order = new Map(battle.round > 0
        ? combatants
            .filter((combatant) => !combatant.out && combatant.effectiveInitiative !== null)
            .sort((a, b) => b.effectiveInitiative - a.effectiveInitiative || a.id - b.id)
            .map((combatant, index) => [combatant.id, index + 1])
        : []);
    const started = battle.status === 'started';
    const canPlayCurrent = started && current !== null && viewer.playable.includes(current.id);
    const quick = battle.playMode === 'quick';
    const manual = !quick && battle.mode === 'manual';
    const ownsCurrent = !quick && canPlayCurrent && (!viewer.isGm || current.isNpc || !current.hasPlayer || takeOver);
    const choosingStances = started && battle.round === 0 && battle.phase === 'stances';
    const needsInitiative = started && battle.round === 0 && battle.phase === 'initiative';
    const quickTurn = quick && started && battle.round > 0 && viewer.isGm;
    const showActions = (!quick || viewer.isGm) && battle.status !== 'finished';

    useEffect(() => {
        setTakeOver(false);
        setHidden(false);
    }, [currentId, battle.round]);

    useEffect(() => {
        setVersus(true);
        const timer = setTimeout(() => setVersus(false), VERSUS_DURATION);

        return () => clearTimeout(timer);
    }, [battle.round]);

    useEffect(() => {
        if (status.current === battle.status) {
            return;
        }

        status.current = battle.status;
        element.current?.dispatchEvent(new CustomEvent('battle:status', { bubbles: true, detail: { id: battle.id, status: battle.status } }));
    }, [battle.id, battle.status]);

    const screen = embedded && view !== null;
    const className = ['battle', embedded && 'embedded', screen && 'screen', embedded && battle.inScene && 'over-scene'].filter(Boolean).join(' ');

    const run = (name, body) => api.action(name, body)
        .then(() => {
            setError(null);

            return poll();
        })
        .catch((exception) => {
            setError(exception.message);

            return poll();
        });

    const notice = error && <button type="button" className="battle-error" onClick={() => setError(null)}>{error}</button>;

    if (deleted) {
        return (
            <div className={className}>
                <p className="battle-deleted">Ce combat n'est plus accessible : le MJ l'a supprimé ou réinitialisé.</p>
            </div>
        );
    }

    const side = (letter) => {
        const members = combatants
            .filter((combatant) => combatant.side === letter)
            .sort((a, b) => (order.get(a.id) ?? Infinity) - (order.get(b.id) ?? Infinity) || a.id - b.id);

        return (
            <div className={`battle-side side-${letter.toLowerCase()} count-${members.length}`}>
                <h2 className="sr-only">Camp {letter}</h2>
                {members.map((combatant) => (
                    <Cartouche
                        key={combatant.id}
                        combatant={combatant}
                        order={order.get(combatant.id) ?? null}
                        active={started && combatant.id === currentId}
                        effect={effect}
                        isGm={viewer.isGm}
                        live={started}
                        showTn={view === 'player' && !viewer.isGm && viewer.playable.length > 0}
                        stances={stances}
                        manual={manual}
                        deadMark={deadMark}
                        run={run}
                    />
                ))}
            </div>
        );
    };

    return (
        <div ref={element} className={className} style={battle.background ? { '--battle-background': `url("${battle.background}")` } : undefined}>
            <header className="battle-header">
                <h1>{stepTitle(battle)}<span className="sr-only"> — {battle.title}</span></h1>
                <dl>
                    <div><dt>Tour</dt><dd>{current ? current.name : '—'}</dd></div>
                    <div><dt>Mode</dt><dd>{quick ? battle.playModeLabel : `${battle.playModeLabel}, jets ${battle.modeLabel.toLowerCase()}`}</dd></div>
                    {battle.location && <div><dt>Lieu</dt><dd>{battle.location}</dd></div>}
                </dl>
            </header>

            {viewer.isGm && <GmBar battle={battle} run={run} />}

            {notice}

            {effect.banner && <div className="battle-banner animation-pop">{effect.banner}</div>}

            {battle.status === 'finished' && !busy && <Victory battle={battle} combatants={combatants} />}

            <div className="battle-arena">
                {side('A')}
                <div key={battle.round} className={`battle-versus animation-ink-reveal${versus ? '' : ' gone'}`} aria-hidden="true">VS</div>
                {side('B')}
            </div>

            <button
                type="button"
                className="battle-journal-toggle"
                aria-expanded={journalOpen}
                aria-controls="battle-journal-panel"
                title="Journal"
                onClick={() => setJournalOpen(!journalOpen)}
            >
                <i className="fa-solid fa-scroll" aria-hidden="true"></i>
                <span className="sr-only">Journal</span>
            </button>
            {journalOpen && (
                <div className="battle-journal-panel" id="battle-journal-panel">
                    <Journal log={log} />
                </div>
            )}

            {showActions && (
                <ActionsPanel frame={element} resetKey={`${currentId}-${battle.round}-${battle.phase}-${battle.status}`}>
                    {choosingStances && <StancePhase combatants={combatants} viewer={viewer} stances={stances} manual={manual} run={run} />}
                    {needsInitiative && <InitiativeForm combatants={combatants} playable={viewer.playable} isGm={viewer.isGm} run={run} />}
                    {quickTurn && <QuickTurn current={current} combatants={combatants} stances={stances} run={run} />}
                    {!choosingStances && !needsInitiative && !quickTurn && !ownsCurrent && <p className="battle-waiting">{waitingText(battle, current)}</p>}
                    {!quick && canPlayCurrent && !ownsCurrent && viewer.isGm && (
                        <button type="button" className="btn-primary-style gm btn-medium" onClick={() => setTakeOver(true)}>
                            Prendre la main sur {current.name}
                        </button>
                    )}
                    {ownsCurrent && (hidden || busy) && (
                        <button type="button" className="btn-primary-style btn-medium" disabled={busy} onClick={() => setHidden(false)}>
                            Jouer le tour de {current.name}
                        </button>
                    )}
                </ActionsPanel>
            )}

            {ownsCurrent && !hidden && !busy && (
                <TurnForm
                    key={`${currentId}-${battle.round}`}
                    current={current}
                    round={battle.round}
                    combatants={combatants}
                    manual={manual}
                    stances={stances}
                    run={run}
                    notice={notice}
                    onHide={() => setHidden(true)}
                />
            )}

        </div>
    );
}
