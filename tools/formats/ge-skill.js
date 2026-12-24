import { geScene, board, axeEmblem } from './ge.js';
export default async (THREE, w, h) => geScene(THREE, w, h, board({
    title: 'SKILL RACE', metric: 'XP GAINED', strap: 'Woodcutting, from the hiscores', emblem: axeEmblem,
    ticker: 'Oak Wren gained 18,240 xp in the last hour',
    rows: [['Oak Wren', 1.4, '+1.4M xp', '18K'], ['Mossy Pike', 1.1, '+1.1M xp', '9K'], ['Lumbro', 0.76, '+760K xp'], ['Sir Fletch', 0.43, '+430K xp']],
}));
