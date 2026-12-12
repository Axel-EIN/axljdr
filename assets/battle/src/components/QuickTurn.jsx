import { useState } from 'react';
import StanceIcon from './StanceIcon.jsx';
import StanceOptions from './StanceOptions.jsx';

const ACTIONS = [
    { key: 'damage', icon: <StanceIcon stance="attack" />, label: 'Faire des dégâts' },
    { key: 'heal', icon: <i className="fa-solid fa-kit-medical" aria-hidden="true"></i>, label: 'Soigner' },
    { key: 'initiative', icon: <i className="fa-solid fa-list-ol" aria-hidden="true"></i>, label: 'Initiative' },
];

function Wounds({ kind, current, combatants, run, onDone }) {
    const damage = kind === 'damage';
    const sortsLast = (combatant) => (combatant.side === current.side) === damage;
    const choices = combatants
        .filter((combatant) => (damage ? !combatant.out : combatant.wounds > 0 || combatant.out))
        .sort((a, b) => Number(sortsLast(a)) - Number(sortsLast(b)));
    const [target, setTarget] = useState(choices[0] ? String(choices[0].id) : '');
    const [amount, setAmount] = useState('');

    const submit = (event) => {
        event.preventDefault();
        run('adjust', { combatant: Number(target), field: 'wounds', delta: (damage ? 1 : -1) * Number(amount) }).then(onDone);
    };

    return (
        <form className="quick-turn-form" onSubmit={submit}>
            <label>
                {damage ? 'Cible' : 'Personnage'}
                <select value={target} onChange={(event) => setTarget(event.target.value)} required>
                    {choices.map((combatant) => <option key={combatant.id} value={combatant.id}>{combatant.name}</option>)}
                </select>
            </label>
            <label>
                {damage ? 'Dégâts' : 'Soin'}
                <input type="number" min="1" required value={amount} onChange={(event) => setAmount(event.target.value)} />
            </label>
            <button type="submit" className="btn-primary-style btn-medium" disabled={target === '' || amount === ''}>Valider</button>
        </form>
    );
}

function Initiative({ combatants, run, onDone }) {
    const choices = combatants.filter((combatant) => !combatant.out);
    const valueOf = (id) => {
        const combatant = choices.find((choice) => String(choice.id) === id);

        return combatant && combatant.initiative !== null ? String(combatant.initiative) : '';
    };
    const [target, setTarget] = useState(choices[0] ? String(choices[0].id) : '');
    const [value, setValue] = useState(valueOf(target));

    const choose = (id) => {
        setTarget(id);
        setValue(valueOf(id));
    };

    const submit = (event) => {
        event.preventDefault();
        run('correct', { combatant: Number(target), field: 'initiative', value }).then(onDone);
    };

    return (
        <form className="quick-turn-form" onSubmit={submit}>
            <label>
                Personnage
                <select value={target} onChange={(event) => choose(event.target.value)} required>
                    {choices.map((combatant) => <option key={combatant.id} value={combatant.id}>{combatant.name} ({combatant.initiative ?? '—'})</option>)}
                </select>
            </label>
            <label>
                Initiative
                <input type="number" required value={value} onChange={(event) => setValue(event.target.value)} />
            </label>
            <button type="submit" className="btn-primary-style btn-medium" disabled={target === '' || value === ''}>Valider</button>
        </form>
    );
}

export default function QuickTurn({ current, combatants, stances, run }) {
    const [open, setOpen] = useState(null);

    if (current === null) {
        return (
            <div className="quick-turn battle-step-panel">
                <h3>Plus personne ne doit jouer ce round</h3>
                <button type="button" className="btn-primary-style gm btn-medium" onClick={() => run('next')}>Lancer le round suivant</button>
            </div>
        );
    }

    return (
        <div className="quick-turn battle-step-panel">
            <h3>Tour de {current.name}</h3>
            {current.stanceOpen ? (
                <label className="quick-turn-stance">
                    Posture
                    <select value={current.stance} onChange={(event) => run('stance', { combatant: current.id, stance: event.target.value })}>
                        <StanceOptions stances={stances} />
                    </select>
                </label>
            ) : <p>Posture : {current.stanceLabel} (fixée pour ce round).</p>}
            <div className="quick-turn-buttons">
                {ACTIONS.map((action) => (
                    <button key={action.key} type="button" className={`quick-turn-action ${action.key}${open === action.key ? ' selected' : ''}`} aria-expanded={open === action.key} onClick={() => setOpen(open === action.key ? null : action.key)}>
                        {action.icon}
                        {action.label}
                    </button>
                ))}
            </div>
            {(open === 'damage' || open === 'heal') && <Wounds key={open} kind={open} current={current} combatants={combatants} run={run} onDone={() => setOpen(null)} />}
            {open === 'initiative' && <Initiative combatants={combatants} run={run} onDone={() => setOpen(null)} />}
            <button type="button" className="btn-primary-style gm btn-medium" onClick={() => run('next')}>Tour suivant</button>
        </div>
    );
}
