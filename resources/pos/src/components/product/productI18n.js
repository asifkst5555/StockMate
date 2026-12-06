import { useContext } from "react";
import { IntlContext } from "react-intl";

/**
 * Safe translation hook that works both inside <IntlProvider> and in isolated unit tests.
 */
export const useProductTranslator = () => {
    const intl = useContext(IntlContext);

    return (id, fallback) => {
        if (intl && intl.messages && Object.prototype.hasOwnProperty.call(intl.messages, id)) {
            return intl.formatMessage({ id });
        }
        return fallback;
    };
};
