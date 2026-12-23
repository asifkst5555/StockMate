import React, { memo, useEffect, useState } from 'react';
import { connect } from 'react-redux';
import { useParams } from 'react-router-dom';
import RoleForm from './RoleForm';
import { fetchRole } from '../../store/action/roleAction';
import MasterLayout from '../MasterLayout';
import HeaderTitle from '../header/HeaderTitle';
import { fetchPermissions } from '../../store/action/permissionAction';
import { getFormattedMessage, getPermission } from "../../shared/sharedMethod";
import { Permissions } from '../../constants';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import Spinner from "../../shared/components/loaders/Spinner";

const EditRole = (props) => {
    const { roles, fetchRole, fetchPermissions, isLoading, permissions, allConfigData, isReadOnly = false } = props;
    const { id } = useParams();
    const [extraPermissions, setExtraPermissions] = useState([]);

    const mergeRolePermissions = (allPermissions, selectedPermissions) => {
        return allPermissions.map(permission => {
            const matchedPermission = selectedPermissions?.find(p => p.id === permission.id);
            const selectedChildPermissions = matchedPermission?.child_permissions || [];

            return {
                id: permission.id,
                name: permission.attributes.name,
                attributes: {
                    ...permission.attributes,
                    child_permissions: permission.attributes.child_permissions.map(child => ({
                        ...child,
                        selected: selectedChildPermissions.some(sel => sel.id === child.id && sel.selected)
                    }))
                }
            };
        });
    };

    const matchedRole = roles.find((r) => String(r.id) === String(id)) || (roles.length === 1 ? roles[0] : null);
    const itemsValue = matchedRole ? [{
        name: matchedRole.attributes.display_name || matchedRole.attributes.name,
        permissions: mergeRolePermissions(permissions, matchedRole.attributes.permissions || [])
    }] : [];

    const extraIds = new Set(extraPermissions.map((ep) => Number(ep.id)));
    const initialSelectedExtraIds = (matchedRole?.attributes?.assigned_permissions || [])
        .map((p) => Number(p.id))
        .filter((pid) => extraIds.has(pid));

    const isSystemPreset = Boolean(
        matchedRole?.attributes?.is_system_preset ||
        matchedRole?.attributes?.is_system ||
        matchedRole?.attributes?.is_default
    );
    const effectiveReadOnly = isReadOnly || isSystemPreset;
    const canClone =
        getPermission(allConfigData?.permissions, Permissions.CREATE_ROLES) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_ROLES);

    useEffect(() => {
        Promise.resolve(fetchPermissions()).then((extras) => {
            if (Array.isArray(extras)) {
                setExtraPermissions(extras);
            }
        });
        fetchRole(id);
    }, [id]);

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle
                title={effectiveReadOnly ? "View Role Permissions" : getFormattedMessage("role.edit.title")}
                to='/user/roles'
            />
            {isLoading ? (
                <Spinner />
            ) : (
                itemsValue.length === 1 && (
                    <RoleForm
                        singleRole={itemsValue[0]}
                        id={id}
                        extraPermissions={extraPermissions}
                        initialSelectedExtraIds={initialSelectedExtraIds}
                        assignedUsersCount={Number(matchedRole?.attributes?.users_count ?? 0)}
                        isReadOnly={effectiveReadOnly}
                        isSystemPreset={isSystemPreset}
                        canClone={canClone}
                    />
                )
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { roles, permissions, isLoading, allConfigData } = state;
    return {
        roles,
        permissions,
        isLoading,
        allConfigData,
    };
};

export default connect(mapStateToProps, { fetchRole, fetchPermissions })(memo(EditRole));
