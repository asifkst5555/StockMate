import React, { useEffect } from 'react';
import { connect } from 'react-redux';
import { useParams } from 'react-router-dom';
import { fetchWarehouse } from '../../store/action/warehouseAction';
import WarehouseForm from './WarehouseForm';
import HeaderTitle from '../header/HeaderTitle';
import MasterLayout from '../MasterLayout';
import { getFormattedMessage } from '../../shared/sharedMethod';
import TopProgressBar from '../../shared/components/loaders/TopProgressBar';

const EditWarehouse = (props) => {
    const { fetchWarehouse, warehouses } = props;
    const { id } = useParams();

    useEffect(() => {
        fetchWarehouse(id);
    }, [id]);

    const itemsValue = warehouses && warehouses.length === 1 && warehouses.map((warehouse) => ({
        store_id: warehouse.attributes.store_id || '',
        name: warehouse.attributes.name || '',
        code: warehouse.attributes.code || '',
        warehouse_type: warehouse.attributes.warehouse_type || 'branch',
        phone: warehouse.attributes.phone || '',
        country: warehouse.attributes.country || '',
        city: warehouse.attributes.city || '',
        address: warehouse.attributes.address || '',
        email: warehouse.attributes.email || '',
        zip_code: warehouse.attributes.zip_code || '',
        status: warehouse.attributes.status !== false,
        pos_enabled: warehouse.attributes.pos_enabled !== false,
        id: warehouse.id,
    }));

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle title={getFormattedMessage('warehouse.edit.title')} to="/user/warehouse" />
            {warehouses.length === 1 && <WarehouseForm singleWarehouse={itemsValue} id={id} />}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { warehouses } = state;
    return { warehouses };
};

export default connect(mapStateToProps, { fetchWarehouse })(EditWarehouse);
