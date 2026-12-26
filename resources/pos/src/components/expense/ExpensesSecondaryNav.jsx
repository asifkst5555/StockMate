import React from "react";
import { Link, useLocation } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faMoneyBills,
    faCalendarCheck,
    faClockRotateLeft,
} from "@fortawesome/free-solid-svg-icons";
import "./RecurringExpenses.css";

const ExpensesSecondaryNav = () => {
    const location = useLocation();
    const pathname = location.pathname || "";

    const isHistory = pathname.includes("/recurring-expenses/history");
    const isRecurring =
        !isHistory && pathname.includes("/recurring-expenses");
    const isAllExpenses = !isHistory && !isRecurring;

    return (
        <nav
            className="sm-exp-tabs"
            aria-label="Expense Management sections"
        >
            <Link
                to="/user/expenses"
                className={`sm-exp-tab-link ${
                    isAllExpenses ? "sm-exp-tab-link--active" : ""
                }`}
            >
                <FontAwesomeIcon icon={faMoneyBills} />
                <span>All Expenses</span>
            </Link>
            <Link
                to="/user/recurring-expenses"
                className={`sm-exp-tab-link ${
                    isRecurring ? "sm-exp-tab-link--active" : ""
                }`}
            >
                <FontAwesomeIcon icon={faCalendarCheck} />
                <span>Recurring Expenses</span>
            </Link>
            <Link
                to="/user/recurring-expenses/history"
                className={`sm-exp-tab-link ${
                    isHistory ? "sm-exp-tab-link--active" : ""
                }`}
            >
                <FontAwesomeIcon icon={faClockRotateLeft} />
                <span>Recurring History</span>
            </Link>
        </nav>
    );
};

export default ExpensesSecondaryNav;
