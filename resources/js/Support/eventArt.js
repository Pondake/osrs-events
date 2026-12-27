import { EMOJI, FILLER, LEAVE, LOOSE, SURE, VAGUE } from './eventArtWords.js';

/**
 * Which picture an event gets, guessed from what the host already typed.
 *
 * In order: a clear word in the title, the skill or boss it races on, a vague
 * word in the title ("boss", "winter"), a clear word in the description, and
 * otherwise something that fits the type. The words are in eventArtWords.js. The event's id settles every choice
 * that is left, so an event keeps its picture and two alike events differ.
 */

/** Every object there is a picture of. The names match tools/formats/art-items.js. */
export const ITEMS = [
    'swords', 'hammer', 'shield', 'heart', 'target', 'bow', 'altar', 'magic', 'rune', 'house', 'hurdle', 'potion',
    'moneybag', 'gems', 'skull', 'trap', 'pickaxe', 'anvil', 'fish', 'cauldron', 'campfire', 'axe', 'farming',
    'ship', 'podium', 'dragon', 'demon', 'gargoyle', 'spider', 'snake', 'bear', 'wolf', 'cat', 'rat', 'mole', 'cow',
    'chicken', 'eagle', 'kraken', 'scorpion', 'scarab', 'ghost', 'graves', 'volcano', 'crystal', 'ice', 'pyramid',
    'helm', 'flower', 'moon', 'chest', 'scroll', 'coins', 'trophy', 'crown', 'lamp', 'flags', 'hourglass', 'cannon',
    'bomb', 'cake', 'beer', 'partyhat', 'tree', 'snowman', 'pumpkin', 'egg', 'fireworks', 'sun', 'mushroom',
    'bowling', 'football', 'cards', 'banana', 'rocket', 'music', 'pizza', 'dice', 'ladder', 'drum', 'climb', 'card',
    'anchor', 'crab', 'penguin', 'bat', 'goblin', 'gnome', 'star', 'frog', 'duck', 'book', 'chess', 'popcorn',
    'coffee', 'burger', 'gamepad', 'car', 'golf',
    'vorkath', 'blackdragon', 'kbd', 'reddragon', 'hydra', 'zulrah', 'hueycoatl', 'leviathan', 'skotizo',
    'nex', 'duke', 'giant', 'mossgiant', 'graardor', 'dagannoth', 'corp', 'hellhound', 'cerberus',
    'callisto', 'brutus', 'smokedevil', 'whisperer', 'araxxor', 'sarachnis', 'multicannon', 'sandcrab', 'tbow',
    'warhammer', 'slayerhelm', 'vetion', 'hespori', 'mimic', 'greataxe',
    'dabber', 'snakeboard', 'tiles', 'pool', 'wheel', 'ticket', 'magnifier', 'camera', 'palette', 'cape',
    'spoon', 'horse', 'unicorn', 'basketball', 'tennis', 'baseball', 'glove', 'dumbbell', 'rainbow', 'storm',
    'umbrella', 'taco', 'sushi', 'icecream', 'donut', 'candy', 'bike', 'train', 'plane', 'globe',
    'gradcap', 'ring', 'ufo', 'dino', 'ninja', 'key', 'maze', 'excalibur', 'wine', 'broom',
    'medkit', 'impling', 'quiver', 'scythe', 'clover', 'potato', 'ski', 'surf',
    'rack', 'mirror', 'boots', 'tophat', 'mannequin', 'spoons', 'spoonheap', 'spoonbowl', 'spoontrophy',
];

/** Objects with letters or numbers on them, which cannot be mirrored. */
const READABLE = new Set(['podium', 'cards', 'card', 'dabber']);

const METRICS = {
    overall: ['podium', 'lamp', 'trophy'],
    attack: ['swords'],
    strength: ['hammer'],
    defence: ['shield'],
    hitpoints: ['heart'],
    ranged: ['target'],
    prayer: ['altar'],
    magic: ['magic'],
    runecrafting: ['rune'],
    construction: ['house'],
    agility: ['hurdle'],
    herblore: ['potion'],
    thieving: ['moneybag'],
    crafting: ['gems'],
    fletching: ['bow'],
    slayer: ['slayerhelm'],
    hunter: ['trap'],
    mining: ['pickaxe'],
    smithing: ['anvil'],
    fishing: ['fish'],
    cooking: ['cauldron'],
    firemaking: ['campfire'],
    woodcutting: ['axe'],
    farming: ['farming'],
    sailing: ['ship'],

    abyssal_sire: ['demon'],
    alchemical_hydra: ['hydra'],
    amoxliatl: ['ice'],
    araxxor: ['araxxor'],
    artio: ['callisto'],
    barrows_chests: ['graves'],
    brutus: ['brutus'],
    bryophyta: ['mossgiant'],
    callisto: ['callisto'],
    calvarion: ['vetion'],
    cerberus: ['cerberus'],
    chambers_of_xeric: ['crystal'],
    chambers_of_xeric_challenge_mode: ['crystal'],
    chaos_elemental: ['magic'],
    chaos_fanatic: ['magic'],
    commander_zilyana: ['shield'],
    corporeal_beast: ['corp'],
    crazy_archaeologist: ['scroll'],
    dagannoth_prime: ['dagannoth'],
    dagannoth_rex: ['dagannoth'],
    dagannoth_supreme: ['dagannoth'],
    deranged_archaeologist: ['scroll'],
    doom_of_mokhaiotl: ['demon'],
    duke_sucellus: ['duke'],
    general_graardor: ['graardor'],
    giant_mole: ['mole'],
    grotesque_guardians: ['gargoyle'],
    hespori: ['hespori'],
    kalphite_queen: ['scarab'],
    king_black_dragon: ['kbd'],
    kraken: ['kraken'],
    kreearra: ['eagle'],
    kril_tsutsaroth: ['demon'],
    lunar_chests: ['moon'],
    mad_angel: ['altar'],
    maggot_king: ['crown'],
    mimic: ['mimic'],
    nex: ['nex'],
    nightmare: ['moon'],
    obor: ['giant'],
    phantom_muspah: ['ice'],
    phosanis_nightmare: ['moon'],
    sarachnis: ['sarachnis'],
    scorpia: ['scorpion'],
    scurrius: ['rat'],
    shellbane_gryphon: ['eagle'],
    skotizo: ['skotizo'],
    sol_heredit: ['helm'],
    spindel: ['spider'],
    tempoross: ['fish'],
    the_corrupted_gauntlet: ['crystal'],
    the_gauntlet: ['crystal'],
    the_hueycoatl: ['hueycoatl'],
    the_leviathan: ['leviathan'],
    the_royal_titans: ['crown'],
    the_whisperer: ['whisperer'],
    theatre_of_blood: ['bat'],
    theatre_of_blood_hard_mode: ['bat'],
    thermonuclear_smoke_devil: ['smokedevil'],
    tombs_of_amascut: ['pyramid'],
    tombs_of_amascut_expert: ['pyramid'],
    tzkal_zuk: ['volcano'],
    tztok_jad: ['volcano'],
    vardorvis: ['greataxe'],
    venenatis: ['spider'],
    vetion: ['vetion'],
    vorkath: ['vorkath'],
    wintertodt: ['campfire'],
    yama: ['demon'],
    zalcano: ['pickaxe'],
    zulrah: ['zulrah'],
};

/** Per type, for a title that says nothing: always the game itself. */
const BY_TYPE = {
    BINGO: ['card', 'drum', 'dabber'],
    SNAKES_LADDERS: ['climb', 'snakeboard', 'ladder'],
    SKILL_RACE: ['podium'],
    DROP_RACE: ['chest'],
    BATTLESHIP: ['ship', 'cannon'],
};

const matcher = (words) => new RegExp(` (?:${words.split('|').sort((a, b) => b.length - a.length).join('|')})(?:e?s)?(?= )`, 'g');
const rules = (words) => Object.entries(words).map(([item, list]) => [matcher(list), item.split(' ')]);
const SURE_RULES = rules(SURE);
const LOOSE_RULES = rules(LOOSE);
// A loose word right before one of these is the subject, whatever else is in the title.
const THEMED_RULES = Object.entries(LOOSE).map(([item, list]) => [new RegExp(` (?:${list})(?= (?:night|hunt|hunting|mass|fest|quiz|contest) )`, 'g'), item.split(' ')]);
const VAGUE_RULES = VAGUE.map(([words, items]) => [matcher(words), items]);

const split = (text) => text.split(/[ |]/);
/** Which objects a word can lead to; empty for words that only fill a title. */
const KNOWN = new Map(split(FILLER).map((word) => [word, new Set()]));
for (const [item, list] of [...Object.entries(SURE), ...Object.entries(LOOSE), ...VAGUE.map(([words, items]) => [items.join(), words])]) {
    for (const word of split(list)) KNOWN.set(word, (KNOWN.get(word) ?? new Set()).add(item));
}
// What a typo or a half word can stand for: the subjects, not the words around them.
const SUBJECTS = [...new Set([...Object.values(SURE), ...VAGUE.map(([words]) => words)].flatMap(split))].filter((word) => word.length >= 6);
// Entries of one word; "sepulchre" stands on its own, "hallowed" only in front of it.
const ALONE = new Set([SURE, LOOSE].flatMap(Object.values).concat(VAGUE.map(([words]) => words), FILLER).flatMap((list) => list.split('|')).filter((entry) => !entry.includes(' ')));
/** Without doubled letters, the most common slip of all: "colloseum", "hallowen". */
const squeeze = (word) => word.replace(/(.)\1/g, '$1');
const SQUEEZED = new Map(Object.values(SURE).flatMap(split).filter((word) => ALONE.has(word) && word.length >= 5).map((word) => [squeeze(word), word]));
const LEFT_ALONE = new Set(split(LEAVE));
const EMOJI_PATTERN = new RegExp(Object.keys(EMOJI).sort((a, b) => b.length - a.length).join('|'), 'g');

/** "K'ril & Friends!" becomes "kril friends". */
function normalise(text) {
    return (text ?? '')
        .replace(EMOJI_PATTERN, (emoji) => ` ${EMOJI[emoji]} `)
        .normalize('NFD')
        .replace(/[\u0300-\u036f'’`]/g, '')
        .toLowerCase()
        .replace(/&/g, ' and ')
        .replace(/[^a-z0-9]+/g, ' ')
        // The game's own name says no more than its type does.
        .replace(/\bsnakes? (?:and |n |en )?ladders?\b/g, '')
        .trim();
}

const isIn = (list, word) => /^\d+$/.test(word) || [word, word.replace(/s$/, ''), word.replace(/es$/, '')].some((form) => list.has(form));

/** Edits between two words, with two swapped letters as one. Gives up above `max`. */
function distance(a, b, max) {
    if (Math.abs(a.length - b.length) > max) return max + 1;

    let before = [];
    let previous = Array.from({ length: b.length + 1 }, (_, i) => i);

    for (let i = 1; i <= a.length; i++) {
        const row = [i];

        for (let j = 1; j <= b.length; j++) {
            row[j] = Math.min(previous[j] + 1, row[j - 1] + 1, previous[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) row[j] = Math.min(row[j], before[j - 2] + 1);
        }

        if (Math.min(...row) > max) return max + 1;
        [before, previous] = [previous, row];
    }

    return previous[b.length];
}

function fixTypo(word) {
    // Short words are too close to each other: "clown" is no "crown".
    const max = word.length >= 10 ? 2 : 1;
    let found = [];
    let best = max;

    for (const candidate of SUBJECTS) {
        if (candidate[0] !== word[0]) continue;
        if (candidate.length === word.length && word.length < 7 && [...candidate].sort().join() !== [...word].sort().join()) continue;

        const d = distance(word, candidate, best);

        if (d < best) [found, best] = [[candidate], d];
        else if (d === best) found.push(candidate);
    }

    if (found.some((w) => ALONE.has(w))) found = found.filter((w) => ALONE.has(w));

    // Two candidates are fine as long as they lead to the same picture.
    const [first] = found;

    return found.every((w) => [...KNOWN.get(w)].join() === [...KNOWN.get(first)].join()) ? first : undefined;
}

/** "toabingo" and "bowlingnight": two words we know, written as one. */
function unglue(word) {
    for (let i = word.length - 3; i >= 3; i--) {
        const parts = [word.slice(0, i), word.slice(i)];

        if (Math.max(i, word.length - i) >= 4 && parts.every((part) => KNOWN.has(part))) return parts.join(' ');
    }
}

/** "fishers" comes from a word we know, "sepulc" is on its way to one. */
function complete(word) {
    const stem = word.replace(/(?:ers?|ing?|ed|y|ies|ish|athon|fest|mania|palooza|ageddon|scape)$/, '');
    if (stem !== word && stem.length >= 4 && KNOWN.has(stem)) return stem;
    if (word.length < 5) return undefined;

    const longer = SUBJECTS.filter((candidate) => candidate.startsWith(word) && word.length >= candidate.length * 0.6);
    const items = new Set(longer.flatMap((candidate) => [...KNOWN.get(candidate)]));

    return items.size === 1 ? longer[0] : undefined;
}

function understand(word) {
    if (isIn(KNOWN, word) || word.length < 4 || LEFT_ALONE.has(word)) return word;

    return unglue(word) ?? SQUEEZED.get(squeeze(word)) ?? (word.length >= 5 ? fixTypo(word) : undefined) ?? complete(word) ?? word;
}

const findFirst = (list, text) => list.find(([pattern]) => text.search(pattern) !== -1)?.[1];

function findLongest(list, text) {
    let best = null;
    let length = 0;

    for (const [pattern, items] of list) {
        for (const [match] of text.matchAll(pattern)) {
            if (match.length > length) [best, length] = [items, match.length];
        }
    }

    return best;
}

/** FNV-1a. A uuid in, the same 32 bits out on the server and in the browser. */
function hash(text) {
    let h = 0x811c9dc5;
    for (let i = 0; i < text.length; i++) h = Math.imul(h ^ text.charCodeAt(i), 0x01000193);
    h = Math.imul(h ^ (h >>> 15), 0x2c1b3c6d);

    return (h ^ (h >>> 13)) >>> 0;
}

const pick = (list, seed) => list[hash(seed) % list.length];

/**
 * `art_title` is the title without the names of the hosts' own clans, which only the server knows.
 *
 * @returns {{item: string, mirrored: boolean}}
 */
export function eventArt({ id, type, title, art_title: artTitle, metric, description }) {
    const seed = String(id ?? title ?? '');
    const words = split(normalise(artTitle ?? title)).map(understand);
    const name = ` ${words.join(' ')} `;
    const noNames = split(words.join(' ')).every((word) => isIn(ALONE, word));
    const items = findLongest(SURE_RULES, name)
        ?? findLongest(noNames ? LOOSE_RULES : THEMED_RULES, name)
        ?? METRICS[metric]
        ?? findFirst(VAGUE_RULES, name)
        ?? findLongest(SURE_RULES, ` ${normalise(description)} `)
        ?? BY_TYPE[type]
        ?? ['trophy'];
    const item = pick(items, `${seed}:item`);

    return {
        item,
        mirrored: !READABLE.has(item) && hash(`${seed}:side`) % 2 === 1,
    };
}

/** What the title is read as, for the tests and for tuning the lists. */
export const readTitle = (title) => split(normalise(title)).map(understand).join(' ');
