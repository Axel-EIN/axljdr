import { useEffect, useState } from 'react';
import { dodgeLabel, formula } from '../format.js';

const DESCRIPTIONS = {
    attack: '1 attaque, 2 pour un Bushi de rang 3 ou plus.',
    assault: '+2g1 aux jets d\'attaque, ND −10.',
    defense: '1 attaque au plus, malus Air + Défense. ND + Air + Défense.',
    dodge: 'Aucune attaque. ND + jet (Réflexes + Défense) g Réflexes + Terre.',
    center: 'Aucune attaque. Au tour suivant : +2g1 et + Vide en attaque, initiative +10.',
};

export default function TurnForm({ current, round, combatants, manual, stances, run, notice, onHide }) {
    const enemies = combatants.filter((combatant) => combatant.side !== current.side && !combatant.out);
    const locked = !current.stanceOpen;
    const [stance, setStance] = useState(current.stance);
    const [targets, setTargets] = useState([]);
    const [rolls, setRolls] = useState([]);
    const [dodge, setDodge] = useState('');
    const [sending, setSending] = useState(false);
    const allowed = current.attacks?.[stance] ?? 0;
    const rollsDodge = manual && !locked && stance === 'dodge';

    useEffect(() => {
        setTargets((previous) => Array.from({ length: allowed }, (_, index) => previous[index] ?? (enemies[0] ? String(enemies[0].id) : '')));
        setRolls((previous) => Array.from({ length: allowed }, (_, index) => previous[index] ?? { attack: '', damage: '' }));
    }, [stance, allowed]);

    const setTarget = (index, value) => setTargets(targets.map((target, i) => (i === index ? value : target)));
    const setRoll = (index, key, value) => setRolls(rolls.map((roll, i) => (i === index ? { ...roll, [key]: value } : roll)));
    const hits = (index) => {
        const target = enemies.find((enemy) => String(enemy.id) === targets[index]);
        const attack = rolls[index]?.attack ?? '';

        return target !== undefined && attack !== '' && Number(attack) >= target.tn;
    };

    const submit = (event) => {
        event.preventDefault();
        setSending(true);
        const attacks = targets
            .slice(0, allowed)
            .map((target, index) => ({ target, roll: rolls[index] ?? { attack: '', damage: '' } }))
            .filter((attack) => attack.target !== '');
        run('turn', {
            combatant: current.id,
            round,
            stance,
            targets: attacks.map((attack) => attack.target),
            dodge: rollsDodge ? dodge : null,
            attacks: attacks.map((attack) => attack.roll),
        }).finally(() => setSending(false));
    };

    return (
        <div className="turn-overlay">
            <form className="turn-form" onSubmit={submit}>
                <h2>Tour de {current.name}</h2>

                <fieldset className="turn-stances" disabled={locked}>
                    <legend>Posture{locked ? ' (choisie avant les initiatives, fixée pour le round 1)' : ''}</legend>
                    {Object.entries(stances).map(([key, label]) => (
                        <label key={key} className={stance === key ? 'selected' : ''}>
                            <input type="radio" name="stance" value={key} checked={stance === key} onChange={() => setStance(key)} />
                            <strong>{label}</strong>
                            <small>{DESCRIPTIONS[key]}</small>
                        </label>
                    ))}
                </fieldset>

                {rollsDodge && (
                    <label className="turn-roll">
                        {dodgeLabel(current)}
                        <input type="number" required value={dodge} onChange={(event) => setDodge(event.target.value)} />
                    </label>
                )}

                {Array.from({ length: allowed }, (_, index) => (
                    <fieldset key={index} className="turn-attack">
                        <legend>Attaque {index + 1}</legend>
                        <select value={targets[index] ?? ''} onChange={(event) => setTarget(index, event.target.value)}>
                            <option value="">Aucune cible</option>
                            {enemies.map((enemy) => (
                                <option key={enemy.id} value={enemy.id}>{enemy.name} (ND {enemy.tn})</option>
                            ))}
                        </select>
                        {manual && targets[index] && (
                            <div className="turn-rolls">
                                <label>
                                    Jet d'attaque ({formula(current.attackFormulas?.[stance])})
                                    <input type="number" required value={rolls[index]?.attack ?? ''} onChange={(event) => setRoll(index, 'attack', event.target.value)} />
                                </label>
                                <label>
                                    Dégâts si touché ({formula(current.damageFormula)})
                                    <input type="number" required={hits(index)} value={rolls[index]?.damage ?? ''} onChange={(event) => setRoll(index, 'damage', event.target.value)} />
                                </label>
                            </div>
                        )}
                        {!manual && targets[index] && <small>Le site lance {formula(current.attackFormulas?.[stance])} en attaque, puis {formula(current.damageFormula)} en dégâts.</small>}
                    </fieldset>
                ))}

                {notice}

                <div className="turn-buttons">
                    <button type="button" className="btn-medium" onClick={onHide}>Voir le plateau</button>
                    <button type="submit" className="btn-primary-style btn-medium" disabled={sending}>Jouer le tour</button>
                </div>
            </form>
        </div>
    );
}
