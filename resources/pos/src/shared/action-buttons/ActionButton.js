import React from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faEye,
    faKey,
    faPenToSquare,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";
import {
    getFormattedMessage,
    getFormattedOptions,
    placeholderText,
} from "../sharedMethod";
import {
    cashPaymentStatusMethodOptions,
    PLAN_STATUS,
} from "../../constants";
import ReactSelect from "../select/reactSelect";

const ActionButton = (props) => {
    const {
        goToEditProduct,
        item,
        isPasswordShow = false,
        goToChangePassword,
        onClickDeleteModel = true,
        isDeleteMode = true,
        isEditMode = true,
        goToDetailScreen,
        isViewIcon = false,
        isQuickPriceMode = false,
        onQuickPriceClick,
        onStatusChange,
        isActionDropDown = false,
        isCustomWidth = false
    } = props;
    const cashPaymentStatusMethodOption = getFormattedOptions(
        cashPaymentStatusMethodOptions
    );
    const cashPaymentStatusMethodOptionValue =
        cashPaymentStatusMethodOption?.map((option) => {
            return {
                value: option.id,
                label: option.name,
            };
        });

    return (
        <div className="sm-row-actions" role="group" aria-label="Row Actions">
            {isPasswordShow ? (
                <button
                    type="button"
                    title={placeholderText("user.input.password.label")}
                    aria-label={placeholderText("user.input.password.label")}
                    className="sm-row-action-btn sm-row-action-btn--warn"
                    onClick={(e) => {
                        e.stopPropagation();
                        goToChangePassword(item.id);
                    }}
                >
                    <FontAwesomeIcon icon={faKey} />
                </button>
            ) : null}
            {isViewIcon ? (
                <button
                    type="button"
                    title={placeholderText("globally.view.tooltip.label")}
                    aria-label={placeholderText("globally.view.tooltip.label")}
                    className="sm-row-action-btn sm-row-action-btn--view"
                    onClick={(e) => {
                        e.stopPropagation();
                        goToDetailScreen(item.id);
                    }}
                >
                    <FontAwesomeIcon icon={faEye} />
                </button>
            ) : null}
            {isQuickPriceMode && onQuickPriceClick ? (
                <button
                    type="button"
                    title="Manage Pricing"
                    aria-label="Manage Pricing"
                    className="sm-row-action-btn sm-row-action-btn--price"
                    onClick={(e) => {
                        e.stopPropagation();
                        onQuickPriceClick(item);
                    }}
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        width="1em"
                        height="1em"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        className="lucide lucide-badge-dollar-sign"
                        aria-hidden="true"
                    >
                        <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" />
                        <path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8" />
                        <path d="M12 18V6" />
                    </svg>
                </button>
            ) : null}
            {isEditMode === false ? null : (
                <button
                    type="button"
                    title={placeholderText("globally.edit-btn")}
                    aria-label={placeholderText("globally.edit-btn")}
                    className="sm-row-action-btn sm-row-action-btn--edit"
                    onClick={(e) => {
                        e.stopPropagation();
                        goToEditProduct(item);
                    }}
                >
                    <FontAwesomeIcon icon={faPenToSquare} />
                </button>
            )}
            {isDeleteMode === false ? null : (
                <button
                    type="button"
                    title={placeholderText("globally.delete.tooltip.label")}
                    aria-label={placeholderText("globally.delete.tooltip.label")}
                    className="sm-row-action-btn sm-row-action-btn--delete"
                    onClick={(e) => {
                        e.stopPropagation();
                        onClickDeleteModel(item);
                    }}
                >
                    <FontAwesomeIcon icon={faTrash} />
                </button>
            )}
            {isActionDropDown ? (
                item.status == PLAN_STATUS.ACTIVE ? (
                    <span className="badge bg-light-success">
                        <div>
                            {getFormattedMessage("globally.approved.label")}
                        </div>
                    </span>
                ) : item.status == PLAN_STATUS.REJECTED ? (
                    <span className="badge bg-light-danger">
                        <div>
                            {getFormattedMessage("rejected.title")}
                        </div>
                    </span>
                ) : item.status == PLAN_STATUS.INACTIVE ? (
                    <span className="badge bg-light-warning">
                        <div>
                            {getFormattedMessage("in-active.status.lable")}
                        </div>
                    </span>
                ) : (
                    <div style={{ width: isCustomWidth ? "" : "width: 117px" }}>
                        <ReactSelect
                            isCustomWidth={isCustomWidth}
                            isRequired
                            defaultValue={cashPaymentStatusMethodOptionValue[0]}
                            multiLanguageOption={cashPaymentStatusMethodOption}
                            onChange={(e) => onStatusChange(e.value, item?.id)}
                        />
                    </div>
                )
            ) : null}
        </div>
    );
};
export default ActionButton;
