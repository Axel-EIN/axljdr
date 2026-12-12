const SWORD = (
    <>
        <path d="M19 2h3v3L10.5 16.5l-3-3z" />
        <path d="M5 12.5l6.5 6.5-1.5 1.5L3.5 14z" />
        <path d="M6 17l1 1-3.5 3.5-1-1z" />
    </>
);

const SHIELD = <path d="M12 2l8 3v6c0 5.5-3.5 9.5-8 11-4.5-1.5-8-5.5-8-11V5z" />;

const SHIELD_PLUS = (
    <>
        {SHIELD}
        <path className="stance-icon-mark" d="M10.75 6.5h2.5v3.75H17v2.5h-3.75v3.75h-2.5v-3.75H7v-2.5h3.75z" />
    </>
);

const CENTER = (
    <>
        <path fillRule="evenodd" d="M12 2.5a9.5 9.5 0 1 1 0 19 9.5 9.5 0 0 1 0-19zm0 2a7.5 7.5 0 1 0 0 15 7.5 7.5 0 0 0 0-15z" />
        <circle cx="12" cy="12" r="3" />
    </>
);

const CROSSED_SWORDS = (
    <>
        <g transform="translate(24 0) scale(-1 1)">{SWORD}</g>
        {SWORD}
    </>
);

const SHAPES = {
    attack: SWORD,
    assault: CROSSED_SWORDS,
    defense: SHIELD,
    dodge: SHIELD_PLUS,
    center: CENTER,
};

export default function StanceIcon({ stance }) {
    return (
        <svg className={`stance-icon ${stance}`} viewBox="-1 -1 26 26" fill="currentColor" aria-hidden="true" focusable="false">
            {SHAPES[stance] ?? SWORD}
        </svg>
    );
}
