import React, { useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import {
    ProSidebar,
    SidebarHeader,
    SidebarContent,
    MenuItem,
    Menu,
    SubMenu,
} from "react-pro-sidebar";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faAngleDown, faBars, faCheck, faSearch, faStore, faTimes } from "@fortawesome/free-solid-svg-icons";
import "react-pro-sidebar/dist/css/styles.css";
import {
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import { useIntl } from "react-intl";
import { ROLES, Tokens } from "../../constants";
import { useDispatch, useSelector } from "react-redux";
import { changeStore, fetchStore } from "../../store/action/storeAction";
import { Dropdown } from "react-bootstrap";
import {
    getSharedUnreadCount,
    subscribeUnreadCount,
} from "../notifications/notificationHelpers";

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
    const navigate = useNavigate();
    const dispatch = useDispatch();
    const intl = useIntl();
    const { id } = useParams();
    const [searchTerm, setSearchTerm] = useState("");
    const [collapsedGroups, setCollapsedGroups] = useState({});
    const toggleGroup = (groupName) => {
        setCollapsedGroups((prev) => ({
            ...prev,
            [groupName]: !prev[groupName],
        }));
    };
    const updatedLanguage = localStorage.getItem(Tokens.UPDATED_LANGUAGE);
    const { loginUser, stores } = useSelector(state => state)
    const [selectedStore, setSelectedStore] = useState(null);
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
        if(loginUser?.roles != ROLES.SUPER_ADMIN ) {
            dispatch(fetchStore());
        }
    },[])

    useEffect(() => {
        if (stores.length > 0) {
            setSelectedStore(stores?.find((store) => store?.attributes?.active));
        }
    }, [stores, selectedStore]);

    const handleStore = (store) => {
        dispatch(changeStore(store.id, {tenant_id: store?.attributes?.tenant_id, name: store?.attributes?.name}, setSelectedStore, navigate));
    }

    // search-bar handling
    const filterMenu = (asideConfig, searchTerm) => {
        if (!searchTerm) {
            return asideConfig;
        }
        return asideConfig.filter((post) => {
            if (post.newRoute || post.subTitles) {
                if (post.newRoute) {
                    const allrouth = post.newRoute.map((posts) => {
                        const postName = intl
                            .formatMessage({ id: `${posts.title}`, defaultMessage: posts.title })
                            .toLowerCase();
                        return postName.includes(searchTerm.toLowerCase());
                    });
                    return allrouth.includes(true);
                } else {
                    const allrouth = post.subTitles.map((posts) => {
                        const postName = intl
                            .formatMessage({ id: `${posts.title}`, defaultMessage: posts.title })
                            .toLowerCase();
                        return postName.includes(searchTerm.toLowerCase());
                    });
                    return allrouth.includes(true);
                }
            } else {
                const postName = intl
                    .formatMessage({ id: `${post.title}`, defaultMessage: post.title })
                    .toLowerCase();
                return postName.includes(searchTerm.toLowerCase());
            }
        });
    };

    const filteredMenu = filterMenu(asideConfig, searchTerm);

    // side sub-menu handling
    useEffect(() => {
        if (filteredMenu) {
            var element = document.getElementsByClassName("myDIV");
            var content = document.getElementsByClassName("pro-item-content");
            var arrow = document.getElementsByClassName("pro-arrow-wrapper");
            filteredMenu.map((SubMenus) => {
                for (let index = 0; index < element.length; index++) {
                    if (SubMenus.newRoute && searchTerm.length > 0) {
                        element[index].lastChild.classList.remove("closed");
                        element[index].lastChild.style.height = "auto";
                        element[index].classList.add("open");
                        if (updatedLanguage === "ar") {
                            arrow[index].style.textAlign = "end";
                        }
                    } else {
                        if (!searchTerm) {
                            element[index].lastChild.classList.add("closed");
                            element[index].classList.remove("open");
                            if (updatedLanguage === "ar") {
                                arrow[index].style.textAlign = "end";
                            }
                        }
                    }
                }
                for (let index = 0; index < content.length; index++) {
                    if (SubMenus.newRoute && searchTerm.length) {
                        const postName =
                            content[index].children[0]?.innerText.toLowerCase();
                        if (postName !== undefined) {
                            if (
                                postName.includes(searchTerm.toLowerCase()) ===
                                    true ||
                                postName === "reports"
                            ) {
                                const hideElement =
                                    content[index].firstChild.parentElement
                                        .parentElement.parentElement;
                                hideElement.classList.remove("notShow");
                                hideElement.classList.add("d-flex");
                            } else {
                                const hideElement =
                                    content[index].firstChild.parentElement
                                        .parentElement.parentElement;
                                hideElement.classList.remove("d-flex");
                                hideElement.classList.add("notShow");
                            }
                        }
                    } else {
                        if (!searchTerm) {
                            const showElement =
                                content[index].parentElement.parentElement;
                            showElement.classList.remove("notShow");
                        }
                    }
                }
            });
        }
    }, [filteredMenu && searchTerm.length]);

    // default open side-menu handling
    useEffect(() => {
        var content = document.getElementsByClassName("pro-item-content");
        var element = document.getElementsByClassName("myDIV");
        for (let index = 0; index < content.length; index++) {
            const hideElementOne =
                content[index].firstChild.parentElement.parentElement
                    .parentElement;
            if (
                hideElementOne.classList.value.includes(
                    "pro-menu-item d-flex flex-column active"
                )
            ) {
                let closedElement =
                    hideElementOne.parentElement.parentElement.parentElement;
                closedElement.classList.add("openMenu");
                let activeElementOne = closedElement.parentElement;
                activeElementOne.classList.add("pro-active-sub");
            }
        }
        for (let index = 0; index < element.length; index++) {
            if (element[index].classList.value.includes("pro-active-sub")) {
                let closeMenu = element[index].firstChild.lastChild.firstChild;
                if (updatedLanguage === "ar") {
                    closeMenu.style.transform = "rotate(-45deg)";
                } else {
                    closeMenu.style.transform = "rotate(45deg)";
                }
                element[index].addEventListener("click", () => {
                    let opneElement = element[index].lastChild;
                    if (
                        opneElement.classList.value.includes(
                            "closed openMenu transitioning"
                        ) ||
                        opneElement.classList.value.includes(
                            "openMenu transitioning closed"
                        ) ||
                        opneElement.classList.value.includes(
                            "transitioning openMenu closed"
                        )
                    ) {
                        opneElement.classList.toggle("closeMenu", "closeMenu");
                        opneElement.classList.toggle("openMenu", "");
                        if (updatedLanguage === "ar") {
                            closeMenu.style.transform = "rotate(45deg)";
                        } else {
                            closeMenu.style.transform = "rotate(-45deg)";
                        }
                    } else {
                        if (updatedLanguage === "ar") {
                            closeMenu.style.transform = "rotate(-45deg)";
                        } else {
                            closeMenu.style.transform = "rotate(45deg)";
                        }
                        opneElement.classList.toggle("closeMenu", "");
                        opneElement.classList.toggle("openMenu", "openMenu");
                        opneElement.classList.add("closed");
                    }
                });
            }
        }
    }, [location.pathname]);

    return (
        <>
            <ProSidebar
                collapsed={isMenuCollapse}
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

                    {loginUser?.roles != ROLES.SUPER_ADMIN && !isMenuCollapse && (
                        <div className="sm-sidebar-store-bar">
                            <Dropdown className="sm-sidebar-store-dropdown store-dropdown w-100">
                                <Dropdown.Toggle
                                    as="button"
                                    type="button"
                                    id="store-dropdown"
                                    className="sm-sidebar-store-toggle"
                                    title={selectedStore ? selectedStore?.attributes?.name : ""}
                                    aria-label={
                                        selectedStore?.attributes?.name
                                            ? `${getFormattedMessage("store.header.name.title")}: ${selectedStore.attributes.name}`
                                            : getFormattedMessage("store.header.name.title")
                                    }
                                >
                                    <span className="sm-sidebar-store-icon" aria-hidden="true">
                                        <FontAwesomeIcon icon={faStore} />
                                    </span>
                                    <span className="sm-sidebar-store-copy">
                                        <span className="sm-sidebar-store-label">
                                            {getFormattedMessage("store.header.name.title")}
                                        </span>
                                        <span className="sm-sidebar-store-name store-name">
                                            {selectedStore ? selectedStore?.attributes?.name : ""}
                                        </span>
                                    </span>
                                    <span className="sm-sidebar-store-chevron" aria-hidden="true">
                                        <FontAwesomeIcon icon={faAngleDown} />
                                    </span>
                                </Dropdown.Toggle>

                                <Dropdown.Menu className="sm-sidebar-store-menu">
                                    <div className="sm-sidebar-store-menu-head">
                                        {getFormattedMessage("store.header.name.title")}
                                    </div>
                                    {stores
                                        .filter((store) => store.attributes.status == 1)
                                        .map((store, index) => {
                                            const isSelected = selectedStore?.id == store.id;
                                            return (
                                                <Dropdown.Item
                                                    key={store.id || index}
                                                    as="button"
                                                    type="button"
                                                    onClick={() => handleStore(store)}
                                                    className={`sm-sidebar-store-item${isSelected ? " is-active" : ""}`}
                                                    active={false}
                                                    title={store.attributes.name}
                                                >
                                                    <span className="sm-sidebar-store-item-name">
                                                        {store.attributes.name}
                                                    </span>
                                                    {isSelected && (
                                                        <span className="sm-sidebar-store-item-check" aria-hidden="true">
                                                            <FontAwesomeIcon icon={faCheck} />
                                                        </span>
                                                    )}
                                                </Dropdown.Item>
                                            );
                                        })}
                                </Dropdown.Menu>
                            </Dropdown>
                        </div>
                    )}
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

                                const itemNode = mainItems.newRoute ? (
                                    <SubMenu
                                        key={index}
                                        title={intl.formatMessage({
                                            id: `${mainItems.title}`,
                                        })}
                                        className={
                                            (mainItems?.subPath &&
                                                Object.values(mainItems.subPath).some(
                                                    (p) => location.pathname === p || (p && location.pathname.startsWith(p))
                                                )) ||
                                            (mainItems?.newRoute &&
                                                mainItems.newRoute.some(
                                                    (sub) =>
                                                        location.pathname === sub.to ||
                                                        location.pathname === sub.path ||
                                                        (sub.to && location.pathname.startsWith(sub.to))
                                                ))
                                                ? "pro-active-sub myDIV"
                                                : "myDIV"
                                        }
                                        icon={mainItems.fontIcon}
                                    >
                                        {mainItems.newRoute.map(
                                            (subMainItems, index) => {
                                                return (
                                                    <MenuItem
                                                        key={index}
                                                        icon={
                                                            subMainItems.fontIcon
                                                        }
                                                        className={`${
                                                            isMenuCollapse ===
                                                            false
                                                                ? subMainItems.class
                                                                : ""
                                                        } flex-column`}
                                                        active={
                                                            location.pathname ===
                                                                subMainItems.to ||
                                                            location.pathname ===
                                                                subMainItems.path ||
                                                            location.pathname.includes(
                                                                subMainItems.to
                                                            ) ||
                                                            location.pathname ===
                                                                subMainItems.stockPath ||
                                                            location.pathname ===
                                                                subMainItems.productPath ||
                                                            location.pathname ===
                                                                subMainItems.purchasePath ||
                                                            location.pathname ===
                                                                subMainItems.topSellingPath ||
                                                            location.pathname ===
                                                                subMainItems.productQuantityAlertPath ||
                                                            location.pathname ===
                                                                subMainItems.stockDetailPath +
                                                                    "/" +
                                                                    id
                                                        }
                                                    >
                                                        <Link
                                                            to={subMainItems.to}
                                                        >
                                                            {intl.formatMessage(
                                                                {
                                                                    id: `${subMainItems.title}`,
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
                                            key={index}
                                            icon={mainItems.fontIcon}
                                            className={`${
                                                isMenuCollapse === false
                                                    ? mainItems.class
                                                    : ""
                                            } flex-column`}
                                            active={
                                                location.pathname ===
                                                    mainItems.to ||
                                                location.pathname ===
                                                    mainItems.path ||
                                                location.pathname ===
                                                    mainItems.mailSettingsPath ||
                                                location.pathname ===
                                                    mainItems.paymentSettingsPath ||
                                                location.pathname ===
                                                    mainItems.partnersPath ||
                                                location.pathname ===
                                                    mainItems.whyChoosUsPath ||
                                                location.pathname ===
                                                    mainItems.testimonialsPath ||
                                                location.pathname ===
                                                    mainItems.faqsPath ||
                                                location.pathname ===
                                                    mainItems.featurePath ||
                                                location.pathname ===
                                                    mainItems.stepPath ||
                                                location.pathname ===
                                                    mainItems.pagesPath ||
                                                location.pathname ===
                                                    mainItems.prefixesPath ||
                                                location.pathname ===
                                                    mainItems.receiptSettingsPath ||
                                                location.pathname ===
                                                    mainItems.taxesPath ||
                                                location.pathname ===
                                                    mainItems.posSettingsPath ||
                                                location.pathname ===
                                                    mainItems.profitLossReportPath ||
                                                location.pathname.includes(
                                                    mainItems.to
                                                ) ||
                                                location.pathname ===
                                                    mainItems.stockPath ||
                                                location.pathname ===
                                                    mainItems.pagesPath ||
                                                location.pathname ===
                                                    mainItems.termsPath ||
                                                location.pathname ===
                                                    mainItems.privacyPath ||
                                                location.pathname ===
                                                    mainItems.refundPath ||
                                                location.pathname ===
                                                    mainItems.productPath ||
                                                location.pathname ===
                                                    mainItems.purchasePath ||
                                                location.pathname ===
                                                    mainItems.topSellingPath ||
                                                location.pathname ===
                                                    mainItems.productQuantityAlertPath ||
                                                location.pathname ===
                                                    mainItems.supplierReportPath ||
                                                location.pathname ===
                                                    mainItems.customerReportPath ||
                                                location.pathname ===
                                                    mainItems.bestCustomerReportPath ||
                                                location.pathname ===
                                                    mainItems.registerReportPath ||
                                                location.pathname ===
                                                    mainItems.supplierReportDetailsPath +
                                                        "/" +
                                                        id ||
                                                location.pathname ===
                                                    mainItems.customerReportDetailsPath +
                                                        "/" +
                                                        id
                                            }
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
