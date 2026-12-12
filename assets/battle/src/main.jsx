import { createRoot } from 'react-dom/client';
import BattleApp from './BattleApp.jsx';
import './battle.css';

const roots = new Map();

function mount(element, options = {}) {
    unmount(element);

    const root = createRoot(element);

    root.render(
        <BattleApp
            initialState={JSON.parse(element.dataset.state)}
            baseUrl={element.dataset.url}
            csrf={options.csrf ?? element.dataset.csrf ?? ''}
            deadMark={element.dataset.deadMark}
            view={options.view ?? null}
            embedded={options.embedded ?? false}
        />
    );
    roots.set(element, root);
}

function unmount(element) {
    const root = roots.get(element);

    if (root) {
        root.unmount();
        roots.delete(element);
    }
}

window.BattleIsland = { mount, unmount };

const page = document.getElementById('battle-root');

if (page) {
    mount(page);
}

document.dispatchEvent(new CustomEvent('battle-island:ready'));
