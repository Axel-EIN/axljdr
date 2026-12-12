import { useState } from 'react';

export default function GmBar({ battle, run }) {
    const [winner, setWinner] = useState('none');
    const live = battle.status === 'started' || battle.status === 'paused';

    const reset = () => {
        if (window.confirm('Réinitialiser le combat ? Les blessures déjà écrites sur les fiches restent.')) {
            run('reset');
        }
    };

    return (
        <div className="gm-bar">
            <span className="gm-bar-label">MJ</span>
            {battle.status === 'waiting' && <button type="button" onClick={() => run('start')}>Démarrer</button>}
            {battle.status === 'started' && <button type="button" onClick={() => run('pause')}>Pause</button>}
            {battle.status === 'paused' && <button type="button" onClick={() => run('resume')}>Reprendre</button>}
            {battle.status !== 'finished' && (
                <button type="button" onClick={() => run('play', { mode: battle.playMode === 'quick' ? 'full' : 'quick' })}>
                    Combat : {battle.playModeLabel}
                </button>
            )}
            {battle.status !== 'finished' && battle.playMode === 'full' && (
                <button type="button" onClick={() => run('mode', { mode: battle.mode === 'auto' ? 'manual' : 'auto' })}>
                    Jets : {battle.modeLabel}
                </button>
            )}
            {live && <button type="button" onClick={reset}>Réinitialiser</button>}
            {(live || battle.status === 'waiting') && (
                <span className="gm-bar-end">
                    <select value={winner} onChange={(event) => setWinner(event.target.value)}>
                        <option value="none">Aucun vainqueur</option>
                        <option value="A">Vainqueur : camp A</option>
                        <option value="B">Vainqueur : camp B</option>
                    </select>
                    <button type="button" onClick={() => window.confirm('Terminer le combat ?') && run('end', { winner })}>Terminer</button>
                </span>
            )}
        </div>
    );
}
