import { existsSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { eventArt, ITEMS, readTitle } from '@/Support/eventArt';
import files from '@/event-art.json';
import en from '../../lang/en.json';

const art = (event) => eventArt({ id: 'a', type: 'BINGO', ...event }).item;

describe('event art', () => {
    it('has a file for every object', () => {
        expect(Object.keys(files).sort()).toEqual([...ITEMS].sort());
        for (const path of Object.values(files)) expect(existsSync(`public${path}`), path).toBe(true);
    });

    it.each([
        ['Bowling night', 'bowling'],
        ['Clan Birthday Bingo', 'cake'],
        ['Christmas Event', 'tree'],
        ['Barrows Rush', 'graves'],
        ["K'ril & friends", 'demon'],
        ['Wintertodt Weekend', 'campfire'],
        ['King Black Dragon mass', 'kbd'],
        ['Giant Mole Monday', 'mole'],
        ['TOA learners', 'pyramid'],
        ['Fishing Championship', 'fish'],
    ])('reads %s as %s', (title, item) => {
        expect(art({ title })).toBe(item);
    });

    it.each([
        ['ToA', 'pyramid'],
        ['CoX CM race', 'crystal'],
        ['tob trio', 'bat'],
        ['KBD kc', 'kbd'],
        ['GOTR week', 'rune'],
        ['Vorcath weekend', 'vorkath'],
        ['Zulra race', 'zulrah'],
        ['Tilerace 4', 'tiles'],
        ['Spin the wheel', 'wheel'],
        ['Clan Raffle', 'ticket'],
        ['Hide & Seek', 'magnifier'],
        ['Chrismas event', 'tree'],
        ['Hallowen bingo', 'pumpkin'],
        ['Colloseum', 'helm'],
        ['toabingo', 'pyramid'],
        ['BowlingNight', 'bowling'],
        ['Agil course', 'hurdle'],
        ['🎃 bingo', 'pumpkin'],
        ["Bob's Duck Hunt", 'duck'],
    ])('understands %s', (title, item) => {
        expect(art({ title })).toBe(item);
    });

    it.each(['Misfit Toys', 'Misfit Toys Bingo', 'Red Dragons Weekly Bingo', 'Pizza Planet bingo', 'The Lost Pirates event', 'Black Rose bingo'])(
        'sees a name in %s, not a subject',
        (title) => {
            expect(eventArt({ id: 'a', type: 'BINGO', title })).toEqual(eventArt({ id: 'a', type: 'BINGO', title: 'Bingo' }));
        },
    );

    it('reads the title without the clan name when the server found one', () => {
        expect(art({ title: 'Fishing Friends Bowling', art_title: 'Bowling' })).toBe('bowling');
        expect(art({ title: 'Fishing Friends', art_title: '' })).toBe(art({ title: 'Bingo' }));
    });

    it.each(['contact', 'strong', 'compact', 'collective', 'internal', 'colleagues', 'crash'])('leaves the word %s alone', (word) => {
        expect(readTitle(word)).toBe(word);
    });

    it.each([
        ['Fashionscape Contest', ['cape', 'rack', 'mirror', 'boots', 'tophat', 'mannequin']],
        ['Spooned bingo', ['spoon', 'spoons', 'spoonheap', 'spoonbowl', 'spoontrophy']],
    ])('has several pictures for %s', (title, items) => {
        const seen = new Set(Array.from({ length: 100 }, (_, id) => eventArt({ id: `${id}`, title }).item));

        expect([...seen].sort()).toEqual([...items].sort());
    });

    it('only matches whole words', () => {
        expect(art({ title: 'Placeholder', type: 'BATTLESHIP' })).not.toBe('cards');
        expect(art({ title: 'Education', metric: 'mining' })).toBe('pickaxe');
    });

    it('puts the title above the metric, and the metric above a vague title', () => {
        expect(art({ title: 'Bowling night', type: 'SKILL_RACE', metric: 'fishing' })).toBe('bowling');
        expect(art({ title: 'Boss of the Week', type: 'DROP_RACE', metric: 'zulrah' })).toBe('zulrah');
        expect(art({ title: 'Winter bingo', description: 'Bowling comes later' })).not.toBe('bowling');
        expect(art({ title: 'Bingo 4', description: 'Bowling comes later' })).toBe('bowling');
    });

    it('knows every skill and boss', () => {
        for (const key of Object.keys(en).filter((k) => /^(skills|bosses)\.[a-z_]+$/.test(k))) {
            const [kind, metric] = key.split('.');
            const race = { title: 'x', type: kind === 'skills' ? 'SKILL_RACE' : 'DROP_RACE', metric };
            const seen = new Set(Array.from({ length: 30 }, (_, i) => eventArt({ id: `${i}`, ...race }).item));

            expect(seen.size, key).toBeLessThanOrEqual(3);
        }
    });

    it('keeps the picture of one event and varies it between alike events', () => {
        const event = { type: 'BINGO', title: 'Clan Bingo' };
        const seen = new Set(Array.from({ length: 40 }, (_, i) => JSON.stringify(eventArt({ id: `event-${i}`, ...event }))));

        expect(eventArt({ id: 'z', ...event })).toEqual(eventArt({ id: 'z', ...event }));
        expect(seen.size).toBeGreaterThan(3);
    });

    it.each([
        ['BINGO', ['card', 'drum', 'dabber']],
        ['SNAKES_LADDERS', ['climb', 'snakeboard', 'ladder']],
        ['BATTLESHIP', ['ship', 'cannon']],
    ])('shows the game itself when a %s says nothing else', (type, items) => {
        for (const title of ['Misfit Toys', 'Snakes & Ladders', 'Snakes and Ladders #3', 'Weekend event', 'Friday night grind', 'Iron Ravens vs Holy Foxes', '']) {
            for (let i = 0; i < 20; i++) expect(items).toContain(eventArt({ id: `${i}`, type, title }).item);
        }
    });

    it('never mirrors an object with numbers on it', () => {
        for (let i = 0; i < 60; i++) {
            const { item, mirrored } = eventArt({ id: `${i}`, type: 'BINGO', title: 'Bingo' });
            if (item === 'card' || item === 'dabber') expect(mirrored).toBe(false);
        }
    });

    it('copes with an empty event', () => {
        expect(ITEMS).toContain(eventArt({}).item);
    });
});
