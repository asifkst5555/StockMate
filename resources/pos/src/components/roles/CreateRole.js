import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { connect } from 'react-redux';
import RoleForm from './RoleForm';
import { addRole } from '../../store/action/roleAction';
import MasterLayout from '../MasterLayout';
import HeaderTitle from '../header/HeaderTitle';
import { fetchPermissions } from '../../store/action/permissionAction';
import { getFormattedMessage } from "../../shared/sharedMethod";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";

const CreateRole = (props) => {
    const { addRole, fetchPermissions, permissions } = props;
    const navigate = useNavigate();
    const [extraPermissions, setExtraPermissions] = useState([]);

    useEffect(() => {
        Promise.resolve(fetchPermissions()).then((extras) => {
            if (Array.isArray(extras)) {
                setExtraPermissions(extras);
            }
        });
    }, []);

    const addRolesData = (formValue) => {
        addRole(formValue, navigate);
    };

    const prepareFormOption = {
        addRolesData,
        permissionsArray: permissions,
        extraPermissions,
    };

    return (
        <>
            <MasterLayout>
                <TopProgressBar />
                <HeaderTitle title={getFormattedMessage("role.create.title")} to='/user/roles' />
                {permissions.length !== 0 && <RoleForm {...prepareFormOption} />}
            </MasterLayout>
        </>
    );
};

const mapStateToProps = (state) => {
    const { permissions } = state;
    return { permissions };
};

export default connect(mapStateToProps, { addRole, fetchPermissions })(CreateRole);
