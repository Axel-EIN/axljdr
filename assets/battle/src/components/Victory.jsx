export default function Victory({ battle, combatants }) {
    const winners = combatants.filter((combatant) => combatant.side === battle.winnerSide);

    return (
        <div className="battle-victory">
            {winners.length > 0 ? (
                <>
                    <h2>Victoire du camp&nbsp;{battle.winnerSide}</h2>
                    <div className="battle-victory-list">
                        {winners.map((combatant) => (
                            <figure key={combatant.id}>
                                <img src={combatant.portrait} alt={combatant.fullName} />
                                <figcaption>{combatant.name}</figcaption>
                            </figure>
                        ))}
                    </div>
                </>
            ) : (
                <h2>Combat terminé, sans vainqueur</h2>
            )}
        </div>
    );
}
