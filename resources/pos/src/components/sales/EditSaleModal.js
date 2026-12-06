import React, { useCallback, useEffect } from 'react';
import SweetAlert from 'react-bootstrap-sweetalert';
import warning from '../../assets/images/warning.png';

const EditSaleModal = (props) => {
    const { editModel, onCancel, onConfirm, item } = props;

    const escFunction = useCallback((event) => {
        if (event.keyCode === 27) {
            onCancel();
        }
    }, [onCancel]);

    useEffect(() => {
        document.addEventListener('keydown', escFunction, false);
        return () => {
            document.removeEventListener('keydown', escFunction, false);
        };
    }, [escFunction]);

    if (!editModel) return null;

    return (
        <SweetAlert
            custom
            confirmBtnBsStyle='primary mb-3 fs-5 rounded'
            cancelBtnBsStyle='secondary mb-3 fs-5 rounded text-white'
            confirmBtnText="Yes, Continue"
            cancelBtnText="No, Cancel"
            title="Warning: Edit Sale"
            onConfirm={onConfirm}
            onCancel={onCancel}
            showCancel
            focusCancelBtn
            customIcon={warning}
        >
            <div className="text-center mt-2">
                {item?.reference_code && (
                    <div className="badge bg-light-primary text-primary fs-6 mb-3 px-3 py-2 fw-bold">
                        Reference: {item.reference_code}
                    </div>
                )}
                <p className="sweet-text text-gray-700 fs-6 px-3 m-0" style={{ lineHeight: '1.6' }}>
                    Are you sure you want to edit this completed sale? Changes may affect product stock, sale totals, and payment records. Please review the sale details carefully before proceeding.
                </p>
            </div>
        </SweetAlert>
    );
};

export default EditSaleModal;
