import React from 'react';
import { getFormattedMessage } from '../../shared/sharedMethod';
import ImportProductFrom from './ImportProductFrom';
import { addImportProduct } from '../../store/action/productAction';
import { useDispatch } from 'react-redux';
import { useNavigate } from 'react-router-dom';

function ImportProductModel(props) {
    const { handleClose, show, initialTab = 'upload' } = props;
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const addImportData = (formValue, onSuccess) => {
        return dispatch(addImportProduct(formValue, onSuccess || navigate));
    };

    return (
        <ImportProductFrom
            addImportData={addImportData}
            handleClose={handleClose}
            show={show}
            initialTab={initialTab}
            title={getFormattedMessage('product.import.title')}
        />
    );
}

export default ImportProductModel;
