/**
 * taxCodeState.js
 *
 * What a private customer sees of the tax code in each country, as worked out by the server
 * (TaxCodePolicy::stateMap()) and localized in `wc_el_inv_invoice.tax_code_state`:
 *
 *   { default: 'optional', required: ['IT', 'NL'], hidden: ['US'] }
 *
 * A country in neither list is optional; `default` is the state when the country is not known (empty).
 * The map exists only in the shops where the tax code is managed by the plugin; elsewhere there is no map
 * and stateFor() answers "default": the caller keeps the rules it had before.
 *
 * Minimum length of a tax code filled in outside Italy: `wc_el_inv_invoice.tax_code_min_length`, localized with the
 * map from the one definition the server checks (TaxCodePolicy::MIN_LENGTH). The scripts have no length rule of their
 * own: without that value isTooShort() answers false.
 *
 * Loaded before invoiceFields.js (and the membership scripts), which read the localized object only when
 * they run. stateFor() is a pure function: pass the localized object as second argument to use it without
 * the global one.
 */
;(
    function (root, factory) {
        var api = factory(root);

        if ('object' === typeof module && module.exports) {
            module.exports = api;
        }
        root.wc_el_inv_tax_code_state = api;
    }(
        'undefined' !== typeof window ? window : globalThis,
        function (root) {
            var STATES = {
                DEFAULT: 'default',
                HIDDEN: 'hidden',
                OPTIONAL: 'optional',
                REQUIRED: 'required'
            };

            /**
             * The map of the given localized object (the global one when omitted), or null when the shop
             * does not manage the tax code.
             */
            function mapOf(config)
            {
                var source = config || root.wc_el_inv_invoice;
                var map = source && source.tax_code_state;

                return map && 'object' === typeof map ? map : null;
            }

            /**
             * Whether the tax code is managed for this page (the server localized a map).
             */
            function isManaged(config)
            {
                return null !== mapOf(config);
            }

            function inList(list, country)
            {
                return Array.isArray(list) && -1 !== list.indexOf(country);
            }

            function known(state)
            {
                return STATES.HIDDEN === state || STATES.OPTIONAL === state || STATES.REQUIRED === state;
            }

            /**
             * State of the tax code for a private customer of this country: "hidden", "optional" or
             * "required"; "default" when the shop does not manage the tax code.
             */
            function stateFor(country, config)
            {
                var map = mapOf(config);
                if (!map) {
                    return STATES.DEFAULT;
                }

                var code = String(country || '').trim().toUpperCase();
                if ('' === code) {
                    return known(map.default) ? map.default : STATES.OPTIONAL;
                }

                if (inList(map.hidden, code)) {
                    return STATES.HIDDEN;
                }

                if (inList(map.required, code)) {
                    return STATES.REQUIRED;
                }

                return STATES.OPTIONAL;
            }

            /**
             * How a checkout that renders its own field (the block checkout) shows a state: whether the field
             * is there and whether it is required. Null for any state that is not hidden, optional or required
             * ("default", the shop does not manage the tax code): the caller keeps its rules.
             */
            function presentation(state)
            {
                if (STATES.HIDDEN === state) {
                    return {shown: false, required: false};
                }

                if (STATES.REQUIRED === state) {
                    return {shown: true, required: true};
                }

                if (STATES.OPTIONAL === state) {
                    return {shown: true, required: false};
                }

                return null;
            }

            /**
             * Whether the customer does not get the tax code field whatever the country says: a receipt, and a
             * company, freelance or not yet chosen customer type (a private customer only has it, as on the server).
             * The value of a field kept away for this reason belongs to the receipt or to the other customer type:
             * the caller does not clear it.
             */
            function notForCustomer(type, choiceType)
            {
                var customer = String(type || '');

                return 'receipt' === choiceType || 'company' === customer || 'freelance' === customer || '' === customer;
            }

            /**
             * State of the tax code for a customer of this type, document choice and country: "hidden" when the field
             * is not for this customer (see notForCustomer()), otherwise the state of the country (stateFor()).
             * "default" when the shop does not manage the tax code. The membership forms (Paid Memberships Pro,
             * Paid Member Subscriptions) read the state from here and apply it to their own markup.
             */
            function forCustomer(type, choiceType, country, config)
            {
                if (!isManaged(config)) {
                    return STATES.DEFAULT;
                }

                return notForCustomer(type, choiceType) ? STATES.HIDDEN : stateFor(country, config);
            }

            /**
             * The tax code as the server counts it (TaxCodePolicy::normalize()): upper case, letters and digits only.
             */
            function normalize(value)
            {
                return String(value || '').replace(/[^\p{L}\p{N}]/gu, '').toUpperCase();
            }

            /**
             * Minimum length of a tax code outside Italy, as localized by the server (0 when there is none).
             */
            function minLength(config)
            {
                var source = config || root.wc_el_inv_invoice;
                var length = source ? parseInt(source.tax_code_min_length, 10) : 0;

                return length > 0 ? length : 0;
            }

            /**
             * Whether a filled tax code is too short for this country: the same rule as the server. An empty value is
             * not too short, Italy has the codice fiscale format check, a country where the field is not shown is never
             * asked anything, and a shop that does not manage the tax code has no rule here.
             */
            function isTooShort(value, country, config)
            {
                if (!isManaged(config) || '' === String(value || '').trim()) {
                    return false;
                }

                var code = String(country || '').trim().toUpperCase();
                if ('IT' === code || STATES.HIDDEN === stateFor(code, config)) {
                    return false;
                }

                return Array.from(normalize(value)).length < minLength(config);
            }

            return {
                STATES: STATES,
                forCustomer: forCustomer,
                isManaged: isManaged,
                isTooShort: isTooShort,
                minLength: minLength,
                normalize: normalize,
                notForCustomer: notForCustomer,
                presentation: presentation,
                stateFor: stateFor
            };
        }
    )
);
