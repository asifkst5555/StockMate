import React, { useEffect } from 'react';
import { connect } from 'react-redux';
import MasterLayout from '../MasterLayout';
import HeaderTitle from '../header/HeaderTitle';
import { useNavigate } from 'react-router-dom';
import { fetchAllWarehouses } from '../../store/action/warehouseAction';
import { addTransfer } from '../../store/action/transfersAction';
import { getFormattedMessage } from "../../shared/sharedMethod";
import TransferForm from "./TransferForm";

const CreateTransfer = ( props ) => {
    const { addTransfer, warehouses, fetchAllWarehouses } = props;
    const navigate = useNavigate();
    useEffect( () => {
        fetchAllWarehouses();
    }, [] );

    const addTtansferData = ( formValue ) => {
        addTransfer( formValue, navigate );
    };

    return (
        <MasterLayout>
            <HeaderTitle title={getFormattedMessage( "transfer.create.title" )} to='/user/transfers' />
            <TransferForm addTtansferData={addTtansferData} warehouses={warehouses} />
        </MasterLayout>
    );
};

const mapStateToProps = ( state ) => {
    const { warehouses, totalRecord } = state;
    return { warehouses, totalRecord }
};

export default connect( mapStateToProps, { addTransfer, fetchAllWarehouses } )( CreateTransfer );
