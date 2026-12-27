/**
 * Who stands where: an index into `slots` per supporter. Whoever stood somewhere (`before`: id -> [x, z])
 * takes the nearest place, so nobody crosses the fire because somebody else walked in.
 */
export function campPlaces(slots, supporters, before = new Map()) {
    const isClan = (supporter) => supporter.kind === 'clan';
    const all = slots.slice(0, supporters.length).map((_, index) => index);

    // In a crowd the banners go to the back, or they hide the people behind them.
    const crowd = supporters.length > 6;
    const clans = crowd
        ? [...all].sort((a, b) => slots[a].at[1] - slots[b].at[1]).slice(0, supporters.filter(isClan).length)
        : [];
    const fits = (supporter, index) => !crowd || clans.includes(index) === isClan(supporter);

    const places = new Map();
    const free = new Set(all);
    const take = (supporter, index) => {
        places.set(supporter.id, index);
        free.delete(index);
    };

    supporters
        .filter((supporter) => before.has(supporter.id))
        .flatMap((supporter) => {
            const [x, z] = before.get(supporter.id);

            return all
                .filter((index) => fits(supporter, index))
                .map((index) => ({ supporter, index, distance: Math.hypot(slots[index].at[0] - x, slots[index].at[1] - z) }));
        })
        .sort((a, b) => a.distance - b.distance)
        .forEach(({ supporter, index }) => {
            if (!places.has(supporter.id) && free.has(index)) take(supporter, index);
        });

    supporters
        .filter((supporter) => !places.has(supporter.id))
        .forEach((supporter) => take(supporter, [...free].find((index) => fits(supporter, index))));

    return supporters.map((supporter) => places.get(supporter.id));
}
