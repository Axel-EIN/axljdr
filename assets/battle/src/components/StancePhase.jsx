import StanceChoice from './StanceChoice.jsx';

export default function StancePhase({ combatants, viewer, stances, manual, run }) {
    const standing = combatants.filter((combatant) => !combatant.out);

    return (
        <div className="stance-phase battle-step-panel">
            <h3>Choix des postures</h3>
            <p>Chacun choisit sa posture pour le premier round. Elle ne changera pas pendant ce round.</p>
            <ul>
                {standing.map((combatant) => {
                    const mine = viewer.playable.includes(combatant.id);

                    return (
                        <li key={combatant.id} className={`side-${combatant.side.toLowerCase()}`}>
                            <span className="stance-phase-name">{combatant.name}</span>
                            {mine ? (
                                <StanceChoice
                                    combatant={combatant}
                                    stances={stances}
                                    manual={manual}
                                    label={`Posture de ${combatant.name}`}
                                    onChoose={(stance, dodge) => run('stance', { combatant: combatant.id, stance, dodge })}
                                />
                            ) : <span>{combatant.stanceLabel}</span>}
                            {viewer.isGm && (
                                <label className="stance-phase-auto">
                                    <input
                                        type="checkbox"
                                        checked={combatant.autoInitiative}
                                        onChange={(event) => run('auto-initiative', { combatant: combatant.id, value: event.target.checked })}
                                    />
                                    Initiative auto
                                </label>
                            )}
                        </li>
                    );
                })}
            </ul>
            {viewer.isGm
                ? <button type="button" className="btn-primary-style gm btn-medium" onClick={() => run('open-initiative')}>Lancer les initiatives</button>
                : <p className="battle-waiting">Le MJ lance les initiatives quand les postures sont choisies.</p>}
        </div>
    );
}
