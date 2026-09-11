import { usePage } from '@inertiajs/react';

/**
 * Slug of the team the user is working in, for Wayfinder `{current_team}` routes.
 */
export function useCurrentTeamSlug(): string {
    const { currentTeam } = usePage().props;

    return currentTeam?.slug ?? '';
}
