import { faBagShopping, faCalculator, faDisplay, faList, faListCheck, faMaximize, faMinimize, faShoppingCart, faXmark } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import React, { useEffect, useRef, useState } from "react";
import { Nav } from "react-bootstrap-v5";
import PosCalculator from "./PosCalculator";
import Dropdown from "react-bootstrap/Dropdown";
import { getFormattedMessage } from "../../../shared/sharedMethod";
import PosRegisterOpenAlertModel from "../../../components/posRegister/PosRegisterOpenAlertModel";
import { useSelector } from "react-redux";
import { Permissions } from "../../../constants";
import {
    hasPermissionAccess,
    prepareUserMenuRoutes,
    resolveDefaultWorkspacePath,
} from "../../../config/asideConfig";
import ShowLogoutModal from "../../ShowLogoutModal";

const HeaderAllButton = (props) => {
    const {
        setOpneCalculator,
        opneCalculator,
        goToDetailScreen,
        goToHoldScreen,
        holdListData,
        handleClickCloseRegister,
        goToRecentSales,
        cartCount,
        drawerEnabled = false,
        cashInOutEnabled = false,
        hasOpenShift = false,
        canCashInOut = false,
        canManualOpenDrawer = false,
        onOpenCashInOut,
        onRequestManualOpenDrawer,
    } = props;
    const customerWindowRef = useRef(null);
    const cartProduct = useSelector((state) => state.cart.cartProduct);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [showROAlertModel, setShowROAlertModel] = useState(false);
    const [showLogoutModal, setShowLogoutModal] = useState(false);
    const { config, allConfigData, loginUser } = useSelector((state) => state);
    const fullScreen = () => {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen();
            setIsFullscreen(true);
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
                setIsFullscreen(false);
            }
        }
    };

    const allowedMenus = React.useMemo(
        () => prepareUserMenuRoutes(config, allConfigData, loginUser),
        [config, allConfigData, loginUser]
    );
    const nonPosRoutes = React.useMemo(() => {
        const paths = [];
        allowedMenus.forEach((item) => {
            if (Array.isArray(item.newRoute) && item.newRoute.length > 0) {
                item.newRoute.forEach((sub) => {
                    if (sub?.to) paths.push(sub.to);
                });
            } else if (item?.to && item.to !== "/user/pos" && item.to !== "/user/notifications") {
                paths.push(item.to);
            }
        });
        return paths;
    }, [allowedMenus]);

    const isPosOnlyUser =
        nonPosRoutes.length === 0 &&
        hasPermissionAccess([Permissions.VIEW_POS_SCREEN, Permissions.MANAGE_POS_SCREEN], config);

    const redirectTo = React.useMemo(() => {
        const resolved = resolveDefaultWorkspacePath(config, allConfigData, loginUser);
        if (resolved && resolved !== "/user/pos" && resolved !== "/user/access-pending") {
            return resolved;
        }
        return nonPosRoutes[0] || "/user/dashboard";
    }, [config, allConfigData, loginUser, nonPosRoutes]);

    const openCustomerWindow = () => {
        const width = window.screen.availWidth;
        const height = window.screen.availHeight;
        customerWindowRef.current = window.open(
            '/user/customer-display',
            'newwindow',
            `width=${width},height=${height},left=0,top=0`
        );
        customerWindowRef.current.postMessage({ cartProduct }, '*');
    };

    const opneCalculatorModel = () => {
        if (opneCalculator) {
            setOpneCalculator(false);
        } else {
            setOpneCalculator(true);
        }
    };

    return (
        <>
            <Nav className="align-items-center header-btn-grp justify-content-end flex-nowrap">
                {typeof cartCount === "number" && (
                    <div
                        className="pos-topbar__cart-indicator"
                        title={`Cart items: ${cartCount}`}
                        aria-label={`Cart items: ${cartCount}`}
                    >
                        <FontAwesomeIcon icon={faShoppingCart} className="me-1" />
                        <span>{cartCount}</span>
                    </div>
                )}
                {/* Dual screen */}
                <Nav.Item className="d-flex align-items-center position-relative justify-content-center pos-action-btn">
                    <Nav.Link
                        title="Customer Display"
                        aria-label="Customer Display"
                        className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                        onClick={(e) => {
                            e.preventDefault();
                            openCustomerWindow();
                        }}
                    >
                        <FontAwesomeIcon icon={faDisplay} className="pos-icon" />
                    </Nav.Link>
                </Nav.Item>

                {/* Hold List */}
                <Nav.Item className="d-flex align-items-center position-relative justify-content-center nav-pink pos-action-btn">
                    <Nav.Link
                        title="Hold List"
                        aria-label="Hold List"
                        className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                        onClick={(e) => {
                            e.stopPropagation();
                            goToHoldScreen();
                        }}
                    >
                        <FontAwesomeIcon icon={faList} className="pos-icon" />
                        <div className="hold-list-badge">
                            {holdListData.length ? holdListData.length : 0}
                        </div>
                    </Nav.Link>
                </Nav.Item>

                {/* Recent Sales */}
                <Nav.Item className="d-flex align-items-center position-relative justify-content-center pos-action-btn">
                    <Nav.Link
                        title="Recent Sales"
                        aria-label="Recent Sales"
                        className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                        onClick={(e) => {
                            e.preventDefault();
                            goToRecentSales();
                        }}
                    >
                        <FontAwesomeIcon icon={faListCheck} className="pos-icon" />
                    </Nav.Link>
                </Nav.Item>


                {/* Register Dropdown */}
                <Nav.Item className="d-flex align-items-center justify-content-center nav-green register_dropdown pos-action-btn">
                    <Dropdown>
                        <div className="pe-0">
                            <Dropdown.Toggle
                                variant="light"
                                id="dropdown-basic"
                                title="Register Details"
                                aria-label="Register Details"
                            >   
                                <FontAwesomeIcon icon={faBagShopping} className="pos-icon" />
                            </Dropdown.Toggle>

                            <Dropdown.Menu className="pos-register-dropdown">
                                <Dropdown.Item
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        goToDetailScreen();
                                    }}
                                >
                                    {getFormattedMessage(
                                        "register.details.title"
                                    )}
                                </Dropdown.Item>
                                {drawerEnabled && cashInOutEnabled && hasOpenShift && canCashInOut && (
                                    <Dropdown.Item
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            if (typeof onOpenCashInOut === "function") {
                                                onOpenCashInOut();
                                            }
                                        }}
                                    >
                                        Cash In / Cash Out
                                    </Dropdown.Item>
                                )}
                                {drawerEnabled && hasOpenShift && canManualOpenDrawer && (
                                    <Dropdown.Item
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            if (typeof onRequestManualOpenDrawer === "function") {
                                                onRequestManualOpenDrawer();
                                            }
                                        }}
                                    >
                                        Manual Open Drawer
                                    </Dropdown.Item>
                                )}
                                <Dropdown.Item
                                    onClick={() => handleClickCloseRegister()}
                                >
                                    {getFormattedMessage(
                                        "globally.close-register.title"
                                    )}
                                </Dropdown.Item>
                            </Dropdown.Menu>
                        </div>
                    </Dropdown>
                </Nav.Item>

                {/* Fullscreen Icon */}
                <Nav.Item className="d-flex align-items-center justify-content-center pos-action-btn">
                    <Nav.Link
                        title={isFullscreen ? "Exit Fullscreen" : "Fullscreen"}
                        aria-label={isFullscreen ? "Exit Fullscreen" : "Fullscreen"}
                        className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                        onClick={() => fullScreen()}
                    >
                        {isFullscreen ? (
                            <FontAwesomeIcon icon={faMinimize} className="pos-icon" />
                        ) : (
                            <FontAwesomeIcon icon={faMaximize} className="pos-icon" />
                        )}
                    </Nav.Link>
                </Nav.Item>

                {/* Calculator */}
                <Nav.Item className="d-flex align-items-center justify-content-center pos-action-btn">
                    <Nav.Link
                        title="Calculator"
                        aria-label="Calculator"
                        className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                        onClick={opneCalculatorModel}
                    >
                        <FontAwesomeIcon icon={faCalculator} className="pos-icon" />
                    </Nav.Link>
                </Nav.Item>

                {/* Close / Exit POS (opens PosRegisterOpenAlertModel confirmation to Dashboard) */}
                {!isPosOnlyUser && (
                    <Nav.Item className="d-flex align-items-center justify-content-center pos-action-btn pos-exit-btn">
                        <Nav.Link
                            title="Close POS"
                            aria-label="Close POS"
                            className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                            onClick={() => setShowROAlertModel(true)}
                        >
                            <FontAwesomeIcon icon={faXmark} className="pos-exit-btn__icon" aria-hidden="true" />
                        </Nav.Link>
                    </Nav.Item>
                )}
                {isPosOnlyUser && (
                    <Nav.Item className="d-flex align-items-center justify-content-center nav-red pos-action-btn">
                        <Nav.Link
                            title="Logout"
                            aria-label="Logout"
                            className="d-flex align-items-center justify-content-center w-100 h-100 text-white"
                            onClick={() => setShowLogoutModal(true)}
                        >
                            <i className="bi bi-box-arrow-right cursor-pointer"></i>
                        </Nav.Link>
                    </Nav.Item>
                )}
            </Nav>

            {opneCalculator && (
                <PosCalculator opneCalculatorModel={opneCalculatorModel} />
            )}
            <PosRegisterOpenAlertModel
                redirectTo={redirectTo}
                showROAlertModel={showROAlertModel}
                setShowROAlertModel={setShowROAlertModel}
            />
            <ShowLogoutModal
                showLogoutModal={showLogoutModal}
                setShowLogoutModal={setShowLogoutModal}
            />
        </>
    );
};

export default HeaderAllButton;
