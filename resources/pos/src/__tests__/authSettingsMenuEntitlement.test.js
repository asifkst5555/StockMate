import { prepareUserMenuRoutes, adminMenu } from '../config/asideConfig';
import { Permissions, ROLES } from '../constants';

describe('Auth Settings Menu Visibility & Entitlement Synchronization', () => {
    const basePermissions = [
        Permissions.MANAGE_SETTING,
        Permissions.MANAGE_REPORTS,
        Permissions.MANAGE_DASHBOARD,
    ];

    test('1. Auth Settings is hidden from Store Admin when entitlement is disabled or missing', () => {
        const routes = prepareUserMenuRoutes(
            basePermissions,
            { is_expired: false, entitlements: { auth_settings: false } },
            { roles: ROLES.ADMIN }
        );

        expect(routes.some((r) => r.name === 'Auth Settings')).toBe(false);
        expect(routes.some((r) => r.name === 'Trial Settings')).toBe(false);
        // Other Platform Configuration items remain unaffected
        expect(routes.some((r) => r.name === 'settings')).toBe(true);
        expect(routes.some((r) => r.name === 'store')).toBe(true);
    });

    test('2. Auth Settings is visible to authorized Store Admin when entitlement is enabled', () => {
        const routes = prepareUserMenuRoutes(
            basePermissions,
            { is_expired: false, entitlements: { auth_settings: true } },
            { roles: ROLES.ADMIN }
        );

        expect(routes.some((r) => r.name === 'Auth Settings')).toBe(true);
    });

    test('3. Auth Settings is hidden when manage_setting permission is missing', () => {
        const routes = prepareUserMenuRoutes(
            [Permissions.MANAGE_DASHBOARD],
            { is_expired: false, entitlements: { auth_settings: true } },
            { roles: ROLES.ADMIN }
        );

        expect(routes.some((r) => r.name === 'Auth Settings')).toBe(false);
    });

    test('4. Auth Settings is hidden when subscription is expired', () => {
        const routes = prepareUserMenuRoutes(
            basePermissions,
            { is_expired: true, entitlements: { auth_settings: true } },
            { roles: ROLES.ADMIN }
        );

        expect(routes.some((r) => r.name === 'Auth Settings')).toBe(false);
    });

    test('5. Super Admin retains Auth Settings in adminMenu', () => {
        expect(adminMenu.some((r) => r.to === '/admin/auth-settings')).toBe(true);
    });
});
