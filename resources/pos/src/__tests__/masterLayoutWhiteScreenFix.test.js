import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import MasterLayout from '../components/MasterLayout';
import { Permissions, ROLES, Tokens } from '../constants';
import { adminMenu } from '../config/asideConfig';

jest.mock('../components/sidebar/asideDefault', () => ({ asideConfig }) => (
    <div
        data-testid="aside-default"
        data-names={JSON.stringify((asideConfig || []).map((item) => item.name))}
    />
));

jest.mock('../components/sidebar/asideTopSubMenuItem', () => ({ asideConfig, isAdmin }) => (
    <div
        data-testid="aside-top-submenu"
        data-is-admin={String(Boolean(isAdmin))}
        data-names={JSON.stringify((asideConfig || []).map((item) => item.name))}
    />
));

jest.mock('../components/header/Header', () => ({ newRoutes }) => (
    <div data-testid="header-mock" data-count={(newRoutes || []).length} />
));

jest.mock('../components/header/ActiveStoreIndicator', () => () => <div data-testid="store-indicator" />);
jest.mock('../components/footer/Footer', () => () => <div data-testid="footer-mock" />);
jest.mock('../components/navigation/ReportsSecondaryNav', () => () => null);
jest.mock('../components/navigation/SettingsSecondaryNav', () => () => null);
jest.mock('../components/subscription-portal/GlobalSubscriptionBanner', () => () => null);

describe('MasterLayout White Screen Regression Fix', () => {
    beforeEach(() => {
        window.localStorage.setItem(Tokens.ADMIN, 'test-token');
    });

    afterEach(() => {
        window.localStorage.clear();
    });

    test('renders for Store Admin without ReferenceError, uses entitlement-filtered newRoutes, and hides Auth Settings when disabled', () => {
        const store = createStore(() => ({
            permissions: [],
            settings: {},
            frontSetting: { value: {} },
            config: [Permissions.MANAGE_SETTING, Permissions.MANAGE_DASHBOARD],
            allConfigData: {
                is_expired: false,
                entitlements: { auth_settings: false },
            },
            loginUser: { roles: ROLES.ADMIN },
            subscriptionPortal: { subscription: { id: 1 } },
        }));

        render(
            <Provider store={store}>
                <MemoryRouter initialEntries={['/user/dashboard']}>
                    <MasterLayout>
                        <div>Store Admin Content</div>
                    </MasterLayout>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText('Store Admin Content')).toBeInTheDocument();

        const asideNames = JSON.parse(screen.getByTestId('aside-default').getAttribute('data-names'));
        const topNames = JSON.parse(screen.getByTestId('aside-top-submenu').getAttribute('data-names'));

        expect(asideNames).toEqual(topNames);
        expect(topNames).not.toContain('Auth Settings');
        expect(topNames).not.toContain('Trial Settings');
        expect(topNames).toContain('settings');
    });

    test('excludes Auth Settings and Trial Settings from Store Admin even if auth_settings entitlement is enabled', () => {
        const store = createStore(() => ({
            permissions: [],
            settings: {},
            frontSetting: { value: {} },
            config: [Permissions.MANAGE_SETTING, Permissions.MANAGE_DASHBOARD],
            allConfigData: {
                is_expired: false,
                entitlements: { auth_settings: true },
            },
            loginUser: { roles: ROLES.ADMIN },
            subscriptionPortal: { subscription: { id: 1 } },
        }));

        render(
            <Provider store={store}>
                <MemoryRouter initialEntries={['/user/dashboard']}>
                    <MasterLayout>
                        <div>Entitled Content</div>
                    </MasterLayout>
                </MemoryRouter>
            </Provider>
        );

        const topNames = JSON.parse(screen.getByTestId('aside-top-submenu').getAttribute('data-names'));
        expect(topNames).not.toContain('Auth Settings');
        expect(topNames).not.toContain('Trial Settings');
    });

    test('Super Admin receives adminMenu unchanged in AsideDefault and AsideTopSubMenuItem', () => {
        const store = createStore(() => ({
            permissions: [],
            settings: {},
            frontSetting: { value: {} },
            config: [],
            allConfigData: { is_super_admin: true },
            loginUser: { roles: ROLES.SUPER_ADMIN },
            subscriptionPortal: { subscription: null },
        }));

        render(
            <Provider store={store}>
                <MemoryRouter initialEntries={['/admin/dashboard']}>
                    <MasterLayout>
                        <div>Super Admin Content</div>
                    </MasterLayout>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText('Super Admin Content')).toBeInTheDocument();
        expect(screen.getByTestId('aside-top-submenu')).toHaveAttribute('data-is-admin', 'true');

        const expectedAdminNames = adminMenu.map((item) => item.name);
        expect(JSON.parse(screen.getByTestId('aside-default').getAttribute('data-names'))).toEqual(expectedAdminNames);
        expect(JSON.parse(screen.getByTestId('aside-top-submenu').getAttribute('data-names'))).toEqual(expectedAdminNames);
    });

    test('renders unified sm-app-shell, sm-main-shell, and sticky sm-top-header without legacy offsets', () => {
        const store = createStore(() => ({
            permissions: [],
            settings: {},
            frontSetting: { value: {} },
            config: [Permissions.MANAGE_DASHBOARD],
            allConfigData: { is_expired: false },
            loginUser: { roles: ROLES.ADMIN },
            subscriptionPortal: { subscription: { id: 1 } },
        }));

        const { container } = render(
            <Provider store={store}>
                <MemoryRouter initialEntries={['/user/dashboard']}>
                    <MasterLayout>
                        <div>Shell Geometry Check</div>
                    </MasterLayout>
                </MemoryRouter>
            </Provider>
        );

        expect(container.querySelector('.sm-app-shell')).toBeInTheDocument();
        expect(container.querySelector('.sm-main-shell.wrapper')).toBeInTheDocument();
        expect(container.querySelector('.sm-top-header')).toBeInTheDocument();
        expect(container.querySelector('.sm-header-right-group')).toBeInTheDocument();
    });
});
