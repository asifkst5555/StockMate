import React, {useState} from 'react';
import {connect} from 'react-redux';
import {Button} from 'react-bootstrap-v5';
import {addProductCategory} from '../../store/action/productCategoryAction';
import ProductCategoryFrom from './ProductCategoryForm';
import {getFormattedMessage} from '../../shared/sharedMethod';

import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPlus } from '@fortawesome/free-solid-svg-icons';

const CreateProductCategory = (props) => {
    const {addProductCategory} = props;
    const [show, setShow] = useState(false);
    const handleClose = () => setShow(!show);

    const addProductData = (productValue) => {
        addProductCategory(productValue);
    };

    return (
        <div className='text-end order-2 mb-2'>
            <Button variant='primary' className='table-button sm-btn-orange' onClick={handleClose}>
                <FontAwesomeIcon icon={faPlus} className='me-2' />
                {getFormattedMessage('product-category.create.title')}
            </Button>
            <ProductCategoryFrom addProductData={addProductData} handleClose={handleClose} show={show}
                                 title={getFormattedMessage('product-category.create.title')}/>
        </div>

    )
};

export default connect(null, {addProductCategory})(CreateProductCategory);
