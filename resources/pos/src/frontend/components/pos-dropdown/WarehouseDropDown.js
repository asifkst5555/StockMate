import React, {useEffect} from 'react';
import {InputGroup} from 'react-bootstrap-v5';
import Select from 'react-select';
import { orangeSelectStyles, orangeSelectTheme } from '../../../shared/select/orangeSelectTheme';
import {connect} from 'react-redux';
import {fetchAllWarehouses} from '../../../store/action/warehouseAction';
import { getFormattedMessage } from '../../../shared/sharedMethod';
import { posSelectStyles, posSelectTheme } from '../../shared/posSelectTheme';

const WarehouseDropDown = (props) => {
    const {setSelectedOption, selectedOption, warehouses, fetchAllWarehouses} = props;

    const warehouseOption = warehouses && warehouses
        .filter((warehouse) => warehouse?.attributes?.pos_enabled !== false)
        .map((warehouse) => {
            return {value: warehouse.id, label: warehouse.attributes.name}
        });

    useEffect(() => {
        fetchAllWarehouses();
    },[]);

    const onChangeWarehouse = (obj) => {
        setSelectedOption(obj);
    };

    return (
        <div
            className='select-box col-6 ps-sm-2 px-2 position-relative'
            title={selectedOption?.label || 'Choose Warehouse'}
        >
            <InputGroup>
                <InputGroup.Text id='basic-addon1' className='bg-transparent position-absolute border-0 z-index-1 input-group-text py-2 px-3'>
                    <i className="bi bi-house fs-3 text-gray-900" />
                </InputGroup.Text>
                <Select
                    placeholder='Choose Warehouse'
                    defaultValue={selectedOption}
                    value={selectedOption}
                    onChange={onChangeWarehouse}
                    theme={orangeSelectTheme}
                    styles={orangeSelectStyles}
                    options={warehouseOption}
                    noOptionsMessage={() => getFormattedMessage('no-option.label')}
                    theme={posSelectTheme}
                    styles={posSelectStyles}
                />
            </InputGroup>
        </div>
    )
};

const mapStateToProps = (state) => {
    const {warehouses} = state;
    return {warehouses}
};
export default connect(mapStateToProps, {fetchAllWarehouses})(WarehouseDropDown);
