import { faBagShopping, faCalculator, faDisplay, faList, faListCheck, faMaximize, faMinimize, faShoppingCart, faXmark } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import React, { useEffect, useRef, useState } from "react";
import { Nav } from "react-bootstrap-v5";
import PosCalculator from "./PosCalculator";
import Dropdown from "react-bootstrap/Dropdown";
import { getFormattedMessage } from "../../../shared/sharedMethod";
import PosRegisterOpenAlertModel from "../../../components/posRegister/PosRegisterOpenAlertModel";
import { useSelector } from "react-redux";
import ShowLogoutModal from "../../ShowLogoutModal";
import { permissionMappings } from "../../../constants";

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
    } = props;
    const customerWindowRef = useRef(null);
    const cartProduct = useSelector((state) => state.cart.cartProduct);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [showROAlertModel, setShowROAlertModel] = useState(false);
    const [showLogoutModal, setShowLogoutModal] = useState(false);
    const { config } = useSelector((state) => state);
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

    const mapPermissionToRoute = (permission) => {
        const permissionKey = permission.toLowerCase();
        if (permissionMappings.hasOwnProperty(permissionKey)) {
            return permissionMappings[permissionKey];
        } else {
            const entity = permissionKey.split("_").slice(1).join("-");
            return `/user/${entity}`;
        }
    };

    const [mappedRoutes, setMappedRoutes] = useState([]);
    const [redirectTo, setRedirectTo] = useState("");
    useEffect(() => {
        setMappedRoutes(config.map(mapPermissionToRoute));
    }, [config]);

    useEffect(() => {
        if (mappedRoutes && mappedRoutes.length > 0) {
            if (config.includes("manage_dashboard")) {
                setRedirectTo("/user/dashboard");
            } else {
                const currentPath = window.location.pathname;
                const targetPath = mappedRoutes[0];

                if (currentPath === `#${targetPath}`) {
                    setRedirectTo(mappedRoutes[1]);
                } else {
                    setRedirectTo(mappedRoutes[0]);
                }
            }
        } else {
            setRedirectTo("/user/dashboard");
        }
    }, [mappedRoutes]);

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
                {mappedRoutes.length !== 1 && (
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
                {mappedRoutes.length === 1 &&
                    config.includes("manage_pos_screen") && (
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
