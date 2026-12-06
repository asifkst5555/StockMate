import React from 'react';
import CustomerDropDown from "../pos-dropdown/CustomerDropdown";
import WarehouseDropDown from "../pos-dropdown/WarehouseDropDown";
import StoreSwitcher from "../pos-dropdown/StoreSwitcher";

const PosHeader = (props) => {
    const {
        setSelectedCustomerOption,
        selectedCustomerOption,
        setSelectedOption,
        selectedOption,
        customerModel,
        updateCustomer,
        onRequestStoreSwitch,
        isSwitchingStore,
        isSubmittingCheckout,
    } = props;

    return (
        <div className='top-nav my-0'>
            <div className="pos-topbar__left-group grp-select">
                <StoreSwitcher
                    onRequestStoreSwitch={onRequestStoreSwitch}
                    isSwitching={isSwitchingStore}
                    disabled={isSubmittingCheckout}
                />
                <CustomerDropDown
                    setSelectedCustomerOption={setSelectedCustomerOption}
                    selectedCustomerOption={selectedCustomerOption}
                    customerModel={customerModel}
                    updateCustomer={updateCustomer}
                />
                <WarehouseDropDown
                    setSelectedOption={setSelectedOption}
                    selectedOption={selectedOption}
                />
            </div>
        </div>
    );
};

export default PosHeader;
