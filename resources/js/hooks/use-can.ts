import { usePage } from '@inertiajs/react';
import type { Auth } from '@/types';

/**
 * Admin permission check, e.g. `can('safety.laporan-bahaya.manage')`.
 * Permissions come from config/admin-features.php via auth.user.permissions;
 * the server still enforces them, this only hides controls.
 */
export function useCan(): (permission: string) => boolean {
    const { auth } = usePage<{ auth: Auth }>().props;
    const permissions = (auth?.user?.permissions as string[] | undefined) ?? [];

    return (permission: string) => permissions.includes(permission);
}
