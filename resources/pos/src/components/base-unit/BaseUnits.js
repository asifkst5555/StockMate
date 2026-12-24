import React, { useState } from 'react';
import { connect } from 'react-redux';
import MasterLayout from '../MasterLayout';
import { fetchBaseUnits } from '../../store/action/baseUnitsAction';
import ReactDataTable from '../../shared/table/ReactDataTable';
import DeleteBaseUnits from './DeleteBaseUnits';
import CreateBaseUnits from './CreateBaseUnits';
import EditBaseUnits from './EditBaseUnits';
import TabTitle from '../../shared/tab-title/TabTitle';
import { getFormattedMessage, getPermission, placeholderText } from '../../shared/sharedMethod';
import ActionButton from '../../shared/action-buttons/ActionButton';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { Permissions } from '../../constants';
import LifecycleStatusBadge from '../../shared/lifecycle/LifecycleStatusBadge';

const BaseUnits = (props) => {
    const { fetchBaseUnits, baseUnits, totalRecord, isLoading, isCallFetchDataApi, allConfigData } = props;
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
        fetchBaseUnits(filter, true);
    };

    const itemsValue = baseUnits.length >= 0 && baseUnits.map(unit => {
        return {
            name: unit.attributes.name,
            id: unit.id,
            is_active: unit.attributes.is_active ?? true,
            archived_at: unit.attributes.archived_at ?? null,
        }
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
        ...( getPermission(allConfigData?.permissions, Permissions.EDIT_UNITS) ||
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
            <TabTitle title={placeholderText('base-units.title')} />
            <ReactDataTable 
                columns={columns} 
                items={itemsValue} 
                onChange={onChange} 
                isLoading={isLoading}
                AddButton={getPermission(allConfigData?.permissions, Permissions.CREATE_UNITS) && <CreateBaseUnits />} 
                title={getFormattedMessage('base-unit.title')} 
                isCallFetchDataApi={isCallFetchDataApi}
                isLifecycleFilter
                lifecycleMode="master"
                totalRows={totalRecord} isUnitFilter />
            <EditBaseUnits handleClose={handleClose} show={editModel} unit={unit} />
            <DeleteBaseUnits onClickDeleteModel={onClickDeleteModel} deleteModel={deleteModel}
                onDelete={isDelete} />
        </MasterLayout>
    )
};

const mapStateToProps = (state) => {
    const { baseUnits, totalRecord, isLoading, isCallFetchDataApi, allConfigData } = state;
    return { baseUnits, totalRecord, isLoading, isCallFetchDataApi, allConfigData }
};

export default connect(mapStateToProps, { fetchBaseUnits })(BaseUnits);

