import React, { useEffect, useState } from 'react';
import { Row, Tab, Tabs } from 'react-bootstrap';
import MasterLayout from '../../MasterLayout';
import TabTitle from '../../../shared/tab-title/TabTitle';
import { getFormattedMessage, placeholderText } from '../../../shared/sharedMethod';
import { useParams, useNavigate } from 'react-router-dom';
import PurchaseTab from "./supplier-tab/PurchaseTabs";
import PurchaseReturnTabs from "./supplier-tab/PurchaseReturnTabs";
import HeaderTitle from '../../header/HeaderTitle';
import { useDispatch, useSelector } from 'react-redux';
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import Widget from "../../../shared/Widget/Widget";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faArrowLeft, faArrowRight, faCartPlus } from "@fortawesome/free-solid-svg-icons";
import { fetchSupplierReportWidget } from "../../../store/action/supplierReportWidgetAction";
import DocumentActionMenu from "../../../shared/documents/DocumentActionMenu";

const SupplierReportDetails = () => {
    const [ key, setKey ] = useState( 'purchase' );
    const { id } = useParams();
    const navigate = useNavigate();
    const dispatch = useDispatch()
    const { supplierReportWidgetData, frontSetting, allConfigData } = useSelector( state => state )
    const currencySymbol = frontSetting && frontSetting.value && frontSetting.value.currency_symbol

    useEffect( () => {
        id && dispatch( fetchSupplierReportWidget( id ) )
    }, [ id ] )

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle title={getFormattedMessage( 'supplier.report.details.title' )} to='/user/report/suppliers' />
            <TabTitle title={placeholderText( 'supplier.report.details.title' )} />
            <div className="d-flex flex-wrap justify-content-end gap-2 mb-3">
                <button
                    type="button"
                    className="btn btn-outline-primary btn-sm"
                    onClick={() => navigate(`/user/suppliers/${id}/ledger`)}
                >
                    Open Supplier Ledger
                </button>
                <DocumentActionMenu
                    documentType="report"
                    allowThermal={false}
                    currencySymbol={currencySymbol || '৳'}
                    label="Print / PDF Ledger"
                    documentData={{
                        title: 'SUPPLIER LEDGER SUMMARY',
                        reference: `SUPP-${id || ''}`,
                        date: new Date().toISOString().slice(0, 10),
                        store: {
                            name: frontSetting?.value?.company_name || frontSetting?.value?.store_name || "",
                            address: frontSetting?.value?.address || '',
                            phone: frontSetting?.value?.phone || '',
                        },
                        columns: [
                            { key: 'metric', label: 'Ledger Summary' },
                            { key: 'value', label: 'Amount / Count', align: 'right' },
                        ],
                        rows: [
                            { metric: 'Purchases Count', value: supplierReportWidgetData?.purchases_count ?? '0' },
                            { metric: 'Purchase Returns Count', value: supplierReportWidgetData?.purchases_returns_count ?? '0' },
                            { metric: 'Total Purchases Amount', value: `${currencySymbol || '৳'}${parseFloat(supplierReportWidgetData?.purchases_total_amount || 0).toFixed(2)}` },
                            { metric: 'Total Purchase Returns', value: `${currencySymbol || '৳'}${parseFloat(supplierReportWidgetData?.purchases_returns_total_amount || 0).toFixed(2)}` },
                        ],
                        summary: {
                            grandTotal: parseFloat(supplierReportWidgetData?.purchases_total_amount || 0),
                        },
                    }}
                />
            </div>
            <Row className='g-4 justify-content-center'>
                <Widget title={getFormattedMessage( 'purchases.title' )}
                    className='bg-success' iconClass='bg-green-300'
                    icon={<FontAwesomeIcon icon={faCartPlus} className='fs-1-xl text-white' />} currency={''}
                    value={String( parseInt( supplierReportWidgetData?.purchases_count ?? 0, 10 ) || 0 )} />
                <Widget title={getFormattedMessage( 'dashboard.purchaseReturn.title' )}
                    className='bg-warning' iconClass='bg-yellow-300'
                    icon={<FontAwesomeIcon icon={faArrowLeft} className='fs-1-xl text-white' />}
                    currency={''}
                    value={String( parseInt( supplierReportWidgetData?.purchases_returns_count ?? 0, 10 ) || 0 )} />
                <Widget title={getFormattedMessage( 'purchases.total.amount.title' )}
                    className='bg-info' iconClass='bg-blue-300'
                    icon={<FontAwesomeIcon icon={faArrowRight} className='fs-1-xl text-white' />}
                    currency={currencySymbol}
                    value={supplierReportWidgetData?.purchases_total_amount ? parseFloat( supplierReportWidgetData?.purchases_total_amount ).toFixed( 2 ) : '0.00'} />
                <Widget title={getFormattedMessage( 'purchases-return.total.amount.title' )}
                    className='bg-info' iconClass='bg-blue-300'
                    icon={<FontAwesomeIcon icon={faArrowRight} className='fs-1-xl text-white' />}
                    currency={currencySymbol}
                    value={supplierReportWidgetData?.purchases_returns_total_amount ? parseFloat( supplierReportWidgetData?.purchases_returns_total_amount ).toFixed( 2 ) : '0.00'} />
            </Row>
            <div className="card mt-4 mb-2">
                <div className="card-body py-3">
                    <div className="row g-3 text-center">
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Opening Balance</div>
                            <div className="fw-bold">{currencySymbol}{parseFloat(supplierReportWidgetData?.opening_balance || 0).toFixed(2)}</div>
                        </div>
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Cash Paid</div>
                            <div className="fw-bold text-success">{currencySymbol}{parseFloat(supplierReportWidgetData?.total_paid_amount || 0).toFixed(2)}</div>
                        </div>
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Cash Refunded</div>
                            <div className="fw-bold text-info">{currencySymbol}{parseFloat(supplierReportWidgetData?.total_refunded_amount || 0).toFixed(2)}</div>
                        </div>
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Advance Credit</div>
                            <div className="fw-bold text-primary">{currencySymbol}{parseFloat(supplierReportWidgetData?.advance_credit || 0).toFixed(2)}</div>
                        </div>
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Open PO Due</div>
                            <div className="fw-bold text-warning">{currencySymbol}{parseFloat(supplierReportWidgetData?.total_due_amount || 0).toFixed(2)}</div>
                        </div>
                        <div className="col-6 col-md-2">
                            <div className="text-muted small">Statement Balance</div>
                            <div className="fw-bold">{currencySymbol}{parseFloat(supplierReportWidgetData?.statement_balance || 0).toFixed(2)}</div>
                        </div>
                    </div>
                </div>
            </div>
            <Tabs defaultActiveKey='purchase' id='uncontrolled-tab-example' onSelect={( k ) => setKey( k )}
                className='mt-7 mb-5'>
                <Tab eventKey='purchase' title={getFormattedMessage( 'purchase.title' )}
                    tabClassName='position-relative mb-3 me-7'>
                    <div className='w-100 mx-auto'>
                        {key === 'purchase' && <PurchaseTab allConfigData={allConfigData} id={id} />}
                    </div>
                </Tab>
                <Tab eventKey='purchase-return' title={getFormattedMessage( 'purchases.return.title' )}
                    tabClassName='position-relative mb-3 me-7'>
                    <div className='w-100 mx-auto'>
                        {key === 'purchase-return' && <PurchaseReturnTabs allConfigData={allConfigData} id={id} />}
                    </div>
                </Tab>
            </Tabs>
        </MasterLayout>
    )
}

export default SupplierReportDetails;
