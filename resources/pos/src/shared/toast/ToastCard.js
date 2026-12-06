import React from 'react';
import PropTypes from 'prop-types';
import {toastType} from '../../constants/index';
import {faCheck, faCircleInfo, faClose, faTriangleExclamation, faXmark} from '@fortawesome/free-solid-svg-icons';
import {FontAwesomeIcon} from '@fortawesome/react-fontawesome';
import {placeholderText} from "../sharedMethod";

const ToastCard = (props) => {
    const {type, text, closeToast} = props;

    const getVisualConfig = () => {
        switch (type) {
            case toastType.ERROR:
                return {
                    iconColor: 'toast-card__icon--error',
                    icon: faXmark,
                    title: placeholderText("toast.error.title") || "Error",
                    style: undefined,
                };
            case toastType.WARNING:
                return {
                    iconColor: 'toast-card__icon--warning',
                    icon: faTriangleExclamation,
                    title: "Warning",
                    style: { backgroundColor: '#fef3c7', color: '#d97706' },
                };
            case toastType.INFO:
                return {
                    iconColor: 'toast-card__icon--info',
                    icon: faCircleInfo,
                    title: "Information",
                    style: { backgroundColor: '#fff7ed', color: '#ea580c' },
                };
            default:
                return {
                    iconColor: 'toast-card__icon--success',
                    icon: faCheck,
                    title: placeholderText("toast.successful.title") || "Success",
                    style: undefined,
                };
        }
    };

    const visual = getVisualConfig();

    const renderCard = () => {
        return (
            <div className='d-flex align-items-center'>
                <div className={`${visual.iconColor}`} style={visual.style}>
                    <FontAwesomeIcon icon={visual.icon}
                                     className='fs-3 fs-md-1'/>
                </div>
                <div className='mx-3'>
                    <h2 className='toast-card__toast-title'>
                        {visual.title}
                    </h2>
                    <p className='toast-card__toast-message'>{text}</p>
                </div>
            </div>
        );
    };

    return (
        <div className='toast-card'>
            <FontAwesomeIcon icon={faClose} className='fs-3 toast-card__close-btn' onClick={closeToast}/>
            {renderCard()}
        </div>
    )
};

ToastCard.propTypes = {
    text: PropTypes.oneOfType([
        PropTypes.object,
        PropTypes.string,
    ]),
    type: PropTypes.string,
    closeToast: PropTypes.func,
};

export default ToastCard;
