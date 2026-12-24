const TRAIL_COLORS = ['--color-sky-400', '--color-amber-400', '--color-fuchsia-400', '--color-lime-400', '--color-orange-400', '--color-violet-400', '--color-teal-300', '--color-rose-400'].map((name) => `var(${name})`);

export const trailColor = (index) => TRAIL_COLORS[index % TRAIL_COLORS.length];
