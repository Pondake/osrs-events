import { geScene, board, skullEmblem } from './ge.js';
export default async (THREE, w, h) => geScene(THREE, w, h, board({
    title: 'DROP RACE', metric: 'KILL COUNT', strap: 'Boss kills, not stats', accent: '#e0503a', emblem: skullEmblem,
    ticker: 'Rune Toad killed the boss 4 times in the last hour',
    rows: [['Iron Gale', 312, '312 kc', '2'], ['Rune Toad', 258, '258 kc', '4'], ['Ash Vale', 241, '241 kc'], ['Pip Larch', 87, '87 kc']],
}), 'chest', { from: [-5.2, 3.0, 12.2], at: [0.9, 3.25, 3.0] });
