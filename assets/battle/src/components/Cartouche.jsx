import { useState } from 'react';
import StanceIcon from './StanceIcon.jsx';
import StanceChoice from './StanceChoice.jsx';

const FIELDS = {
    wounds: 'Blessures',
    initiative: 'Initiative',
    tn: 'ND',
    out: 'Hors de combat',
};

function VoidButtons({ combatant, live, run }) {
    return (
        <span className="cartouche-void">
            <button type="button" disabled={!live || combatant.voidSpent >= combatant.void} title="Dépenser un point de Vide" aria-label={`${combatant.name} dépense un point de Vide`} onClick={() => run('adjust', { combatant: combatant.id, field: 'void', delta: 1 })}>−1 Vide</button>
            <button type="button" disabled={!live || combatant.voidSpent <= 0} title="Récupérer un point de Vide" aria-label={`${combatant.name} récupère un point de Vide`} onClick={() => run('adjust', { combatant: combatant.id, field: 'void', delta: -1 })}>+1</button>
        </span>
    );
}

function StanceBypass({ combatant, stances, manual, run, onClose }) {
    return (
        <StanceChoice
            className="cartouche-stance-bypass"
            combatant={combatant}
            stances={stances}
            manual={manual}
            label={`Forcer la posture de ${combatant.name}`}
            onChoose={(stance, dodge) => run('stance', { combatant: combatant.id, stance, dodge, bypass: true }).then(onClose)}
        />
    );
}

function Correction({ combatant, run, onClose }) {
    const [field, setField] = useState('wounds');
    const [value, setValue] = useState(String(combatant.wounds));

    const changeField = (next) => {
        setField(next);
        setValue({
            wounds: String(combatant.wounds),
            initiative: combatant.initiative === null ? '' : String(combatant.initiative),
            tn: String(combatant.tn),
            out: combatant.out ? '1' : '0',
        }[next]);
    };

    const submit = (event) => {
        event.preventDefault();
        run('correct', { combatant: combatant.id, field, value: field === 'out' ? value === '1' : value }).then(onClose);
    };

    return (
        <form className="cartouche-correction" onSubmit={submit}>
            <select value={field} onChange={(event) => changeField(event.target.value)}>
                {Object.entries(FIELDS).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </select>
            {field === 'out' && (
                <select value={value} onChange={(event) => setValue(event.target.value)}>
                    <option value="0">Non</option>
                    <option value="1">Oui</option>
                </select>
            )}
            {field !== 'out' && (
                <input type="number" value={value} onChange={(event) => setValue(event.target.value)} />
            )}
            <button type="submit">OK</button>
        </form>
    );
}

const SEGMENTS = 5;
const LOW_RATIO = 0.4;

function lifeRatio(combatant) {
    if (combatant.out) {
        return 0;
    }

    return Math.max(0, 1 - combatant.wounds / Math.max(1, combatant.maxWounds));
}

function Bar({ kind, ratio, label, value }) {
    return (
        <div className={`cartouche-bar ${kind}${ratio <= LOW_RATIO ? ' low' : ''}`} role="img" aria-label={label} title={label} style={{ '--fill': `${Math.round(ratio * 100)}%`, '--segments': SEGMENTS }}>
            <span className="cartouche-bar-fill"></span>
            <span className="cartouche-bar-value">{value}</span>
        </div>
    );
}

function conditionsOf(combatant, deadMark) {
    const conditions = [];

    if (combatant.out) {
        conditions.push({ key: 'out', image: deadMark, label: 'Hors de combat' });
    } else if ((combatant.woundLevel.index ?? 0) > 0) {
        conditions.push({ key: 'wounded', icon: 'fa-droplet', label: combatant.woundLevel.label });
    }

    if (combatant.centered) {
        conditions.push({ key: 'centered', icon: 'fa-yin-yang', label: 'Centré : +10 en initiative' });
    }

    return conditions;
}

export default function Cartouche({ combatant, order, active, effect, isGm, live, showTn, stances, manual, deadMark, run }) {
    const [correcting, setCorrecting] = useState(false);
    const [forcing, setForcing] = useState(false);
    const attacking = effect.attacker === combatant.id;
    const targeted = effect.target === combatant.id;
    const classes = [
        'cartouche',
        `side-${combatant.side.toLowerCase()}`,
        active && 'active',
        combatant.played && 'played',
        combatant.out && 'out',
        attacking && 'attacking',
        targeted && (effect.hit ? 'hit' : 'missed'),
    ].filter(Boolean).join(' ');
    const ratio = lifeRatio(combatant);
    const life = Math.max(0, combatant.maxWounds - combatant.wounds);
    const voidLeft = combatant.void - combatant.voidSpent;
    const conditions = conditionsOf(combatant, deadMark);

    return (
        <article className={classes} aria-label={`${combatant.fullName}, ${combatant.woundLevel.label}, posture ${combatant.stanceLabel}`}>
            {targeted && effect.float && <div key={effect.id} className={`cartouche-float ${effect.float}`} aria-hidden="true">{effect.label}</div>}
            {(attacking || targeted) && effect.label && !effect.float && <div className="cartouche-flash animation-pop">{effect.label}</div>}
            <div className="cartouche-portrait">
                <img src={combatant.portrait} alt="" title={combatant.player ? `${combatant.fullName} (${combatant.player})` : combatant.fullName} />
                {order !== null && <span className="cartouche-order" title="Ordre de jeu">{order}</span>}
                {combatant.out && <img className="cartouche-dead" src={deadMark} alt="" />}
                <span className="cartouche-stance" title={`${combatant.stanceLabel} · ND ${combatant.tn}`}>
                    <StanceIcon stance={combatant.stance} />
                    {showTn && <span className="cartouche-tn">{combatant.tn}</span>}
                </span>
            </div>
            <ul className="cartouche-conditions">
                {conditions.map((condition) => (
                    <li key={condition.key} className={condition.key} title={condition.label}>
                        {condition.image
                            ? <img src={condition.image} alt="" />
                            : <i className={`fa-solid ${condition.icon}`} aria-hidden="true"></i>}
                        <span className="sr-only">{condition.label}</span>
                    </li>
                ))}
            </ul>
            <div className="cartouche-bars">
                <Bar kind="life" ratio={ratio} label={`Vie : ${life} / ${combatant.maxWounds} (${combatant.woundLevel.label})`} value={life} />
                <Bar kind="void" ratio={voidLeft / Math.max(1, combatant.void)} label={`Vide : ${voidLeft} / ${combatant.void}`} value={voidLeft} />
            </div>
            <div className="cartouche-name">{combatant.name}</div>
            {isGm && (
                <div className="cartouche-gm">
                    <span className="cartouche-tools">
                        <VoidButtons combatant={combatant} live={live} run={run} />
                        <button type="button" className="cartouche-edit" title="Forcer la posture" aria-label={`Forcer la posture de ${combatant.name}`} disabled={!live} onClick={() => setForcing(!forcing)}>⇄</button>
                        <button type="button" className="cartouche-edit" title="Corriger" aria-label={`Corriger ${combatant.name}`} onClick={() => setCorrecting(!correcting)}>✎</button>
                    </span>
                    {forcing && live && <StanceBypass combatant={combatant} stances={stances} manual={manual} run={run} onClose={() => setForcing(false)} />}
                    {correcting && <Correction combatant={combatant} run={run} onClose={() => setCorrecting(false)} />}
                </div>
            )}
        </article>
    );
}
