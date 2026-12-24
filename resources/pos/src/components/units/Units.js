import React, {useState} from 'react';
import {connect} from 'react-redux';
import moment from 'moment';
import MasterLayout from '../MasterLayout';
import {fetchUnits} from '../../store/action/unitsAction';
import ReactDataTable from '../../shared/table/ReactDataTable';
import DeleteUnits from './DeleteUnits';
import CreateUnits from './CreateUnits';
import EditUnits from './EditUnits';
import TabTitle from '../../shared/tab-title/TabTitle';
import {getFormattedDate, getFormattedMessage, getPermission, placeholderText} from '../../shared/sharedMethod';
import ActionButton from '../../shared/action-buttons/ActionButton';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { Permissions } from '../../constants';
import LifecycleStatusBadge from '../../shared/lifecycle/LifecycleStatusBadge';

const Units = (props) => {
    const {fetchUnits, units, totalRecord, isLoading, allConfigData, isCallFetchDataApi} = props;
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [editModel, setEditModel] = useState(false);
    const [unit, setUnit] = useState();

    const handleClose = (item) => {
        setEditModel(!editModel);
        setUnit(item);
    };

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const onChange = (filter) => {
        fetchUnits(filter, true);
    };

    const itemsValue = units.length >= 0 && units.map(unit => {
        return (
            {
                date: getFormattedDate(unit.attributes.created_at, allConfigData && allConfigData),
                time: moment(unit.attributes.created_at).format('LT'),
                name: unit.attributes.name,
                short_name: unit.attributes.short_name,
                base_unit: unit.attributes.base_unit_name?.name ? unit.attributes.base_unit_name?.name : 'N/A',
                id: unit.id,
                is_active: unit.attributes.is_active ?? true,
                archived_at: unit.attributes.archived_at ?? null,
            }
        )
    });

    const columns = [
        {
            name: getFormattedMessage('globally.input.name.label'),
            selector: row => row.name,
            sortField: 'name',
            sortable: true,
            cell: row => (
                <div className="d-flex align-items-center gap-2 flex-wrap">
                    <span>{row.name}</span>
                    {row.is_active === false && (
                        <LifecycleStatusBadge record={row} mode="master" />
                    )}
                </div>
            ),
        },
        {
            name: getFormattedMessage('unit.modal.input.short-name.label'),
            sortField: 'short_name',
            sortable: true,
            cell: row => {
                return <span className='badge bg-light-info'>
                            <span>{row.short_name}</span>
                        </span>
            }
        },
        {
            name: getFormattedMessage('base-unit.title'),
            sortField: 'base_unit',
            sortable: true,
            cell: row => {
                return (
                    row.base_unit  &&
                    <span className='badge bg-light-success'>
                        <span>{row.base_unit}</span>
                    </span>
                )
            }
        },
        {
            name: getFormattedMessage('globally.react-table.column.created-date.label'),
            selector: row => row.date,
            sortField: 'created_at',
            sortable: true,
            cell: row => {
                return (
                    <span className='badge bg-light-info'>
                        <div className='mb-1'>{row.time}</div>
                        <div>{row.date}</div>
                    </span>
                )
            }
        },
        ...(
        getPermission(allConfigData?.permissions, Permissions.EDIT_UNITS) ||
        getPermission(allConfigData?.permissions, Permissions.DELETE_UNITS) ? [{
            name: getFormattedMessage('react-data-table.action.column.label'),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            cell: row =>
                <ActionButton
                    item={row}
                    goToEditProduct={handleClose}
                    isEditMode={getPermission(allConfigData?.permissions, Permissions.EDIT_UNITS)}
                    onClickDeleteModel={onClickDeleteModel}
                    isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_UNITS)}
                />
        }] : [])
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText('units.title')}/>
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                searchPlaceholder="Search units by name or short name..."
                onChange={onChange}
                isLoading={isLoading}
                AddButton={getPermission(allConfigData?.permissions, Permissions.CREATE_UNITS) && <CreateUnits />}
                title={getFormattedMessage('base-unit.title')}
                totalRows={totalRecord}
                isShowFilterField
                isUnitFilter
                isLifecycleFilter
                lifecycleMode="master"
                isCallFetchDataApi={isCallFetchDataApi}
            />
            <EditUnits handleClose={handleClose} show={editModel} unit={unit}/>
            <DeleteUnits onClickDeleteModel={onClickDeleteModel} deleteModel={deleteModel}
                         onDelete={isDelete}/>
        </MasterLayout>
    )
};

const mapStateToProps = (state) => {
    const {units, totalRecord, isLoading, allConfigData, isCallFetchDataApi} = state;
    return {units, totalRecord, isLoading, allConfigData, isCallFetchDataApi}
};

export default connect(mapStateToProps, {fetchUnits})(Units);

