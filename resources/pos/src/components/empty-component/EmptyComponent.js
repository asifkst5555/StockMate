import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faInbox } from '@fortawesome/free-solid-svg-icons';
import { getFormattedMessage } from '../../shared/sharedMethod';
import Spinner from "../../shared/components/loaders/Spinner";

const EmptyComponent = (props) => {
    const { isLoading } = props;

    return (
        <>
            {isLoading ? <Spinner /> :
                <div className="sm-empty-state px-3 py-6 text-center">
                    <div className="sm-empty-state__icon mx-auto mb-3">
                        <FontAwesomeIcon icon={faInbox} />
                    </div>
                    <div className="sm-empty-state__text fw-semibold text-muted">
                        {getFormattedMessage('react-data-table.no-record-found.label')}
                    </div>
                </div>
            }
        </>
    );
};

export default EmptyComponent;
