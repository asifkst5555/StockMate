import React, { useEffect } from 'react';
import { Card, Row, Table } from 'react-bootstrap';
import { connect } from 'react-redux';
import { getFormattedMessage } from '../../shared/sharedMethod';
import { fetchStockAlert } from "../../store/action/stockAlertAction";

const StockAlert = ( props ) => {
    const {
        fetchStockAlert,
        stockAlertDetails,
        warehouseId,
        refreshTick = 0,
        skipInitialFetch = false,
    } = props;

    useEffect( () => {
        if ( skipInitialFetch ) return;
        fetchStockAlert( {
            warehouse_id: warehouseId || 'all',
        } );
    }, [skipInitialFetch, warehouseId, refreshTick, fetchStockAlert] );

    return (
        <div className='pt-6'>
            <Row className='g-4'>
                <div className='col-12'>
                    <Card>
                        <Card.Header className='pb-0 px-10'>
                            <h5 className="mb-0">{getFormattedMessage( "dashboard.stockAlert.title" )}</h5>
                        </Card.Header>
                        <Card.Body className='pt-7 pb-2'>
                            <Table responsive>
                                <thead>
                                    <tr>
                                        <th>{getFormattedMessage( "globally.code.label" )}</th>
                                        <th>{getFormattedMessage( "product.title" )}</th>
                                        <th>{getFormattedMessage( "warehouse.title" )}</th>
                                        <th>{getFormattedMessage( "globally.detail.quantity" )}</th>
                                        <th>{getFormattedMessage( "dashboard.stockAlert.alertQuantity.label" )}</th>
                                    </tr>
                                </thead>
                                <tbody className='text-nowrap'>
                                    {stockAlertDetails && stockAlertDetails.map( ( alert, index ) => {
                                        return (
                                            <tr key={index}>
                                                <td className='py-4'>{alert.code}</td>
                                                <td className='py-4'>{alert.name}</td>
                                                <td className='py-4'>{alert.stock.warehouse.name}</td>
                                                <td className='py-4'>
                                                    <div>
                                                        <div className='badge bg-light-info me-2'><span>{alert.stock.quantity}</span></div>
                                                        <span className='badge bg-light-success me-2'><span>{alert.stock.product_unit_name}</span></span>
                                                    </div>
                                                </td>
                                                <td className='py-4'>
                                                    <div>
                                                        <div className="badge bg-light-danger me-2">{alert.stock_alert !== 'null' && alert.stock_alert !== null ? alert.stock_alert : 0}</div>
                                                        <span className='badge bg-light-success me-2'><span>{alert.stock.product_unit_name}</span></span>
                                                     </div>
                                                </td>
                                            </tr>
                                        )
                                    } )}
                                </tbody>
                            </Table>
                        </Card.Body>
                    </Card>
                </div>
            </Row>
        </div>
    )
}

const mapStateToProps = ( state ) => {
    const { stockAlertDetails } = state;
    return { stockAlertDetails }
};

export default connect( mapStateToProps, { fetchStockAlert } )( StockAlert );
