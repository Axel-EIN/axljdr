export function formula(values) {
    if (!values) {
        return '—';
    }

    const [rolled, kept, bonus = 0] = values;
    const modifier = bonus > 0 ? `+${bonus}` : bonus < 0 ? `${bonus}` : '';

    return `${rolled}g${kept}${modifier}`;
}

export function dodgeLabel(combatant) {
    return `Jet d'Esquive (${formula(combatant.dodgeFormula?.slice(0, 2))}, + Terre ${combatant.dodgeFormula?.[2] ?? '—'} ajoutée par le site)`;
}

export function rollText(roll) {
    if (!roll) {
        return '';
    }

    if (roll.manual) {
        return `${roll.total} (saisi)`;
    }

    return `${roll.total} (${roll.formula} : ${roll.dice.join(', ')})`;
}

const FIELDS = {
    initiative: "l'initiative",
    wounds: 'les blessures',
    tn: 'le ND',
    out: "l'état hors de combat",
    stance: 'la posture',
};

function correctedValue(value) {
    if (typeof value === 'boolean') {
        return value ? 'oui' : 'non';
    }

    return value === null || value === undefined || value === '' ? null : String(value);
}

function plural(count, singular, pluralForm) {
    return Math.abs(count) > 1 ? pluralForm : singular;
}

function wounds(count) {
    return `${count} ${plural(count, 'blessure', 'blessures')}`;
}

function voidPoints(count, left) {
    return `${count} ${plural(count, 'point', 'points')} de Vide (${left} ${plural(left, 'restant', 'restants')})`;
}

export function describe(event) {
    const p = event.payload;

    switch (event.type) {
        case 'started': return { text: 'Le combat commence.', tone: 'system' };
        case 'paused': return { text: 'Le MJ met le combat en pause.', tone: 'system' };
        case 'resumed': return { text: 'Le combat reprend.', tone: 'system' };
        case 'reset': return { text: 'Le MJ réinitialise le combat.', tone: 'system' };
        case 'ended': return {
            text: p.side === 'none' ? 'Le MJ termine le combat, sans vainqueur.' : `Le MJ termine le combat. Vainqueur : camp ${p.side}.`,
            tone: 'system',
        };
        case 'mode-changed': return { text: `${p.kind === 'play' ? 'Mode de combat' : 'Mode des jets'} : ${p.label}.`, tone: 'system' };
        case 'initiative-opened': return { text: 'Postures choisies : place aux jets d\'initiative.', tone: 'system' };
        case 'turn-ended': return { text: `${p.combatant.name} termine son tour.`, tone: 'turn' };
        case 'wounds-adjusted': return {
            text: p.delta > 0
                ? `${p.combatant.name} subit ${wounds(p.delta)}. État : ${p.level}.`
                : `${p.combatant.name} récupère ${wounds(-p.delta)}. État : ${p.level}.`,
            tone: p.delta > 0 ? 'damage' : 'system',
        };
        case 'void-adjusted': return {
            text: p.delta > 0
                ? `${p.combatant.name} dépense ${voidPoints(p.delta, p.left)}.`
                : `${p.combatant.name} récupère ${voidPoints(-p.delta, p.left)}.`,
            tone: 'stance',
        };
        case 'initiative-rolled': return { text: `${p.combatant.name} : initiative ${rollText(p.roll)}.`, tone: 'roll' };
        case 'round-started': return { text: `Round ${p.round}.`, tone: 'round' };
        case 'turn-started': return { text: `Au tour de ${p.combatant.name}.`, tone: 'turn' };
        case 'stance-changed': return {
            text: `${p.combatant.name} prend la posture ${p.label} (ND ${p.tn})${p.roll ? `, jet d'Esquive ${rollText(p.roll)}` : ''}.`,
            tone: 'stance',
        };
        case 'attack-hit': return { text: `${p.attacker.name} touche ${p.target.name} : ${rollText(p.roll)} contre ND ${p.tn}.`, tone: 'hit' };
        case 'attack-missed': return { text: `${p.attacker.name} manque ${p.target.name} : ${rollText(p.roll)} contre ND ${p.tn}.`, tone: 'miss' };
        case 'damage-dealt': return {
            text: `${p.target.name} subit ${wounds(p.dealt)} (${rollText(p.roll)} − ${p.reduction} de Réduction). État : ${p.level}.`,
            tone: 'damage',
        };
        case 'knocked-out': return { text: `${p.combatant.name} est hors de combat !`, tone: 'out' };
        case 'victory': return { text: `Victoire du camp ${p.side} !`, tone: 'victory' };
        case 'corrected': {
            const value = correctedValue(p.value);

            return {
                text: `Le MJ corrige ${FIELDS[p.field] || p.field} de ${p.combatant.name}${value === null ? '' : ` : ${value}`}.`,
                tone: 'system',
            };
        }
        default: return { text: event.type, tone: 'system' };
    }
}

export function effectOf(event) {
    const p = event.payload;

    switch (event.type) {
        case 'attack-hit':
        case 'attack-missed':
            return { attacker: p.attacker.id, target: p.target.id, hit: event.type === 'attack-hit', label: `${p.roll.total} / ${p.tn}` };
        case 'damage-dealt':
            return { target: p.target.id, hit: true, label: `−${p.dealt}`, float: 'damage' };
        case 'wounds-adjusted':
            return { target: p.combatant.id, hit: p.delta > 0, label: p.delta > 0 ? `−${p.delta}` : `+${-p.delta}`, float: p.delta > 0 ? 'damage' : 'heal' };
        case 'knocked-out':
            return { target: p.combatant.id, hit: true, label: 'K.O.' };
        case 'stance-changed':
            return { attacker: p.combatant.id, label: p.label };
        case 'round-started':
            return { banner: `Round ${p.round}` };
        case 'victory':
        case 'ended':
            return { banner: 'Fin du combat' };
        default:
            return {};
    }
}

export const DELAYS = {
    'stance-changed': 900,
    'attack-hit': 1100,
    'attack-missed': 1100,
    'damage-dealt': 1400,
    'wounds-adjusted': 1400,
    'knocked-out': 1300,
    'round-started': 1200,
    'turn-started': 500,
    'victory': 1500,
};
