 import React from 'react';
import {Link} from 'react-router-dom';
import {getFormattedMessage} from '../../shared/sharedMethod';

const HeaderTitle = (props) => {
    const {title, subtitle, to, button, handleBackButton,  editLink} = props;
    return (
    <div className='d-md-flex align-items-center justify-content-between mb-5'>
        <div>
            {title ? <h1 className='mb-0'>{title}</h1> : ''}
            {subtitle ? <p className='text-muted small mb-0 mt-1'>{subtitle}</p> : null}
        </div>
        <div className='text-end mt-4 mt-md-0'>
            {editLink ? <Link to={editLink}
                              className='btn btn-outline-primary me-2'>{getFormattedMessage('globally.edit-btn')}</Link> : null}
            {button ?  
                <button className='btn btn-outline-primary' onClick={handleBackButton}>{getFormattedMessage('globally.back-btn')}</button>
            :
            to ? <Link to={to}
            className='btn btn-outline-primary'>{getFormattedMessage('globally.back-btn')}</Link> : null
            }
            
        </div>
    </div>
    )
};

export default HeaderTitle;
