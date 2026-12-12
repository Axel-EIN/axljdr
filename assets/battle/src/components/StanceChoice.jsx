import { useState } from 'react';
import { dodgeLabel } from '../format.js';
import StanceOptions from './StanceOptions.jsx';

export default function StanceChoice({ combatant, stances, manual, label, className = '', onChoose }) {
    const [pending, setPending] = useState(null);
    const [dodge, setDodge] = useState('');

    const choose = (stance) => {
        if (manual && stance === 'dodge') {
            setPending(stance);

            return;
        }

        setPending(null);
        onChoose(stance, null);
    };

    const confirm = (event) => {
        event.preventDefault();
        onChoose(pending, dodge).then(() => {
            setPending(null);
            setDodge('');
        });
    };

    return (
        <span className={`stance-choice ${className}`.trim()}>
            <select aria-label={label} value={pending ?? combatant.stance} onChange={(event) => choose(event.target.value)}>
                <StanceOptions stances={stances} />
            </select>
            {pending && (
                <form className="stance-choice-dodge" onSubmit={confirm}>
                    <label>
                        {dodgeLabel(combatant)}
                        <input type="number" required autoFocus value={dodge} onChange={(event) => setDodge(event.target.value)} />
                    </label>
                    <button type="submit" className="btn-medium">Valider</button>
                </form>
            )}
        </span>
    );
}
