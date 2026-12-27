/** The event formats home and /about show, in order. Read `beta` against useGuides().battleshipOpen. */
export const EVENT_FORMATS = [
    { key: 'bingo', type: 'BINGO', image: '/images/formats/bingo-9b08a62f.webp', to: '/osrs-bingo', icon: 'i-lucide-grid-3x3' },
    { key: 'snakes', type: 'SNAKES_LADDERS', image: '/images/formats/snakes-ladders-a0d29f80.webp', to: '/osrs-snakes-and-ladders', icon: 'i-lucide-dice-6' },
    { key: 'race', type: 'SKILL_RACE', image: '/images/formats/skill-race-1c6fd5e8.webp', to: '/osrs-skill-race', icon: 'i-lucide-trophy' },
    { key: 'drop', type: 'DROP_RACE', image: '/images/formats/drop-race-280d3e22.webp', to: '/osrs-drop-race', icon: 'i-lucide-swords' },
    { key: 'battleship', type: 'BATTLESHIP', image: '/images/formats/battleship-36596e59.webp', to: '/osrs-battleship', icon: 'i-lucide-ship', wide: true, beta: true },
];

/** The 3D scene of an event type, null for an unknown one. */
export const eventTypeImage = (type) => EVENT_FORMATS.find((format) => format.type === type)?.image ?? null;
