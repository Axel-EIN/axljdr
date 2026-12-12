import { useState } from 'react';
import { formula } from '../format.js';

export default function InitiativeForm({ combatants, playable, isGm, run }) {
    const waiting = combatants.filter((combatant) => combatant.initiative === null && !combatant.out);
    const mine = waiting.filter((combatant) => playable.includes(combatant.id));
    const others = waiting.filter((combatant) => !mine.includes(combatant));
    const [values, setValues] = useState({});
    const [sending, setSending] = useState(false);
    const filled = mine.filter((combatant) => (values[combatant.id] ?? '') !== '');

    const submit = (event) => {
        event.preventDefault();
        setSending(true);
        filled
            .reduce((chain, combatant) => chain.then(() => run('initiative', { combatant: combatant.id, value: values[combatant.id] })), Promise.resolve())
            .finally(() => {
                setValues({});
                setSending(false);
            });
    };

    return (
        <form className="initiative-form" onSubmit={submit}>
            <h3>Jets d'initiative</h3>
            {mine.map((combatant) => (
                <div key={combatant.id} className="initiative-row">
                    <label htmlFor={`initiative-${combatant.id}`}>{combatant.name} ({formula(combatant.initiativeFormula)})</label>
                    <input
                        id={`initiative-${combatant.id}`}
                        type="number"
                        value={values[combatant.id] ?? ''}
                        onChange={(event) => setValues({ ...values, [combatant.id]: event.target.value })}
                    />
                    {isGm && (
                        <button type="button" className="btn-medium" onClick={() => run('auto-initiative', { combatant: combatant.id, value: true })}>Tirer auto</button>
                    )}
                </div>
            ))}
            {others.length > 0 && <p>En attente de : {others.map((combatant) => combatant.name).join(', ')}.</p>}
            {mine.length > 0 && (
                <button type="submit" className={`btn-primary-style${isGm ? ' gm' : ''} btn-medium`} disabled={sending || filled.length === 0}>
                    Valider les initiatives{filled.length > 0 ? ` (${filled.length})` : ''}
                </button>
            )}
        </form>
    );
}
