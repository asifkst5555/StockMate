import React, {useEffect, useState} from 'react';
import {connect} from 'react-redux';
import UserForm from './UserForm';
import {fetchUser} from '../../store/action/userAction';
import {useParams} from 'react-router-dom';
import MasterLayout from '../MasterLayout';
import HeaderTitle from '../header/HeaderTitle';
import {getFormattedMessage} from '../../shared/sharedMethod';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";

const EditUser = (props) => {
    const {fetchUser, users} = props;
    const {id} = useParams();
    const [isEdit, setIsEdit] = useState(false);

    useEffect(() => {
        fetchUser(id);
        setIsEdit(true);
    }, []);

    const itemsValue = users && users.length === 1 && users.map(user => ({
        image: user.attributes.image,
        first_name: user.attributes.first_name,
        last_name: user.attributes.last_name,
        email: user.attributes.email,
        phone: user.attributes.phone,
        stores: user.attributes.stores,
        role_id: user.attributes.role?.id
            ? {
                  value: user.attributes.role.id,
                  label: user.attributes.role.display_name || user.attributes.role.name,
              }
            : "",
        id: user.id
    }));

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle title={getFormattedMessage('user.edit.title')} to='/user/users'/>
            {users.length === 1 && <UserForm singleUser={itemsValue} id={id} isEdit={isEdit}/>}
        </MasterLayout>
    );
}

const mapStateToProps = (state) => {
    const {users} = state;
    return {users}
};

export default connect(mapStateToProps, {fetchUser})(EditUser);
