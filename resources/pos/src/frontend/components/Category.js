import React, {useEffect, useState} from 'react';
import Swiper from 'react-id-swiper';
import {Nav, Button} from 'react-bootstrap-v5';
import {connect} from 'react-redux';
import {fetchAllProductCategories} from '../../store/action/productCategoryAction';
import {fetchBrandClickable} from '../../store/action/pos/posAllProductAction';
import { getFormattedMessage } from '../../shared/sharedMethod';

const swiperParams = {
    slidesPerView: 'auto',
    observer: true,
};

const Category = (props) => {
    const {
        fetchAllProductCategories,
        productCategories,
        setCategory,
        categoryId,
        variant = 'horizontal',
    } = props;
    const [productCategoryName, setProductCategoryName] = useState(0);

    useEffect(() => {
        fetchAllProductCategories(true);
    }, []);

    useEffect(() => {
        if (categoryId === undefined || categoryId === 0) {
            setProductCategoryName(0);
        } else {
            setProductCategoryName(categoryId);
        }
    }, [categoryId]);

    //filter category function
    const onSelectCategory = (productCategory) => {
        setCategory(productCategory);
        setProductCategoryName(productCategory);
    };

    if (variant === 'sidebar') {
        return (
            <aside className='pos-category-sidebar d-flex flex-column h-100' aria-label='Product Categories'>
                <div className='pos-category-sidebar__header'>
                    Categories
                </div>
                <div className='pos-category-sidebar__list'>
                    <button
                        type='button'
                        className={`pos-category-sidebar__btn ${productCategoryName === 0 ? 'is-active' : ''}`}
                        onClick={() => onSelectCategory(0)}
                    >
                        {getFormattedMessage('pos-all.categories.label')}
                    </button>
                    {productCategories &&
                        productCategories.map((productCategory, index) => (
                            <button
                                key={productCategory.id || index}
                                type='button'
                                className={`pos-category-sidebar__btn ${
                                    productCategoryName === productCategory.id ? 'is-active' : ''
                                }`}
                                onClick={() => onSelectCategory(productCategory.id)}
                                title={productCategory.attributes.name}
                            >
                                {productCategory.attributes.name}
                            </button>
                        ))}
                </div>
            </aside>
        );
    }

    const categoryItem = productCategories && productCategories.map((productCategory, index) => {
        return (
            <Nav.Item key={index} className='button-list__item'>
                <Button variant='light'
                    className={`custom-btn-size w-100 ${productCategoryName === productCategory.id ? 'button-list__item-active text-white' : ''}`}
                    onClick={() => {
                        onSelectCategory(productCategory.id)
                    }}>
                    {productCategory.attributes.name}
                </Button>
            </Nav.Item>
        )
    });

    return (
        <Nav className='button-list mb-2 d-flex flex-nowrap'>
            <Nav.Item className='button-list__item me-2'>
                <Button variant='light'
                    className={`custom-btn-size ${productCategoryName === 0 ? 'button-list__item-active text-white' : ''}`}
                    onClick={() => onSelectCategory(0)}>
                    {getFormattedMessage('pos-all.categories.label')}
                </Button>
            </Nav.Item>
            <Swiper {...swiperParams}>
                {categoryItem}
            </Swiper>
        </Nav>
    )
};
const mapStateToProps = (state) => {
    const {productCategories} = state;
    return {productCategories}
};

export default connect(mapStateToProps, {fetchAllProductCategories, fetchBrandClickable})(Category);
