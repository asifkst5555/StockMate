import React, {useEffect, useState} from 'react';
import {Tab, Tabs} from 'react-bootstrap';
import MasterLayout from '../../MasterLayout';
import TabTitle from '../../../shared/tab-title/TabTitle';
import {getFormattedMessage, placeholderText} from '../../../shared/sharedMethod';
import SaleTabs from './stockDetails/SaleTabs';
import {useParams} from 'react-router-dom';
import SaleReturnTabs from './stockDetails/SaleReturnTabs';
import PurchaseTab from './stockDetails/PurchaseTabs';
import PurchaseReturnTabs from './stockDetails/PurchaseReturnTabs';
import HeaderTitle from '../../header/HeaderTitle';
import {connect} from 'react-redux';
import {stockDetailsWarehouseAction} from '../../../store/action/stockDetailsWarehouse';
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import DocumentActionMenu from "../../../shared/documents/DocumentActionMenu";

const StockDetails = (props) => {
    const {stockDetailsWarehouseAction, stockWarehouse, allConfigData} = props;
    const [key, setKey] = useState('sales');
    const {id} = useParams();

    useEffect(() => {
        stockDetailsWarehouseAction(id);
    }, []);

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle title={getFormattedMessage('stock.report.details.title')} to='/user/report/report-stock'/>
            <TabTitle title={placeholderText('stock.report.details.title')}/>
            <div className='d-flex justify-content-end mb-3'>
                <DocumentActionMenu
                    documentType="report"
                    allowThermal={false}
                    label="Print / PDF Stock Details"
                    documentData={{
                        title: 'PRODUCT STOCK DETAILS',
                        reference: `PROD-${id || ''}`,
                        date: new Date().toISOString().slice(0, 10),
                        filters: [{ label: 'Active Tab', value: key }],
                        columns: [
                            { key: 'warehouse', label: 'Warehouse' },
                            { key: 'quantity', label: 'Quantity', align: 'right' },
                        ],
                        rows: (Array.isArray(stockWarehouse) ? stockWarehouse : []).map((w) => ({
                            warehouse: w?.warehouse_name || w?.name || 'Warehouse',
                            quantity: w?.quantity ?? 0,
                        })),
                    }}
                />
            </div>
            <div className='card'>
                <div className='m-auto mb-5 col-12 mt-5 text-center'>
                    <h3>{stockWarehouse[0] && stockWarehouse[0].product.name}</h3>
                </div>
                <div className='col-md-5 ms-5'>
                    <table className='table table-responsive'>
                        <thead>
                        <tr>
                            <th>
                                {getFormattedMessage('warehouse.title')}
                            </th>
                            <th>
                                {getFormattedMessage('globally.detail.quantity')}
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        {stockWarehouse && stockWarehouse.map((warehouse, index) => {
                            return (
                                <tr key={index}>
                                    <td>{warehouse.warehouse.name}</td>
                                    <td>{(warehouse.quantity).toFixed(2)} {warehouse?.product_unit_name?.name}</td>
                                </tr>
                            )
                        })}
                        {!stockWarehouse.length &&
                        <tr>
                            <td colSpan={5} className='fs-5 px-3 py-6 text-center'>
                                {getFormattedMessage('sale.product.table.no-data.label')}
                            </td>
                        </tr>}
                        </tbody>
                    </table>
                </div>
            </div>
                <Tabs defaultActiveKey='sales' id='uncontrolled-tab-example' onSelect={(k) => setKey(k)}
                      className='mt-7 mb-5'>
                    <Tab eventKey='sales' title={getFormattedMessage('sales.title')}
                         tabClassName='position-relative mb-3 me-7'>
                        <div className='w-100 mx-auto'>
                            {key === 'sales' && <SaleTabs allConfigData={allConfigData} id={id}/>}
                        </div>
                    </Tab>
                    <Tab eventKey='sales-return' title={getFormattedMessage('sales-return.title')}
                         tabClassName='position-relative mb-3 me-7'>
                        <div className='w-100 mx-auto'>
                            {key === 'sales-return' && <SaleReturnTabs allConfigData={allConfigData} id={id}/>}
                        </div>
                    </Tab>
                    <Tab eventKey='purchase' title={getFormattedMessage('purchase.title')}
                         tabClassName='position-relative mb-3 me-7'>
                        <div className='w-100 mx-auto'>
                            {key === 'purchase' && <PurchaseTab allConfigData={allConfigData} id={id}/>}
                        </div>
                    </Tab>
                    <Tab eventKey='purchase-return' title={getFormattedMessage('purchases.return.title')}
                         tabClassName='position-relative mb-3 me-7'>
                        <div className='w-100 mx-auto'>
                            {key === 'purchase-return' && <PurchaseReturnTabs allConfigData={allConfigData} id={id}/>}
                        </div>
                    </Tab>
                </Tabs>
        </MasterLayout>
    )
}
const mapStateToProps = (state) => {
    const {stockWarehouse, allConfigData} = state;
    return {stockWarehouse, allConfigData}
};

export default connect(mapStateToProps, {stockDetailsWarehouseAction})(StockDetails);
