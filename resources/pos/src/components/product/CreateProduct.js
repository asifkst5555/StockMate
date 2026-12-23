import React, {useEffect} from 'react';
import {connect} from 'react-redux';
import { useLocation, useNavigate } from 'react-router-dom';
import MasterLayout from '../MasterLayout';
import {addMainProduct} from '../../store/action/productAction';
import ProductForm from './ProductForm';
import HeaderTitle from '../header/HeaderTitle';
import {getFormattedMessage} from '../../shared/sharedMethod';
import {fetchAllBaseUnits} from "../../store/action/baseUnitsAction";

const CreateProduct = (props) => {
    const {addMainProduct,fetchAllBaseUnits,base} = props;
    const navigate = useNavigate();
    const location = useLocation();
    const initialCategoryId = new URLSearchParams(location.search).get('product_category_id') || '';

    useEffect(() => {
        fetchAllBaseUnits();
    }, []);

    const addProductData = (formValue) => {
        return addMainProduct(formValue, navigate);
    };

    return (
        <MasterLayout>
            <HeaderTitle title={getFormattedMessage('product.create.title')} to='/user/products'/>
            <ProductForm addProductData={addProductData} baseUnits={base} initialCategoryId={initialCategoryId}/>
        </MasterLayout>
    )
};

const mapStateToProps = (state) => {
    const {base} = state;
    return {base}
};

export default connect(mapStateToProps, {addMainProduct,fetchAllBaseUnits})(CreateProduct);
