import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import ReactDOM from "react-dom";
import { useDispatch, useSelector } from "react-redux";
import { fetchStore } from "../../../store/action/storeAction";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCheck, faChevronDown, faStore } from "@fortawesome/free-solid-svg-icons";

const MENU_WIDTH = 240;
const VIEWPORT_PADDING = 12;

const StoreSwitcher = ({
    onRequestStoreSwitch,
    disabled = false,
    isSwitching = false,
}) => {
    const dispatch = useDispatch();
    const stores = useSelector((state) => state.stores || []);
    const settings = useSelector((state) => state.settings);
    const [searchTerm, setSearchTerm] = useState("");
    const [isOpen, setIsOpen] = useState(false);
    const [menuStyle, setMenuStyle] = useState({ top: 0, left: VIEWPORT_PADDING });

    const triggerRef = useRef(null);
    const menuRef = useRef(null);

    useEffect(() => {
        if (!Array.isArray(stores) || stores.length === 0) {
            dispatch(fetchStore(false));
        }
    }, [dispatch]);

    const authorizedStores = useMemo(() => {
        if (!Array.isArray(stores)) {
            return [];
        }
        return stores.filter(
            (store) =>
                store &&
                store.attributes &&
                store.attributes.status !== 0 &&
                store.attributes.status !== false
        );
    }, [stores]);

    const activeStore = useMemo(() => {
        return (
            authorizedStores.find((s) => Boolean(s?.attributes?.active)) ||
            authorizedStores[0] ||
            null
        );
    }, [authorizedStores]);

    const filteredStores = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        if (!q) {
            return authorizedStores;
        }
        return authorizedStores.filter((s) =>
            String(s?.attributes?.name || "")
                .toLowerCase()
                .includes(q)
        );
    }, [authorizedStores, searchTerm]);

    const activeStoreName =
        activeStore?.attributes?.name ||
        settings?.attributes?.store_name ||
        "Store";

    const hasMultipleStores = authorizedStores.length > 1;

    const updateMenuPosition = useCallback(() => {
        if (!triggerRef.current) {
            return;
        }
        const rect = triggerRef.current.getBoundingClientRect();
        const viewportWidth = window.innerWidth || 1440;
        const measuredWidth = menuRef.current?.offsetWidth || MENU_WIDTH;
        const effectiveWidth = Math.min(
            Math.max(measuredWidth, MENU_WIDTH),
            viewportWidth - VIEWPORT_PADDING * 2
        );
        const clampedLeft = Math.max(
            VIEWPORT_PADDING,
            Math.min(rect.left, viewportWidth - effectiveWidth - VIEWPORT_PADDING)
        );
        setMenuStyle({
            position: "fixed",
            top: `${Math.round(rect.bottom + 6)}px`,
            left: `${Math.round(clampedLeft)}px`,
            width: `${effectiveWidth}px`,
            zIndex: 1070,
        });
    }, []);

    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }
        updateMenuPosition();

        const handleOutsideClick = (e) => {
            if (
                triggerRef.current?.contains(e.target) ||
                menuRef.current?.contains(e.target)
            ) {
                return;
            }
            setIsOpen(false);
        };

        const handleKeyDown = (e) => {
            if (e.key === "Escape") {
                setIsOpen(false);
                triggerRef.current?.focus();
            }
        };

        window.addEventListener("resize", updateMenuPosition);
        window.addEventListener("scroll", updateMenuPosition, true);
        document.addEventListener("mousedown", handleOutsideClick);
        document.addEventListener("keydown", handleKeyDown);

        return () => {
            window.removeEventListener("resize", updateMenuPosition);
            window.removeEventListener("scroll", updateMenuPosition, true);
            document.removeEventListener("mousedown", handleOutsideClick);
            document.removeEventListener("keydown", handleKeyDown);
        };
    }, [isOpen, updateMenuPosition]);

    const handleToggle = () => {
        if (disabled || isSwitching) {
            return;
        }
        setIsOpen((prev) => !prev);
    };

    const menuNode = isOpen ? (
        <div
            ref={menuRef}
            role="menu"
            aria-labelledby="pos-store-switcher-toggle"
            className="pos-store-switcher__menu"
            style={menuStyle}
            data-testid="pos-store-switcher-menu"
        >
            <div className="pos-store-switcher__menu-header">
                Authorized Stores ({authorizedStores.length})
            </div>
            {authorizedStores.length > 5 && (
                <div className="px-2 pb-2">
                    <input
                        type="search"
                        className="form-control form-control-sm"
                        placeholder="Filter stores..."
                        value={searchTerm}
                        onChange={(e) => setSearchTerm(e.target.value)}
                        aria-label="Filter stores"
                    />
                </div>
            )}
            {filteredStores.length === 0 ? (
                <div className="px-3 py-2 text-muted small">
                    No authorized stores found.
                </div>
            ) : (
                filteredStores.map((store) => {
                    const isCurrent = Boolean(
                        activeStore && store.id === activeStore.id
                    );
                    return (
                        <button
                            key={store.id}
                            type="button"
                            role="menuitem"
                            aria-selected={isCurrent}
                            disabled={isSwitching || disabled}
                            onClick={() => {
                                setIsOpen(false);
                                if (!isCurrent && typeof onRequestStoreSwitch === "function") {
                                    onRequestStoreSwitch(store);
                                }
                            }}
                            className={`pos-store-switcher__item ${
                                isCurrent ? "is-active" : ""
                            }`}
                        >
                            <span className="pos-store-switcher__item-name">
                                {store.attributes.name}
                            </span>
                            {isCurrent && (
                                <span className="pos-store-switcher__check">
                                    <FontAwesomeIcon icon={faCheck} />
                                </span>
                            )}
                        </button>
                    );
                })
            )}
            {!hasMultipleStores && authorizedStores.length === 1 && (
                <div className="px-3 pt-1 pb-1 text-muted small border-top mt-1">
                    Single store access
                </div>
            )}
        </div>
    ) : null;

    return (
        <div className="pos-store-switcher" data-testid="pos-store-switcher">
            <button
                ref={triggerRef}
                type="button"
                id="pos-store-switcher-toggle"
                className="pos-store-switcher__toggle btn btn-light"
                disabled={disabled || isSwitching}
                aria-haspopup="menu"
                aria-expanded={isOpen}
                title={`Active Store: ${activeStoreName}`}
                aria-label={`Active Store: ${activeStoreName}`}
                onClick={handleToggle}
            >
                <span className="pos-store-switcher__icon">
                    <FontAwesomeIcon icon={faStore} />
                </span>
                <span className="pos-store-switcher__text">
                    <span className="pos-store-switcher__name">
                        {isSwitching ? "Switching..." : activeStoreName}
                    </span>
                </span>
                <span className="pos-store-switcher__active-dot" aria-hidden="true" />
                <FontAwesomeIcon
                    icon={faChevronDown}
                    className="pos-store-switcher__caret"
                    aria-hidden="true"
                />
            </button>

            {typeof document !== "undefined" && document.body
                ? ReactDOM.createPortal(menuNode, document.body)
                : menuNode}
        </div>
    );
};

export default StoreSwitcher;
