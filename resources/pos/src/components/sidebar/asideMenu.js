import React, { useEffect, useState } from "react";
import { Link, useLocation } from "react-router-dom";
import {
    ProSidebar,
    SidebarHeader,
    SidebarContent,
    MenuItem,
    Menu,
    SubMenu,
} from "react-pro-sidebar";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faAngleDown, faBars, faSearch, faTimes } from "@fortawesome/free-solid-svg-icons";
import "react-pro-sidebar/dist/css/styles.css";
import {
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import { useIntl } from "react-intl";
import { ROLES, Tokens } from "../../constants";
import { useDispatch, useSelector } from "react-redux";
import { fetchStore } from "../../store/action/storeAction";
import {
    getSharedUnreadCount,
    subscribeUnreadCount,
} from "../notifications/notificationHelpers";

export const isMenuRouteActive = (pathname = "", target = "", extraPaths = []) => {
    if (!pathname) return false;

    const matchesSingle = (candidate) => {
        if (!candidate || typeof candidate !== "string") return false;
        if (candidate === "/user/sales" && pathname.startsWith("/user/sales/return")) {
            return false;
        }
        if (candidate === "/user/purchases" && pathname.startsWith("/user/purchases/return")) {
            return false;
        }
        if (candidate === "/user/sale-return" && pathname.startsWith("/user/sales/return")) {
            return true;
        }
        if (candidate === "/user/purchase-return" && pathname.startsWith("/user/purchases/return")) {
            return true;
        }
        if (candidate === "/user/warehouses" && pathname.startsWith("/user/warehouse/")) {
            return true;
        }
        if (candidate === "/user/report/report-stock" && pathname.startsWith("/user/report/report-detail-stock")) {
            return true;
        }
        if (candidate === "/user/report/customers" && pathname.startsWith("/user/report/customers/details")) {
            return true;
        }
        if (candidate === "/user/report/suppliers" && pathname.startsWith("/user/report/suppliers/details")) {
            return true;
        }
        return pathname === candidate || pathname.startsWith(candidate + "/");
    };

    if (matchesSingle(target)) {
        return true;
    }
    return (extraPaths || []).some((p) => matchesSingle(p));
};

const AsideMenu = (props) => {
    const {
        asideConfig,
        frontSetting,
        isResponsiveMenu,
        menuClick,
        menuIconClick,
        isMenuCollapse,
    } = props;

    const location = useLocation();
    const dispatch = useDispatch();
    const intl = useIntl();
    const [searchTerm, setSearchTerm] = useState("");
    const [openSubMenus, setOpenSubMenus] = useState({});
    const [collapsedGroups, setCollapsedGroups] = useState({});
    const toggleGroup = (groupName) => {
        setCollapsedGroups((prev) => ({
            ...prev,
            [groupName]: !prev[groupName],
        }));
    };
    const updatedLanguage = localStorage.getItem(Tokens.UPDATED_LANGUAGE);
    const { loginUser } = useSelector((state) => state);
    const [unreadNotificationCount, setUnreadNotificationCount] = useState(() =>
        getSharedUnreadCount()
    );

    useEffect(() => {
        const unsubscribe = subscribeUnreadCount((count) => {
            setUnreadNotificationCount(count);
        });
        const handleSync = (e) => {
            if (typeof e?.detail?.unreadCount === "number") {
                setUnreadNotificationCount(e.detail.unreadCount);
            }
        };
        window.addEventListener("stockmate:notifications-sync", handleSync);
        return () => {
            unsubscribe();
            window.removeEventListener("stockmate:notifications-sync", handleSync);
        };
    }, []);

    useEffect(() => {
        updateMenu();
    }, [updatedLanguage]);

    // ar MenuHendling
    const updateMenu = () => {
        if (updatedLanguage === "ar") {
            var content = document.getElementsByClassName("pro-arrow-wrapper");
            for (let index = 0; index < content.length; index++) {
                content[index].style.textAlign = "end";
            }
        }
    };

    useEffect(() => {
        if (loginUser?.roles != ROLES.SUPER_ADMIN) {
            dispatch(fetchStore());
        }
    }, []);

    // search-bar handling
    const formatTitleText = (title) => {
        if (!title) return "";
        try {
            return intl
                .formatMessage({ id: `${title}`, defaultMessage: `${title}` })
                .toLowerCase();
        } catch {
            return String(title).toLowerCase();
        }
    };

    const filterMenu = (menuList, query) => {
        const normalized = (query || "").trim().toLowerCase();
        if (!normalized) {
            return menuList;
        }
        return (menuList || []).reduce((acc, post) => {
            if (!post) return acc;
            const parentMatches = formatTitleText(post.title).includes(normalized);
            if (Array.isArray(post.newRoute) && post.newRoute.length > 0) {
                const matchingChildren = parentMatches
                    ? post.newRoute
                    : post.newRoute.filter((sub) =>
                          formatTitleText(sub.title).includes(normalized)
                      );
                if (matchingChildren.length > 0) {
                    acc.push({ ...post, newRoute: matchingChildren });
                }
                return acc;
            }
            if (Array.isArray(post.subTitles) && post.subTitles.length > 0) {
                const subMatches = post.subTitles.some((sub) =>
                    formatTitleText(sub.title).includes(normalized)
                );
                if (parentMatches || subMatches) {
                    acc.push(post);
                }
                return acc;
            }
            if (parentMatches) {
                acc.push(post);
            }
            return acc;
        }, []);
    };

    const filteredMenu = filterMenu(asideConfig, searchTerm);

    // Sync active SubMenu open state cleanly via React state (no DOM listener leaks)
    useEffect(() => {
        const activeSubKeys = {};
        (asideConfig || []).forEach((item) => {
            if (!item || !Array.isArray(item.newRoute) || item.newRoute.length === 0) {
                return;
            }
            const subKey = item.name || item.to || item.title;
            const isSubActive = item.newRoute.some((sub) =>
                isMenuRouteActive(location.pathname, sub.to, [sub.path].filter(Boolean))
            );
            if (isSubActive) {
                activeSubKeys[subKey] = true;
            }
        });
        if (Object.keys(activeSubKeys).length > 0) {
            setOpenSubMenus((prev) => ({ ...prev, ...activeSubKeys }));
        }
    }, [location.pathname, asideConfig]);

    useEffect(() => {
        if (!isResponsiveMenu) return undefined;
        const onKeyDown = (event) => {
            if (event.key === "Escape") {
                menuClick();
            }
        };
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [isResponsiveMenu, menuClick]);

    return (
        <>
            <ProSidebar
                collapsed={isMenuCollapse}
                aria-label="Primary navigation"
                role={isResponsiveMenu ? "dialog" : undefined}
                aria-modal={isResponsiveMenu ? "true" : undefined}
                className={`${
                    isResponsiveMenu === true ? "open-menu" : "hide-menu"
                } aside-menu-container`}
            >
                <SidebarHeader className="aside-menu-container__aside-logo flex-column-auto sm-sidebar-header-wrap">
                    <div className="sm-sidebar-brand-bar">
                        {!isMenuCollapse && (
                            <a
                                href="/"
                                className="sm-sidebar-brand-link"
                                aria-label="StockMate"
                            >
                                <img
                                    src="/images/logo/logo-black.webp"
                                    className="sm-sidebar-brand-logo"
                                    alt="StockMate"
                                />
                            </a>
                        )}
                        <button
                            type="button"
                            onClick={(e) => menuIconClick(e)}
                            className="btn p-0 fs-1 aside-menu-container__aside-menubar d-xl-block d-none sidebar-btn border-0 sm-sidebar-collapse-btn"
                            aria-label="Toggle sidebar"
                        >
                            <FontAwesomeIcon
                                icon={faBars}
                                className="sm-sidebar-collapse-icon"
                            />
                        </button>
                        <button
                            type="button"
                            onClick={menuClick}
                            className="btn p-0 fs-4 d-xl-none border-0 sm-sidebar-mobile-close"
                            aria-label="Close navigation menu"
                        >
                            <FontAwesomeIcon
                                icon={faTimes}
                                className="sm-sidebar-collapse-icon"
                            />
                        </button>
                    </div>

                </SidebarHeader>
                <SidebarContent className="sidebar-scrolling">
                    <div
                        className={`d-flex position-relative aside-menu-container__aside-search search-control ${
                            isMenuCollapse ? "d-none" : ""
                        } py-3 mt-1`}
                    >
                        <div className="position-relative d-flex w-100">
                            <input
                                className={`form-control ps-8 ${
                                    isMenuCollapse ? "d-none" : ""
                                }`}
                                type="search"
                                id="search"
                                placeholder={placeholderText(
                                    "dataTable.searchBar.placeholder.label"
                                )}
                                aria-label="Search"
                                onChange={(e) => setSearchTerm(e.target.value)}
                            />
                            <span className="position-absolute d-flex align-items-center top-0 bottom-0 left-0 text-gray-600 ms-3">
                                <FontAwesomeIcon icon={faSearch} />
                            </span>
                        </div>
                    </div>
                    <Menu>
                        {filteredMenu.length ? (
                            filteredMenu.map((mainItems, index) => {
                                if (loginUser.roles !== ROLES.ADMIN && mainItems.name === "store") return null;
                                if (loginUser.roles !== ROLES.ADMIN && mainItems.name === "payment-methods") return null;

                                const prevGroup = index > 0 ? filteredMenu[index - 1]?.group : null;
                                const showGroupHeader =
                                    Boolean(mainItems.group) &&
                                    mainItems.group !== prevGroup &&
                                    !isMenuCollapse &&
                                    !searchTerm;
                                const isGroupCollapsed =
                                    Boolean(mainItems.group) &&
                                    !isMenuCollapse &&
                                    !searchTerm &&
                                    Boolean(collapsedGroups[mainItems.group]);

                                const subMenuKey = mainItems.name || mainItems.to || mainItems.title;
                                const isSubMenuActive = Boolean(
                                    mainItems?.newRoute &&
                                        mainItems.newRoute.some((sub) =>
                                            isMenuRouteActive(location.pathname, sub.to, [
                                                sub.path,
                                                ...(sub.items ? sub.items.map((i) => i.to) : []),
                                            ])
                                        )
                                );
                                const isSubMenuOpen = Boolean(searchTerm.trim()) || Boolean(openSubMenus[subMenuKey]);

                                const itemNode = mainItems.newRoute ? (
                                    <SubMenu
                                        key={subMenuKey || index}
                                        title={intl.formatMessage({
                                            id: `${mainItems.title}`,
                                            defaultMessage: mainItems.title,
                                        })}
                                        open={isMenuCollapse ? undefined : isSubMenuOpen}
                                        onOpenChange={(nextOpen) =>
                                            setOpenSubMenus((prev) => ({
                                                ...prev,
                                                [subMenuKey]: nextOpen,
                                            }))
                                        }
                                        className={
                                            isSubMenuActive
                                                ? "pro-active-sub myDIV"
                                                : "myDIV"
                                        }
                                        icon={mainItems.fontIcon}
                                    >
                                        {mainItems.newRoute.map(
                                            (subMainItems, subIndex) => {
                                                return (
                                                    <MenuItem
                                                        key={subMainItems.to || subIndex}
                                                        icon={
                                                            subMainItems.fontIcon
                                                        }
                                                        className={`${
                                                            isMenuCollapse ===
                                                            false
                                                                ? subMainItems.class
                                                                : ""
                                                        } flex-column`}
                                                        active={isMenuRouteActive(
                                                            location.pathname,
                                                            subMainItems.to,
                                                            [
                                                                subMainItems.path,
                                                                subMainItems.privacyDetail,
                                                                subMainItems.refundDetail,
                                                            ].filter(Boolean)
                                                        )}
                                                    >
                                                        <Link
                                                            to={subMainItems.to}
                                                        >
                                                            {intl.formatMessage(
                                                                {
                                                                    id: `${subMainItems.title}`,
                                                                    defaultMessage: subMainItems.title,
                                                                }
                                                            )}
                                                        </Link>
                                                    </MenuItem>
                                                );
                                            }
                                        )}
                                    </SubMenu>
                                ) : (
                                    mainItems.to !== "/user/pos" && (
                                        <MenuItem
                                            key={mainItems.to || index}
                                            icon={mainItems.fontIcon}
                                            className={`${
                                                isMenuCollapse === false
                                                    ? mainItems.class
                                                    : ""
                                            } flex-column`}
                                            active={isMenuRouteActive(
                                                location.pathname,
                                                mainItems.to,
                                                [
                                                    mainItems.path,
                                                    mainItems.mailSettingsPath,
                                                    mainItems.paymentSettingsPath,
                                                    mainItems.partnersPath,
                                                    mainItems.whyChoosUsPath,
                                                    mainItems.testimonialsPath,
                                                    mainItems.faqsPath,
                                                    mainItems.featurePath,
                                                    mainItems.stepPath,
                                                    mainItems.pagesPath,
                                                    mainItems.termsPath,
                                                    mainItems.privacyPath,
                                                    mainItems.refundPath,
                                                ].filter(Boolean)
                                            )}
                                        >
                                            <Link
                                                to={mainItems.to}
                                                className={
                                                    mainItems.isNotifications
                                                        ? "d-flex align-items-center justify-content-between w-100 sm-sidebar-notif-link"
                                                        : undefined
                                                }
                                            >
                                                <span>
                                                    {intl.formatMessage({
                                                        id: `${mainItems.title}`,
                                                        defaultMessage: mainItems.title,
                                                    })}
                                                </span>
                                                {mainItems.isNotifications &&
                                                    unreadNotificationCount > 0 && (
                                                        <span
                                                            className="badge rounded-pill bg-danger sm-sidebar-notif-badge"
                                                            data-testid="sidebar-notif-unread-badge"
                                                        >
                                                            {unreadNotificationCount > 99
                                                                ? "99+"
                                                                : unreadNotificationCount}
                                                        </span>
                                                    )}
                                            </Link>
                                        </MenuItem>
                                    )
                                );

                                return (
                                    <React.Fragment key={index}>
                                        {showGroupHeader && (
                                            <button
                                                type="button"
                                                className="sm-sadmin-nav-group"
                                                aria-expanded={!isGroupCollapsed}
                                                onClick={() => toggleGroup(mainItems.group)}
                                            >
                                                <span>{mainItems.group}</span>
                                                <FontAwesomeIcon
                                                    icon={faAngleDown}
                                                    style={{
                                                        transform: isGroupCollapsed ? "rotate(-90deg)" : "rotate(0deg)",
                                                        transition: "transform 0.15s ease",
                                                    }}
                                                />
                                            </button>
                                        )}
                                        {!isGroupCollapsed && itemNode}
                                    </React.Fragment>
                                );
                            })
                        ) : (
                            <div className="text-center">
                                {getFormattedMessage("side-menu.empty.message")}
                            </div>
                        )}
                    </Menu>
                </SidebarContent>
            </ProSidebar>

            <div
                className={`${
                    isResponsiveMenu === true && "bg-overlay d-block"
                }`}
                onClick={menuClick}
            />
        </>
    );
};

export default AsideMenu;
