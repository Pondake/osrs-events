import { trans } from 'laravel-vue-i18n';

/** The last entry of a team select: make one instead of picking one. */
export const CREATE_TEAM = 'create-team';

export const teamItems = (teams, canCreate = true) => [
    // Two teams called "Main" from different clans are otherwise the same row twice.
    ...(teams.length ? [teams.map((team) => ({ label: team.guild_name ? `${team.name} · ${team.guild_name}` : team.name, value: team.id }))] : []),
    ...(canCreate ? [[{ label: trans('teams.create_team'), value: CREATE_TEAM, icon: 'i-lucide-plus' }]] : []),
];

/** What a page without its own team choice passes on. */
export const NO_TEAM_ENTRY = Object.freeze({ hostAssigns: false, playersPick: false, canChange: false, current: null, choices: [] });
