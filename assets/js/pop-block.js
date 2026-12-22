const { createElement, Fragment, useState, useEffect, useCallback, createPortal } = wp.element;
const { registerBlockType } = wp.blocks;
const { TextControl, SelectControl, Notice } = wp.components;
const { useSelect, useDispatch, subscribe, select } = wp.data;
const { sprintf } = wp.i18n;

const popBlockData = window.wc_el_inv_checkout_data || {};
const invoiceConfig = window.wc_el_inv_invoice || {};
const adminConfig = window.wc_el_inv_admin || {};
const popBlockMessages = popBlockData.pop_block_message || invoiceConfig.pop_block_message || {
    required: 'The "%s" field is required.',
    vat_tax__length: 'The "%s" field must be at least 6 characters long.',
    sdi_length: 'The "%s" field must be 7 characters long.',
    min_length: 'The "%s" field must be at least 3 characters long.',
};
const frontFieldsPosition = invoiceConfig.wc_fields_pos || popBlockData.wc_fields_pos || 'bottom';
const editorFieldsPosition = adminConfig.wc_fields_pos || popBlockData.wc_fields_pos || 'bottom';

function getLegacyFieldId(fieldOrId) {
    const rawId = typeof fieldOrId === 'string' ? fieldOrId : (fieldOrId?.legacy_id || fieldOrId?.id || '');
    if (rawId.indexOf('pop/') === 0) {
        return rawId.substring(4);
    }
    return rawId;
}

// Peppol and KSeF shops (#323): what a private customer sees of the tax code in each country. The server works
// out the state of every country (taxCodeState.js reads it from `tax_code_state`); the block checkout shows the
// state of the billing country the customer has chosen at this moment and follows every change of country.
// Elsewhere (SdI and the other shops, the editor) there is no map and the field keeps the rules it had.
function isTaxCodeManaged() {
    const api = window.wc_el_inv_tax_code_state;
    return !!api && api.isManaged(invoiceConfig);
}

// State of the tax code for this country: "hidden", "optional", "required", or "default" when not managed.
function taxCodeStateFor(country) {
    return isTaxCodeManaged() ? window.wc_el_inv_tax_code_state.stateFor(country, invoiceConfig) : 'default';
}

// Billing country of the customer in the cart store ("" when the store is not there, as in the editor or
// before the address is known). With "Use same address for billing" the store keeps both addresses equal.
function useBillingCountry() {
    return useSelect(select => {
        try {
            const cart = select('wc/store/cart');
            const customer = cart && cart.getCustomerData ? cart.getCustomerData() : null;
            const billing = customer && customer.billingAddress;
            return billing && billing.country ? String(billing.country) : '';
        } catch (e) {
            return '';
        }
    }, []);
}

// Native WooCommerce Blocks look for a field of the plugin (placeholder, error message, red border). WooCommerce
// Blocks marks no required field: a required one is told by `required` and by its error, an optional one by the
// "(optional)" text in the placeholder, and an error is a small red message with an icon under the field (the
// `wc-block-components-validation-error` markup) plus `has-error` on the wrapper. The words are WooCommerce's own
// translatable strings (domain `woocommerce`), so they read like the fields around. Which fields use this look is
// decided in one place, usesNativeLook() in the component; the helpers below know nothing about which field it is.
function nativeOptionalText() {
    // "%s (optional)" is the string WooCommerce puts after the label of its optional fields.
    const text = wp.i18n.__('%s (optional)', 'woocommerce').replace('%s', '').trim();
    return text || '(optional)';
}

// "Please enter a valid %s" with the label in lower case, as WooCommerce writes it ("Immetti un valore nome valido").
function nativeInvalidMessage(field) {
    return sprintf(wp.i18n.__('Please enter a valid %s', 'woocommerce'), String(field.label || '').toLowerCase());
}

// Placeholder, wrapper class and input attributes of a field with the native look. `knownOptional` is true only
// where the script really knows that the field can be left empty (the tax code of a Peppol or KSeF shop, from the
// state map of the server): a field is never called "(optional)" on a guess, because the requirement of the other
// fields depends on country and customer type and is decided by the server when the order is sent.
function nativeFieldProps(field, domFieldId, knownOptional, error) {
    const base = field.placeholder || field.label || '';
    return {
        placeholder: knownOptional ? (base + ' ' + nativeOptionalText()).trim() : base,
        wrapperClass: error ? ' has-error' : '',
        inputProps: error ? { 'aria-invalid': 'true', 'aria-errormessage': 'validate-error-' + domFieldId } : {},
    };
}

// The message under a field: the native markup of WooCommerce Blocks (same classes, no new CSS for the message)
// or, for the other fields of the plugin, the notice they always had.
function renderFieldError(native, domFieldId, message) {
    if (!message) {
        return null;
    }
    if (!native) {
        return createElement(Notice, { status: 'error', isDismissible: false }, message);
    }
    return createElement('div', { className: 'wc-block-components-validation-error', role: 'alert' },
        createElement('p', { id: 'validate-error-' + domFieldId },
            createElement('svg', { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': 'true', focusable: 'false' },
                createElement('path', { d: 'M12 4C7.58172 4 4 7.58172 4 12C4 16.4183 7.58172 20 12 20C16.4183 20 20 16.4183 20 12C20 7.58172 16.4183 4 12 4ZM12.75 8V13H11.25V8H12.75ZM12.75 14.5V16H11.25V14.5H12.75Z' })
            ),
            createElement('span', null, message)
        )
    );
}

function getDomSafeFieldId(fieldId) {
    return String(fieldId || '').replace(/[^a-zA-Z0-9_-]/g, '_');
}

// The documents where the editor can show the checkout: the page itself and, with the iframed editor (block API
// version 3, #471), the document of the editor canvas.
function editorDocuments() {
    const docs = [document];
    const canvas = document.querySelector('iframe[name="editor-canvas"]');
    if (canvas && canvas.contentDocument) {
        docs.push(canvas.contentDocument);
    }
    return docs;
}

if (typeof wp !== 'undefined' && wp.data && wp.data.select('core/block-editor')) {
    var initialized = false;
    const unsubscribe = subscribe(() => {
        const blocks = wp.data.select('core/block-editor').getBlocks();

        // ignore the first renders until the blocks are loaded
        if (!initialized && blocks.length > 0) {
            initialized = true;
            return;
        }

        const blockExists = blocks.some(block => block.name === 'wc/pop-checkout');
        if (!blockExists && initialized) {
            editorDocuments().forEach(doc => {
                const popBlockEditor = doc.querySelector('.pop-checkout-fields');
                if (popBlockEditor) {
                    popBlockEditor.remove();
                }
            });
        }
    });
}

// Simple validation function
function validateField(field, value)
{
    const fieldId = getLegacyFieldId(field);

    if (field.required && (!value || value.trim() === '')) {
        return field.nativeLook ? nativeInvalidMessage(field) : sprintf(popBlockMessages.required, field.label);
    }

    // Peppol/KSeF shop: the tax code of a private customer follows no format rule on the browser side
    // (tax codes differ by country); the server checks the Italian codice fiscale. Outside Italy a filled tax code,
    // required or optional, must have the minimum length of the server (`tax_code_min_length`, one definition).
    const optionalTaxCode = 'billing_tax_code' === fieldId && 'optional' === invoiceConfig.tax_code_mode;
    const managedTaxCode = 'billing_tax_code' === fieldId && isTaxCodeManaged() && field.country !== undefined;

    if (managedTaxCode && 'IT' !== String(field.country).trim().toUpperCase()) {
        if (window.wc_el_inv_tax_code_state.isTooShort(value, field.country, invoiceConfig)) {
            return sprintf(popBlockMessages.vat_tax__length, field.label);
        }
    } else if (('billing_vat_number' === fieldId || 'billing_tax_code' === fieldId) && !optionalTaxCode && value && value.length < 6) {
        return sprintf(popBlockMessages.vat_tax__length, field.label);
    }

    if ('billing_sdi_type' === fieldId && value && value.length < 7) {
        return sprintf(popBlockMessages.sdi_length, field.label);
    }

    if (field.type === 'text' && !optionalTaxCode && value && value.length < 3) {
        return sprintf(popBlockMessages.min_length, field.label);
    }
    return null;
}

// React component for fields
function PopCheckoutFields({ fields, positionClass, editor }) {
    const safeFields = Array.isArray(fields) ? fields : Object.values(fields || {});

    const additionalFields = useSelect(select => select('wc/store/checkout').getAdditionalFields() || {}, []);

    const { setAdditionalFields, __internalSetHasError } = useDispatch('wc/store/checkout');

    const [errors, setErrors] = useState({});

    // Tax code of a Peppol or KSeF shop: the state of the billing country chosen now (null elsewhere).
    const billingCountry = useBillingCountry();
    const taxCodeState = taxCodeStateFor(billingCountry);
    const taxCodePresentation = isTaxCodeManaged() ? window.wc_el_inv_tax_code_state.presentation(taxCodeState) : null;
    const taxCodeFieldDef = safeFields.find(f => getLegacyFieldId(f) === 'billing_tax_code');
    const taxCodeId = taxCodeFieldDef ? taxCodeFieldDef.id : '';
    const taxCodeValueNow = taxCodeId ? String(additionalFields[taxCodeId] || '') : '';

    // The one place that says which fields of the plugin get the native WooCommerce look: every field the checkout
    // block renders (customer type, document type, VAT number, tax code, PEC or SdI code), in every shop with the
    // block checkout. The block editor keeps the look it had. Taking a field out of this list (or returning false)
    // brings back its previous look, the Notice and the label of @wordpress/components.
    function usesNativeLook(field) {
        return !editor && !!field && ('text' === field.type || 'select' === field.type);
    }

    // The tax code of a Peppol or KSeF shop is the one field whose state the script knows by country (the map of the
    // server): there the placeholder says "(optional)" and `required` follows the country the customer is in now.
    function isManagedTaxCode(field) {
        return !!taxCodePresentation && !!field && getLegacyFieldId(field) === 'billing_tax_code';
    }

    // The field as the native look shows it: with the requirement of the billing country for the managed tax code.
    function effectiveField(field) {
        if (isManagedTaxCode(field)) {
            return { ...field, required: taxCodePresentation.required, nativeLook: usesNativeLook(field), country: billingCountry };
        }
        return usesNativeLook(field) ? { ...field, nativeLook: true } : field;
    }

    // Set defaults at startup (if empty)
    useEffect(() => {
        let newAdditionalFields = { ...additionalFields };
        let updated = false;

        safeFields.forEach(field => {
            if (!field.id) {
                return;
            }

            const choiceField = safeFields.find(f => getLegacyFieldId(f) === 'billing_choice_type');
            const typeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_invoice_type');
            const taxCodeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_tax_code');
            const vatNumberField = safeFields.find(f => getLegacyFieldId(f) === 'billing_vat_number');
            const sdiCodeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_sdi_type');

            if (
                field.id &&
                (
                    newAdditionalFields[field.id] === undefined ||
                    newAdditionalFields[field.id] === null ||
                    newAdditionalFields[field.id] === ''
                ) &&
                field.default !== undefined &&
                field.default !== ''
            ) {
                newAdditionalFields[field.id] = field.default;
                updated = true;
            }

            const choiceValue = choiceField ? (newAdditionalFields[choiceField.id] || choiceField.value || choiceField.default || '') : '';
            const typeValue = typeField ? (newAdditionalFields[typeField.id] || typeField.value || typeField.default || '') : '';
            const taxCodeValue = taxCodeField ? (newAdditionalFields[taxCodeField.id] || taxCodeField.value || taxCodeField.default || '') : '';

            if (choiceField && typeField && 'receipt' === choiceValue) {
                newAdditionalFields[typeField.id] = 'private';
                updated = true;
            }

            if (typeField && 'private' === typeValue && taxCodeField && taxCodeValue) {
                newAdditionalFields[taxCodeField.id] = taxCodeValue;
                if (sdiCodeField) {
                    newAdditionalFields[sdiCodeField.id] = '';
                }
                if (vatNumberField) {
                    newAdditionalFields[vatNumberField.id] = '';
                }
                updated = true;
            } else if (typeField && 'private' !== typeValue) {
                if (taxCodeField) {
                    newAdditionalFields[taxCodeField.id] = taxCodeValue;
                }
                if (sdiCodeField) {
                    newAdditionalFields[sdiCodeField.id] = newAdditionalFields[sdiCodeField.id] || sdiCodeField?.value || sdiCodeField?.default || '';
                }
                if (vatNumberField) {
                    newAdditionalFields[vatNumberField.id] = newAdditionalFields[vatNumberField.id] || vatNumberField?.value || vatNumberField?.default || '';
                }
                updated = true;
            }
        });

        if (updated) {
            setAdditionalFields(newAdditionalFields);
        }
    }, []);

    // Block submit if there are errors
    useEffect(() => {
        const hasErrors = Object.values(errors).some(Boolean);
        if (hasErrors) {
            __internalSetHasError('custom_validation', 'Ci sono errori nei campi personalizzati.');
        } else {
            __internalSetHasError('custom_validation', null);
        }
    }, [errors]);

    // A country where the tax code is not shown must not send what was typed (or filled in from the profile)
    // before: the value goes away with the field, like the classic checkout does.
    useEffect(() => {
        if (taxCodePresentation && !taxCodePresentation.shown && taxCodeValueNow) {
            setAdditionalFields({ ...additionalFields, [taxCodeId]: '' });
        }
    }, [taxCodeState, taxCodeValueNow]);

    // A message about the tax code follows the country: it goes when the code is no longer required (or not
    // shown) there, and stays when it still is. Messages are only worked out again, never invented here: a
    // field the customer has not touched shows none, the server reports it when the order is sent.
    useEffect(() => {
        if (!taxCodePresentation || !taxCodeId || !errors[taxCodeId]) {
            return;
        }
        const message = taxCodePresentation.shown ? validateField(effectiveField(taxCodeFieldDef), taxCodeValueNow) : null;
        if (message !== errors[taxCodeId]) {
            setErrors(prev => ({ ...prev, [taxCodeId]: message }));
            __internalSetHasError(taxCodeId, message);
        }
    }, [taxCodeState, taxCodeValueNow, billingCountry]);

    // When a field changes
    function onChangeField(id, val) {
        let newAdditionalFields = { ...additionalFields, [id]: val };
        const clearedFieldIds = [];

        // If the customer type itself changed, live-clear the fields that no
        // longer apply (same rule as the mount-time defaults below), instead
        // of only hiding them: otherwise a stale company VAT/SDI value from
        // an earlier order in the same session stays in the Store API state
        // and gets submitted even though the field is no longer shown.
        const legacyChangedId = getLegacyFieldId(id);
        if ('billing_choice_type' === legacyChangedId || 'billing_invoice_type' === legacyChangedId) {
            const choiceField = safeFields.find(f => getLegacyFieldId(f) === 'billing_choice_type');
            const typeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_invoice_type');
            const sdiCodeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_sdi_type');
            const vatNumberField = safeFields.find(f => getLegacyFieldId(f) === 'billing_vat_number');

            const choiceValueAfter = choiceField ? (newAdditionalFields[choiceField.id] || '') : '';
            let typeValueAfter = typeField ? (newAdditionalFields[typeField.id] || '') : '';

            if ('receipt' === choiceValueAfter && typeField) {
                newAdditionalFields[typeField.id] = 'private';
                typeValueAfter = 'private';
            }

            if ('private' === typeValueAfter) {
                if (sdiCodeField && newAdditionalFields[sdiCodeField.id]) {
                    newAdditionalFields[sdiCodeField.id] = '';
                    clearedFieldIds.push(sdiCodeField.id);
                }
                if (vatNumberField && newAdditionalFields[vatNumberField.id]) {
                    newAdditionalFields[vatNumberField.id] = '';
                    clearedFieldIds.push(vatNumberField.id);
                }
            }
        }

        setAdditionalFields(newAdditionalFields);

        // Immediate validation
        const field = effectiveField(safeFields.find(f => f.id === id));
        const errorMsg = validateField(field, val);

        setErrors(prev => {
            const next = { ...prev, [id]: errorMsg };
            clearedFieldIds.forEach(fieldId => {
                next[fieldId] = null;
            });
            return next;
        });

        if (errorMsg) {
            __internalSetHasError(id, errorMsg);
        } else {
            __internalSetHasError(id, null);
        }
        clearedFieldIds.forEach(fieldId => {
            __internalSetHasError(fieldId, null);
        });
    }

    // Same conditional visibility as the classic checkout (invoiceFields.js):
    // a receipt needs none of the invoice-only fields (customer type, PEC/SDI
    // code, VAT number, tax code), and a private customer on an invoice still
    // needs a tax code but not a PEC/SDI code or a VAT number.
    const choiceField = safeFields.find(f => getLegacyFieldId(f) === 'billing_choice_type');
    const typeField = safeFields.find(f => getLegacyFieldId(f) === 'billing_invoice_type');
    const choiceValue = choiceField ? (additionalFields[choiceField.id] || choiceField.value || choiceField.default || '') : '';
    const typeValue = typeField ? (additionalFields[typeField.id] || typeField.value || typeField.default || '') : '';
    const isReceipt = 'receipt' === choiceValue;

    // What a select shows is what the order gets (#528). A select with no value in the checkout data (a customer
    // whose profile has no fiscal data yet, or a select that appears later, like the customer type after the
    // document choice) still shows its default or its first option, and the order used to leave without it:
    // the server answered `missing_billing_fields` with every field on screen filled. The shown value goes into
    // the data when nothing else is there; a value the customer chose, or one already in the data, is never touched.
    // The customer type is not on screen for a receipt, so it is not written then.
    useEffect(() => {
        if (editor) {
            return;
        }
        const shown = {};
        safeFields.forEach(field => {
            if (!field.id || 'select' !== field.type) {
                return;
            }
            const legacyId = getLegacyFieldId(field);
            if (isReceipt && 'billing_invoice_type' === legacyId) {
                return;
            }
            if (additionalFields[field.id]) {
                return;
            }
            const value = additionalFields[legacyId] || field.default || Object.keys(field.options || {})[0] || '';
            if (value) {
                shown[field.id] = value;
            }
        });
        if (Object.keys(shown).length) {
            setAdditionalFields({ ...additionalFields, ...shown });
        }
    }, [additionalFields, isReceipt, safeFields.length]);

    // Signal that our fields are actually in the DOM (and which ones, since
    // visibility is conditional) so invoiceFields.js can (re)bind its VIES/CF
    // AJAX checks instead of guessing a fixed delay - that fixed-delay guess
    // is what silently broke both checks once fields started mounting async
    // via the portal below.
    useEffect(() => {
        if (safeFields.length) {
            window.dispatchEvent(new CustomEvent('pop_checkout_fields_ready'));
        }
    }, [safeFields.length, isReceipt, typeValue]);

    if (!safeFields.length) {
        return createElement('p', null, 'No fields configured.');
    }

    return createElement('div', { className: `pop-checkout-fields ${positionClass || ''}`.trim() },
        safeFields.map(field => {
            if (!field.id) return null;
            const legacyId = getLegacyFieldId(field);

            if (isReceipt && [
                'billing_invoice_type',
                'billing_sdi_type',
                'billing_vat_number',
                'billing_tax_code',
            ].includes(legacyId)) {
                return null;
            }
            if (!isReceipt && ('billing_sdi_type' === legacyId || 'billing_vat_number' === legacyId) && 'private' === typeValue) {
                return null;
            }
            // disable_cf/disable_pec_sdi only apply to company/freelance
            // (never to private, which always shows the tax code) - this
            // component never checked them at all, so a company/freelance
            // customer always saw both fields regardless of the setting.
            if (!isReceipt && 'private' !== typeValue) {
                if ('billing_tax_code' === legacyId && 'on' === invoiceConfig.disable_cf) {
                    return null;
                }
                if ('billing_sdi_type' === legacyId && 'on' === invoiceConfig.disable_pec_sdi) {
                    return null;
                }
            }

            // Peppol and KSeF: the tax code is not rendered in a country where it is not shown.
            const isTaxCode = 'billing_tax_code' === legacyId && !!taxCodePresentation;
            if (isTaxCode && !taxCodePresentation.shown) {
                return null;
            }

            const fieldError = errors[field.id];
            const nativeLook = usesNativeLook(field);
            const fieldRequired = isTaxCode ? taxCodePresentation.required : !!field.required;
            const knownOptional = isTaxCode && !taxCodePresentation.required;
            const wrapperId = getDomSafeFieldId(field.id);
            const domFieldId = legacyId || wrapperId;
            const domWrapperId = `${domFieldId}_field`;
            const domFieldClass = `${(legacyId || wrapperId)}_field`;
            const look = nativeLook ? nativeFieldProps(field, domFieldId, knownOptional, fieldError) : null;

            if (field.type === 'select') {
                const options = Object.entries(field.options || {}).map(([value, label]) => ({ value, label }));
                return createElement('div', { key: field.id, className: domFieldClass + (look ? look.wrapperClass : ''), id: domWrapperId },
                    createElement(SelectControl, {
                        id: domFieldId,
                        name: field.id,
                        label: field.label,
                        options: options,
                        value: additionalFields[field.id] || additionalFields[legacyId] || field.default || '',
                        onChange: val => onChangeField(field.id, val),
                        required: !!field.required,
                        ...(look ? look.inputProps : {}),
                    }),
                    renderFieldError(nativeLook, domFieldId, fieldError)
                );
            }

            if (field.type === 'text') {
                return createElement('div', { key: field.id, className: domFieldClass + (look ? look.wrapperClass : ''), id: domWrapperId },
                    createElement(TextControl, {
                        id: domFieldId,
                        name: field.id,
                        label: field.label,
                        value: additionalFields[field.id] || additionalFields[legacyId] || field.default || '',
                        placeholder: look ? look.placeholder : (field.placeholder || ''),
                        onChange: val => onChangeField(field.id, val),
                        required: fieldRequired,
                        ...(look ? look.inputProps : {}),
                    }),
                    renderFieldError(nativeLook, domFieldId, fieldError)
                );
            }

            return null;
        })
    );
}

// Finds (or creates once) an inert anchor div inside the WC Blocks container
// where our fields should visually appear, without ever touching a node
// React has already rendered into. `doc` is the document that holds the
// checkout: the page on the frontend, the editor canvas in the editor (an
// iframe with block API version 3, so never the global `document` there).
function findOrCreateAnchor(containerSelectors, position, doc) {
    const selectors = Array.isArray(containerSelectors) ? containerSelectors : [containerSelectors];
    let container = null;
    for (const selector of selectors) {
        container = doc.querySelector(selector);
        if (container) {
            break;
        }
    }
    if (!container) {
        return null;
    }
    let anchor = container.querySelector(':scope > .pop-checkout-portal-anchor');
    if (!anchor) {
        anchor = doc.createElement('div');
        anchor.className = 'pop-checkout-portal-anchor';
        if ('top' === position) {
            container.insertBefore(anchor, container.firstChild);
        } else {
            container.appendChild(anchor);
        }
    }
    return anchor;
}

// Renders PopCheckoutFields via a React portal into the WC Blocks container,
// instead of mounting it locally and relocating the live DOM node with a
// MutationObserver + appendChild. That relocation moved React-owned nodes
// outside of React's reconciliation, so state updates (e.g. selecting
// "Ricevuta / Scontrino") stopped reaching the visible controls. A portal
// keeps the node under React the whole time; only the empty anchor div is
// ever touched with raw DOM APIs, once.
function PopCheckoutPortal({ fields, containerSelector, position, editor, ownerDocument }) {
    const [anchor, setAnchor] = useState(null);
    const doc = ownerDocument || null;

    useEffect(() => {
        let cancelled = false;
        if (!doc || !doc.body) {
            return undefined;
        }

        // Kept alive for the component's whole lifetime rather than
        // disconnecting after the first find: toggling "Use same address for
        // billing" removes the billing-fields container (and our anchor with
        // it) after an initial successful mount, e.g. billing-fields ->
        // shipping-fields. Without re-checking, the anchor state kept
        // pointing at a detached node and the fields silently vanished.
        const ensureAnchor = () => {
            if (cancelled) {
                return;
            }
            setAnchor(prevAnchor => {
                if (prevAnchor && prevAnchor.isConnected) {
                    return prevAnchor;
                }
                return findOrCreateAnchor(containerSelector, position, doc);
            });
        };

        ensureAnchor();

        const Observer = (doc.defaultView && doc.defaultView.MutationObserver) || MutationObserver;
        const observer = new Observer(ensureAnchor);
        observer.observe(doc.body, { childList: true, subtree: true });

        return () => {
            cancelled = true;
            observer.disconnect();
        };
    }, [containerSelector, position, doc]);

    if (!anchor) {
        return null;
    }

    return createPortal(
        createElement(PopCheckoutFields, { fields, positionClass: 'pop_fields_pos_' + position, editor: !!editor }),
        anchor
    );
}

const EditComponent = ( props ) => {
    const fields = window.wc_el_inv_checkout_data?.fields || [];
    return createElement('div', { className: 'pop-checkout-root' },
        createElement('h3', {}, 'POP Checkout Fields'),
        createElement('pre', {}, JSON.stringify(fields, null, 2))
    );
};

// Block API version 3 (#471): the block works inside the iframed editor. WordPress before 6.3 reads any version
// above 1 as version 2, which has the same contract (wrapper from useBlockProps), so the minimum stays the same.
// The block renders on the server (save returns null); in the editor its own wrapper stays empty and the fields
// are shown through the portal, in the document of that wrapper (the editor canvas).
function PopCheckoutEdit() {
    const fields = window.wc_el_inv_checkout_data?.fields || [];
    const [ownerDocument, setOwnerDocument] = useState(null);
    const wrapperRef = useCallback(node => {
        if (node && node.ownerDocument) {
            setOwnerDocument(node.ownerDocument);
        }
    }, []);
    const blockEditor = wp.blockEditor || {};
    const wrapperProps = 'function' === typeof blockEditor.useBlockProps
        ? blockEditor.useBlockProps({ ref: wrapperRef })
        : { ref: wrapperRef };

    return createElement('div', wrapperProps,
        createElement(PopCheckoutPortal, {
            fields,
            containerSelector: ['.wc-block-checkout__billing-fields', '.wc-block-checkout__shipping-fields'],
            position: editorFieldsPosition,
            editor: true,
            ownerDocument,
        })
    );
}

registerBlockType('wc/pop-checkout', {
    apiVersion: 3,
    title: 'POP Checkout Fields',
    icon: 'cart',
    category: 'woocommerce',
    attributes: {
        fields: {
            type: 'array',
            default: [],
        },
    },
    edit: PopCheckoutEdit,
    save: function () {
        return null;
    }
});

// Mount the React block in the frontend (checkout). #pop-checkout-root is
// only the React entry point here; the actual fields are portaled into
// WC Blocks' own billing-fields container by PopCheckoutPortal, so this
// node itself stays empty and does not need to be moved.
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('pop-checkout-root');
    if (root) {
        const fields = JSON.parse(root.getAttribute('data-fields') || '[]');
        const { createRoot, render, createElement } = wp.element;
        const app = createElement(PopCheckoutPortal, {
            fields,
            containerSelector: ['.wc-block-checkout__billing-fields', '.wc-block-checkout__shipping-fields'],
            position: frontFieldsPosition,
            ownerDocument: document,
        });
        // createRoot exists from WordPress 6.2 (React 18); render stays for the older versions the plugin supports.
        if ('function' === typeof createRoot) {
            createRoot(root).render(app);
        } else {
            render(app, root);
        }
    }
});
