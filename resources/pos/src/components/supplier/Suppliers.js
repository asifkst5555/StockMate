import React, { useState } from 'react';
import { connect } from 'react-redux';
import { useNavigate } from 'react-router-dom';
import moment from 'moment';
import MasterLayout from '../MasterLayout';
import { fetchSuppliers } from '../../store/action/supplierAction';
import ReactDataTable from '../../shared/table/ReactDataTable';
import DeleteSupplier from './DeleteSupplier';
import TabTitle from '../../shared/tab-title/TabTitle';
import { getFormattedDate, getFormattedMessage, getPermission, placeholderText } from '../../shared/sharedMethod';
import ActionButton from '../../shared/action-buttons/ActionButton';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import ImportSuppliersModel from './ImportSuppliersModel'
import { Permissions } from '../../constants';
import LifecycleStatusBadge from '../../shared/lifecycle/LifecycleStatusBadge';

const Suppliers = ( props ) => {
    const { fetchSuppliers, suppliers, totalRecord, isLoading, allConfigData, callAPIAfterImport, isCallFetchDataApi } = props;
    const [ deleteModel, setDeleteModel ] = useState( false );
    const [ isDelete, setIsDelete ] = useState( null );
    const [ importSuppliers, setImportSuppliers ] = useState( false );

    const handleClose = () => {
        setImportSuppliers( !importSuppliers );
    };
    const navigate = useNavigate()

    const onClickDeleteModel = ( isDelete = null ) => {
        setDeleteModel( !deleteModel );
        setIsDelete( isDelete );
    };

    const onChange = ( filter ) => {
        fetchSuppliers( filter, true );
    };

    const goToEditProduct = ( item ) => {
        const id = item.id
        navigate( `/user/suppliers/edit/${id}` )
    };

    const itemsValue = suppliers.length >= 0 && suppliers.map( supplier => ( {
        date: getFormattedDate( supplier.attributes.created_at, allConfigData && allConfigData ),
        time: moment( supplier.attributes.created_at ).format( 'LT' ),
        name: supplier.attributes.name,
        phone: supplier.attributes.phone,
        country: supplier.attributes.country,
        city: supplier.attributes.city,
        email: supplier.attributes.email,
        id: supplier.id,
        is_active: supplier.attributes.is_active ?? true,
        archived_at: supplier.attributes.archived_at ?? null,
    } ) );

    const columns = [
        {
            name: getFormattedMessage( 'supplier.title' ),
            selector: row => row.name,
            sortable: true,
            sortField: 'name',
            cell: row => {
                return <div>
                    <div className='d-flex align-items-center gap-2'>
                        <span className='text-primary'>{row.name}</span>
                        {row.is_active === false && <LifecycleStatusBadge record={row} mode="master" />}
                    </div>
                    <div>{row.email}</div>
                </div>
            }
        },
        {
            name: getFormattedMessage( 'globally.input.phone-number.label' ),
            selector: row => row.phone,
            sortField: 'phone',
            sortable: true,
        },
        {
            name: getFormattedMessage( 'globally.react-table.column.created-date.label' ),
            selector: row => row.date,
            sortField: 'created_at',
            sortable: true,
            cell: row => {
                return (
                    <span className='badge bg-light-info'>
                        <div className='mb-1'>{row.time}</div>
                        {row.date}
                    </span>
                )
            }
        },
        {
            name: getFormattedMessage('react-data-table.action.column.label'),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: '180px',
            cell: row => (
                <div className="d-flex align-items-center justify-content-end gap-2">
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-primary py-1 px-2"
                        title="Supplier Ledger"
                        onClick={(e) => {
                            e.stopPropagation();
                            navigate(`/user/suppliers/${row.id}/ledger`);
                        }}
                    >
                        Ledger
                    </button>
                    {(getPermission(allConfigData?.permissions, Permissions.EDIT_SUPPLIERS) ||
                    getPermission(allConfigData?.permissions, Permissions.DELETE_SUPPLIERS)) ? (
                        <ActionButton
                            item={row}
                            goToEditProduct={goToEditProduct}
                            isEditMode={getPermission(allConfigData?.permissions, Permissions.EDIT_SUPPLIERS)}
                            onClickDeleteModel={onClickDeleteModel}
                            isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_SUPPLIERS)}
                        />
                    ) : null}
                </div>
            )
        }
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText( 'suppliers.title' )} />
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                searchPlaceholder="Search suppliers by name, email, or phone..."
                onChange={onChange}
                isLoading={isLoading}
                {...(getPermission(allConfigData?.permissions, Permissions.CREATE_SUPPLIERS) &&
                {
                    to: "/user/suppliers/create",
                    buttonValue: getFormattedMessage("suppliers.create.title")
                }
                )}
                buttonImport={getPermission(allConfigData?.permissions, Permissions.CREATE_SUPPLIERS)}
                goToImport={handleClose}
                totalRows={totalRecord}
                importBtnTitle={'suppliers.import.title'}
                isLifecycleFilter
                lifecycleMode="master"
                isCallFetchDataApi={isCallFetchDataApi}
                callAPIAfterImport={callAPIAfterImport}
            />
            <DeleteSupplier onClickDeleteModel={onClickDeleteModel} deleteModel={deleteModel} onDelete={isDelete} />
            {importSuppliers && <ImportSuppliersModel handleClose={handleClose} show={importSuppliers} />}
        </MasterLayout>
    )
};

const mapStateToProps = ( state ) => {
    const { suppliers, totalRecord, isLoading, allConfigData, callAPIAfterImport, isCallFetchDataApi } = state;
    return { suppliers, totalRecord, isLoading, allConfigData, callAPIAfterImport, isCallFetchDataApi }
};

export default connect( mapStateToProps, { fetchSuppliers } )( Suppliers );

