import React, { useState, useEffect, useRef, useCallback } from 'react';
import ReactDOM from 'react-dom';
import { getFormattedMessage } from '../sharedMethod';
import {
    faEye, faFilePdf, faDollarSign, faTrash, faCartShopping, faPenToSquare, faEllipsisVertical,
    faReceipt, faDownload, faTimes
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { Permissions } from '../../constants';
import { useSelector } from 'react-redux';
import './ActionDropDownButton.css';

const ActionDropDownButton = (props) => {
    const {
        goToEditProduct, item, onClickDeleteModel = true, goToDetailScreen, isViewIcon = false, isPdfIcon = false, isCreateSaleReturn, onCreateSaleReturnClick,
        isCreatePayment = false, onPdfClick, title, isPaymentShow = false, onShowPaymentClick, onCreatePaymentClick, onCreateSaleClick, isCreatesSales,
        isCreatePurchaseReturn, onCreatePurchaseReturnClick, isReceiptIcon, onReceiptClick, isDeleteMode
    } = props;

    const { config } = useSelector(state => state);
    const [show, setShow] = useState(false);
    const [menuPosition, setMenuPosition] = useState({ top: 0, left: 0, placement: 'bottom', isMobile: false });

    const triggerRef = useRef(null);
    const menuRef = useRef(null);

    const closeDropdown = useCallback(() => {
        setShow(false);
    }, []);

    // Calculate fixed positioning relative to viewport
    const updatePosition = useCallback(() => {
        if (!triggerRef.current) return;
        const triggerRect = triggerRef.current.getBoundingClientRect();
        const isMobile = window.innerWidth <= 576;

        if (isMobile) {
            setMenuPosition({ top: 0, left: 0, placement: 'mobile', isMobile: true });
            return;
        }

        const menuWidth = 220;
        const padding = 10;
        let left = triggerRect.right - menuWidth;

        // Viewport clamping horizontally
        if (left < padding) {
            left = padding;
        } else if (left + menuWidth > window.innerWidth - padding) {
            left = window.innerWidth - menuWidth - padding;
        }

        // Viewport vertical space & flip calculation
        const estimatedHeight = 310;
        const spaceBelow = window.innerHeight - triggerRect.bottom;
        const spaceAbove = triggerRect.top;

        let top;
        let placement = 'bottom';

        if (spaceBelow < estimatedHeight && spaceAbove > spaceBelow) {
            // Flip upwards
            top = Math.max(padding, triggerRect.top - (menuRef.current?.offsetHeight || estimatedHeight) - 6);
            placement = 'top';
        } else {
            // Open downwards
            top = triggerRect.bottom + 6;
            placement = 'bottom';
        }

        setMenuPosition({
            top: Math.round(top),
            left: Math.round(left),
            placement,
            isMobile: false,
        });
    }, []);

    // Synchronize position on scroll and resize
    useEffect(() => {
        if (!show) return;

        updatePosition();

        const handleScrollOrResize = () => {
            updatePosition();
        };

        window.addEventListener('resize', handleScrollOrResize);
        window.addEventListener('scroll', handleScrollOrResize, true);

        return () => {
            window.removeEventListener('resize', handleScrollOrResize);
            window.removeEventListener('scroll', handleScrollOrResize, true);
        };
    }, [show, updatePosition]);

    // Close when clicking outside
    useEffect(() => {
        if (!show) return;

        const handleClickOutside = (e) => {
            if (
                triggerRef.current && triggerRef.current.contains(e.target) ||
                menuRef.current && menuRef.current.contains(e.target)
            ) {
                return;
            }
            closeDropdown();
        };

        const handleKeyDown = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                closeDropdown();
                triggerRef.current?.focus();
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('touchstart', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('touchstart', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [show, closeDropdown]);

    // Close when another action dropdown opens
    useEffect(() => {
        const handleCloseOthers = (e) => {
            if (e.detail?.id !== item?.id) {
                setShow(false);
            }
        };

        window.addEventListener('stockmate-close-other-dropdowns', handleCloseOthers);
        return () => window.removeEventListener('stockmate-close-other-dropdowns', handleCloseOthers);
    }, [item?.id]);

    const handleToggle = (e) => {
        e.stopPropagation();
        if (!show) {
            window.dispatchEvent(new CustomEvent('stockmate-close-other-dropdowns', { detail: { id: item?.id } }));
            // Pre-calculate position immediately so first paint is already anchored
            if (triggerRef.current) {
                const triggerRect = triggerRef.current.getBoundingClientRect();
                const isMobile = window.innerWidth <= 576;
                if (isMobile) {
                    setMenuPosition({ top: 0, left: 0, placement: 'mobile', isMobile: true });
                } else {
                    const menuWidth = 220;
                    const padding = 10;
                    let left = triggerRect.right - menuWidth;
                    if (left < padding) left = padding;
                    else if (left + menuWidth > window.innerWidth - padding) left = window.innerWidth - menuWidth - padding;

                    const estimatedHeight = 330;
                    const spaceBelow = window.innerHeight - triggerRect.bottom;
                    const spaceAbove = triggerRect.top;

                    let top;
                    let placement = 'bottom';
                    if (spaceBelow < estimatedHeight && spaceAbove > spaceBelow) {
                        top = Math.max(padding, triggerRect.top - estimatedHeight - 6);
                        placement = 'top';
                    } else {
                        top = triggerRect.bottom + 6;
                        placement = 'bottom';
                    }
                    setMenuPosition({
                        top: Math.round(top),
                        left: Math.round(left),
                        placement,
                        isMobile: false,
                    });
                }
            }
            setShow(true);
        } else {
            setShow(false);
        }
    };

    const handleActionClick = (actionFn, ...args) => {
        return (e) => {
            e.stopPropagation();
            closeDropdown();
            if (typeof actionFn === 'function') {
                actionFn(...args);
            }
        };
    };

    // Render menu items
    const renderMenuItems = () => (
        <>
            {isViewIcon && (
                <button
                    type="button"
                    onClick={handleActionClick(goToDetailScreen, item.id)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faEye} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.view.tooltip.label')} {title}
                    </span>
                </button>
            )}

            {isPdfIcon && (
                <button
                    type="button"
                    onClick={handleActionClick(onPdfClick, item.id)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faFilePdf} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.pdf.download.label')}
                    </span>
                </button>
            )}

            {isReceiptIcon && (
                <button
                    type="button"
                    onClick={handleActionClick(onReceiptClick, item.id)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faDownload} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.receipt.download.label')}
                    </span>
                </button>
            )}

            {item.payment_status !== 2 && isPaymentShow && (
                <button
                    type="button"
                    onClick={handleActionClick(onShowPaymentClick, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faDollarSign} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.show.payment.label')}
                    </span>
                </button>
            )}

            {isCreatePayment && item.payment_status !== 1 && (
                <button
                    type="button"
                    onClick={handleActionClick(onCreatePaymentClick, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faDollarSign} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('create-payment-title')}
                    </span>
                </button>
            )}

            {isCreatesSales && !item.is_sale_created && (
                <button
                    type="button"
                    onClick={handleActionClick(onCreateSaleClick, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faCartShopping} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('sale.create.title')}
                    </span>
                </button>
            )}

            {config && config.includes(Permissions.MANAGE_SALE_RETURN) && isCreateSaleReturn && (
                <button
                    type="button"
                    onClick={handleActionClick(onCreateSaleReturnClick, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faCartShopping} />
                    </span>
                    <span className="action-item-label">
                        {item.is_return == 1 ? getFormattedMessage('sale-return.edit.title') : getFormattedMessage('sale-return.create.title')}
                    </span>
                </button>
            )}

            {isCreatePurchaseReturn && (
                <button
                    type="button"
                    onClick={handleActionClick(onCreatePurchaseReturnClick, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faReceipt} />
                    </span>
                    <span className="action-item-label">
                        {item.is_return == 1 ? getFormattedMessage('purchase.return.edit.title') : getFormattedMessage('purchase.return.create.title')}
                    </span>
                </button>
            )}

            {goToEditProduct && !item.is_sale_created && item.is_return !== 1 && (
                <button
                    type="button"
                    onClick={handleActionClick(goToEditProduct, item)}
                    className="dropdown-item pos-action-dropdown-item"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faPenToSquare} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.edit-btn')} {title}
                    </span>
                </button>
            )}

            {isDeleteMode && (
                <button
                    type="button"
                    onClick={handleActionClick(onClickDeleteModel, item)}
                    className="dropdown-item pos-action-dropdown-item action-item-destructive"
                    role="menuitem"
                >
                    <span className="action-item-icon">
                        <FontAwesomeIcon icon={faTrash} />
                    </span>
                    <span className="action-item-label">
                        {getFormattedMessage('globally.delete.tooltip.label')} {title}
                    </span>
                </button>
            )}
        </>
    );

    const renderPortalContent = () => {
        if (!show || typeof document === 'undefined') return null;

        if (menuPosition.isMobile) {
            return ReactDOM.createPortal(
                <div className="pos-action-mobile-wrapper" role="dialog" aria-modal="true">
                    <div className="pos-action-mobile-backdrop" onClick={closeDropdown} />
                    <div className="pos-action-mobile-drawer" ref={menuRef}>
                        <div className="pos-action-mobile-handle-bar">
                            <div className="pos-action-mobile-handle-pill" />
                        </div>
                        <div className="pos-action-mobile-header">
                            <h4 className="pos-action-mobile-title">{title || 'Actions'}</h4>
                            {item?.reference_code && (
                                <p className="pos-action-mobile-subtitle">Ref: {item.reference_code}</p>
                            )}
                        </div>
                        <div className="pos-action-mobile-items" role="menu">
                            {renderMenuItems()}
                        </div>
                        <div className="pos-action-mobile-footer">
                            <button
                                type="button"
                                className="pos-action-mobile-cancel-btn"
                                onClick={closeDropdown}
                            >
                                <FontAwesomeIcon icon={faTimes} className="me-2" />
                                {getFormattedMessage('globally.cancel-btn') || 'Cancel'}
                            </button>
                        </div>
                    </div>
                </div>,
                document.body
            );
        }

        return ReactDOM.createPortal(
            <div
                ref={menuRef}
                className={`pos-action-dropdown-menu show placement-${menuPosition.placement}`}
                style={{
                    position: 'fixed',
                    top: `${menuPosition.top}px`,
                    left: `${menuPosition.left}px`,
                    right: 'auto',
                    bottom: 'auto',
                    zIndex: 9999,
                    width: '220px',
                }}
                role="menu"
                aria-orientation="vertical"
            >
                {renderMenuItems()}
            </div>,
            document.body
        );
    };

    return (
        <div className="table-dropdown pos-action-dropdown-container">
            <button
                type="button"
                ref={triggerRef}
                onClick={handleToggle}
                className={`btn-action-icon pos-action-trigger-btn ${show ? 'active' : ''}`}
                title="Actions"
                aria-haspopup="true"
                aria-expanded={show}
            >
                <FontAwesomeIcon icon={faEllipsisVertical} className="fs-1" />
            </button>
            {renderPortalContent()}
        </div>
    );
};

export default ActionDropDownButton;
