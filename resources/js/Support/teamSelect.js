import { trans } from 'laravel-vue-i18n';

/** The last entry of a team select: make one instead of picking one. */
export const CREATE_TEAM = 'create-team';

export const teamItems = (teams) => [
    // Two teams called "Main" from different clans are otherwise the same row twice.
    ...(teams.length ? [teams.map((team) => ({ label: team.guild_name ? `${team.name} · ${team.guild_name}` : team.name, value: team.id }))] : []),
    [{ label: trans('teams.create_team'), value: CREATE_TEAM, icon: 'i-lucide-plus' }],
];
