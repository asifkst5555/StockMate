import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import ReactDOM from "react-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faEllipsisV,
    faClock,
    faShieldAlt,
    faBan,
    faCheckCircle,
    faTimesCircle,
    faHistory,
} from "@fortawesome/free-solid-svg-icons";
import { PLAN_STATUS } from "../../../constants";
import "../../../shared/action-buttons/ActionDropDownButton.css";

const MENU_WIDTH = 220;
const ESTIMATED_MENU_HEIGHT = 276;
const TRIGGER_GAP = 6;
const VIEWPORT_PADDING = 8;

const computeAnchoredPosition = (triggerEl, menuHeight = ESTIMATED_MENU_HEIGHT) => {
    if (!triggerEl) {
        return { top: VIEWPORT_PADDING, left: VIEWPORT_PADDING, openUpward: false };
    }

    const rect = triggerEl.getBoundingClientRect();
    const viewportH = window.innerHeight || document.documentElement.clientHeight || 768;
    const viewportW = window.innerWidth || document.documentElement.clientWidth || 1024;

    const spaceBelow = viewportH - rect.bottom - VIEWPORT_PADDING;
    const spaceAbove = rect.top - VIEWPORT_PADDING;
    const openUpward = spaceBelow < menuHeight + TRIGGER_GAP && spaceAbove > spaceBelow;

    const rawTop = openUpward
        ? rect.top - menuHeight - TRIGGER_GAP
        : rect.bottom + TRIGGER_GAP;

    const clampedTop = Math.max(
        VIEWPORT_PADDING,
        Math.min(rawTop, viewportH - menuHeight - VIEWPORT_PADDING)
    );

    // Align menu right edge with trigger right edge, clamped within viewport
    const rawLeft = rect.right - MENU_WIDTH;
    const clampedLeft = Math.max(
        VIEWPORT_PADDING,
        Math.min(rawLeft, viewportW - MENU_WIDTH - VIEWPORT_PADDING)
    );

    return {
        top: Math.round(clampedTop),
        left: Math.round(clampedLeft),
        openUpward,
    };
};

const SubscriptionActionDropdown = ({ row, onActionClick, onHistoryClick }) => {
    const [open, setOpen] = useState(false);
    const [position, setPosition] = useState({
        top: 0,
        left: 0,
        openUpward: false,
    });

    const triggerRef = useRef(null);
    const menuRef = useRef(null);

    const updatePositionFromRefs = useCallback(() => {
        if (!triggerRef.current) return;
        const measuredHeight = menuRef.current?.offsetHeight || ESTIMATED_MENU_HEIGHT;
        setPosition(computeAnchoredPosition(triggerRef.current, measuredHeight));
    }, []);

    useLayoutEffect(() => {
        if (open) {
            updatePositionFromRefs();
        }
    }, [open, updatePositionFromRefs]);

    useEffect(() => {
        if (!open) return undefined;

        const handleOutsideClick = (event) => {
            if (
                triggerRef.current?.contains(event.target) ||
                menuRef.current?.contains(event.target)
            ) {
                return;
            }
            setOpen(false);
        };

        const handleEscape = (event) => {
            if (event.key === "Escape") {
                setOpen(false);
                triggerRef.current?.focus();
            }
        };

        const handleScrollOrResize = () => {
            setOpen(false);
        };

        document.addEventListener("mousedown", handleOutsideClick);
        document.addEventListener("keydown", handleEscape);
        window.addEventListener("scroll", handleScrollOrResize, true);
        window.addEventListener("resize", handleScrollOrResize);

        return () => {
            document.removeEventListener("mousedown", handleOutsideClick);
            document.removeEventListener("keydown", handleEscape);
            window.removeEventListener("scroll", handleScrollOrResize, true);
            window.removeEventListener("resize", handleScrollOrResize);
        };
    }, [open]);

    const handleToggle = (event) => {
        const triggerEl = event.currentTarget;
        triggerRef.current = triggerEl;
        if (!open) {
            setPosition(computeAnchoredPosition(triggerEl, ESTIMATED_MENU_HEIGHT));
            setOpen(true);
        } else {
            setOpen(false);
        }
    };

    const handleTriggerKeyDown = (event) => {
        if (event.key === "ArrowDown" || event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            handleToggle(event);
        }
    };

    const handleMenuKeyDown = (event) => {
        const items = Array.from(
            menuRef.current?.querySelectorAll('[role="menuitem"]') || []
        );
        if (items.length === 0) return;

        const currentIdx = items.indexOf(document.activeElement);
        if (event.key === "ArrowDown") {
            event.preventDefault();
            items[(currentIdx + 1) % items.length]?.focus();
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            items[(currentIdx - 1 + items.length) % items.length]?.focus();
        } else if (event.key === "Home") {
            event.preventDefault();
            items[0]?.focus();
        } else if (event.key === "End") {
            event.preventDefault();
            items[items.length - 1]?.focus();
        }
    };

    const runAction = (action) => {
        setOpen(false);
        onActionClick(row, action);
    };

    const runHistory = () => {
        setOpen(false);
        onHistoryClick(row);
    };

    const portalMenu = open
        ? ReactDOM.createPortal(
              <div
                  ref={menuRef}
                  role="menu"
                  aria-label={`Actions for subscription ${row.id}`}
                  data-testid={`subscription-action-menu-${row.id}`}
                  data-placement={position.openUpward ? "top" : "bottom"}
                  onKeyDown={handleMenuKeyDown}
                  className={`pos-action-dropdown-menu placement-${
                      position.openUpward ? "top" : "bottom"
                  }`}
                  style={{
                      position: "fixed",
                      top: `${position.top}px`,
                      left: `${position.left}px`,
                      right: "auto",
                      bottom: "auto",
                      width: `${MENU_WIDTH}px`,
                      zIndex: 9999,
                      margin: 0,
                  }}
              >
                  <button
                      type="button"
                      role="menuitem"
                      className="pos-action-dropdown-item text-warning"
                      onClick={() => runAction("extend_trial")}
                  >
                      <FontAwesomeIcon icon={faClock} className="me-2" />
                      Extend Trial
                  </button>

                  <button
                      type="button"
                      role="menuitem"
                      className="pos-action-dropdown-item text-danger"
                      onClick={() => runAction("revoke_trial")}
                  >
                      <FontAwesomeIcon icon={faTimesCircle} className="me-2" />
                      Revoke Trial
                  </button>

                  <button
                      type="button"
                      role="menuitem"
                      className="pos-action-dropdown-item text-info"
                      onClick={() => runAction("extend_grace")}
                  >
                      <FontAwesomeIcon icon={faShieldAlt} className="me-2" />
                      Extend Grace Period
                  </button>

                  {Number(row.status) === PLAN_STATUS.ACTIVE ? (
                      <button
                          type="button"
                          role="menuitem"
                          className="pos-action-dropdown-item text-danger"
                          onClick={() => runAction("suspend")}
                      >
                          <FontAwesomeIcon icon={faBan} className="me-2" />
                          Suspend Account
                      </button>
                  ) : (
                      <button
                          type="button"
                          role="menuitem"
                          className="pos-action-dropdown-item text-success"
                          onClick={() => runAction("reactivate")}
                      >
                          <FontAwesomeIcon icon={faCheckCircle} className="me-2" />
                          Reactivate Account
                      </button>
                  )}

                  <button
                      type="button"
                      role="menuitem"
                      className="pos-action-dropdown-item text-danger"
                      onClick={() => runAction("cancel")}
                  >
                      <FontAwesomeIcon icon={faTimesCircle} className="me-2" />
                      Cancel Subscription
                  </button>

                  <div className="dropdown-divider my-1" />

                  <button
                      type="button"
                      role="menuitem"
                      className="pos-action-dropdown-item text-primary"
                      onClick={runHistory}
                  >
                      <FontAwesomeIcon icon={faHistory} className="me-2" />
                      View Audit Trail
                  </button>
              </div>,
              document.body
          )
        : null;

    return (
        <>
            <button
                ref={triggerRef}
                type="button"
                id={`sub_action_drop_${row.id}`}
                aria-haspopup="menu"
                aria-expanded={open}
                aria-label={`Open actions for ${row.user_name || row.id}`}
                className={`pos-action-trigger-btn ${open ? "active" : ""}`}
                onClick={handleToggle}
                onKeyDown={handleTriggerKeyDown}
            >
                <FontAwesomeIcon icon={faEllipsisV} />
            </button>
            {portalMenu}
        </>
    );
};

export default SubscriptionActionDropdown;
