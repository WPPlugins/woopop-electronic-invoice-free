/**
 * invoiceFields.js
 *
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @copyright  Copyright (c) 2018, alfiopiccione
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2018 alfiopiccione <alfio.piccione@gmail.com>
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

;(
    function ($, wc_el_inv_invoice) {

        /**
         * Scripts init
         */
        function init()
        {
            const wcBlockCheckout = window.wcSettings?.isCheckoutBlock || document.querySelector('.wc-block-checkout');

            /**
             * WC Blocks only renders "billing-*" native address fields when
             * "Use same address for billing" is unchecked; when it's checked
             * (the default), only "shipping-*" exists. Every getElementById('billing-X')
             * below used to assume "billing-*" always exists, which silently
             * returned null/undefined (e.g. country in the VIES AJAX payload)
             * for the common checked-by-default case.
             */
            function getBlockAddressFieldId(suffix)
            {
                return document.getElementById('billing-' + suffix) ? 'billing-' + suffix : 'shipping-' + suffix;
            }

            function getBlockAddressField(suffix)
            {
                return document.getElementById(getBlockAddressFieldId(suffix));
            }

            // Shared across every viesCheckCheckoutBlock() call (it can run more
            // than once - see rebindBlockCheckoutAjaxChecks()). Defining these at
            // init() level instead of inside viesCheckCheckoutBlock() means a
            // single observer/state pair persists instead of a fresh, never-
            // disconnected one being created per call - stale duplicate observers
            // were racing the current one and undoing its row insertion.
            var viesExemptRowActive = false;

            function syncViesExemptTaxRow()
            {
                var totalsBlock = document.querySelector('.wp-block-woocommerce-checkout-order-summary-totals-block');
                if (!totalsBlock) {
                    return;
                }

                var nativeTaxesBlock = totalsBlock.querySelector('[class*="order-summary-taxes-block"]:not(.pop-vies-exempt-tax-row)');
                var customRow = totalsBlock.querySelector('.pop-vies-exempt-tax-row');

                // Real tax is due again (e.g. cart/customer changed) - let
                // WC Blocks' own tax row take over, drop ours.
                if (nativeTaxesBlock || !viesExemptRowActive) {
                    if (customRow) {
                        customRow.remove();
                    }
                    return;
                }

                if (!customRow) {
                    customRow = document.createElement('div');
                    customRow.className = 'wp-block-woocommerce-checkout-order-summary-taxes-block wc-block-components-totals-wrapper pop-vies-exempt-tax-row';
                    customRow.innerHTML =
                        '<div class="wc-block-components-totals-item wc-block-components-totals-taxes">' +
                        '<span class="wc-block-components-totals-item__label">VAT</span>' +
                        '<span class="wc-block-components-totals-item__value">' + wc_el_inv_invoice.vat_tax_removed_label + '</span>' +
                        '<div class="wc-block-components-totals-item__description"></div>' +
                        '</div>';
                    totalsBlock.appendChild(customRow);
                }
            }

            if (wcBlockCheckout) {
                new MutationObserver(syncViesExemptTaxRow).observe(document.body, { childList: true, subtree: true });
            }

            // Also shared across every viesCheckCheckoutBlock() call, for the same
            // reason as viesExemptRowActive above: a fresh viesDebounce per call
            // meant two calls close together couldn't cancel each other's pending
            // check, so both fetches could fire and their responses could land out
            // of order - an older "not exempt" response arriving after a newer
            // "exempt" one silently undid the correct, more recent state. Moving
            // the debounce here fixes that at the source; viesRequestSeq is a
            // small extra guard so a response that's no longer the latest one in
            // flight is ignored instead of applied.
            var viesDebounce;
            var viesRequestSeq = 0;

            /**
             * callViesCheck
             * @param vatNumber
             * @param taxCode
             * @param invoiceType
             * @param choiceType
             * @param country
             */
            function callViesCheck(evt, vatNumber, taxCode, invoiceType, choiceType, country, requestSeq)
            {

                fetch(wc_el_inv_invoice.ajax_url, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({
                        action: 'popCheckoutViesCheck',
                        nonce: wc_el_inv_invoice.ajax_nonce,
                        vat_number: vatNumber,
                        tax_code: taxCode,
                        invoice_type: invoiceType,
                        choice_type: choiceType,
                        country: country,
                    })
                })
                    .then(response => response.json())
                    .then(data => {
                        if (requestSeq !== viesRequestSeq) {
                            // A newer check has already been triggered since this
                            // one started; applying this response now would only
                            // overwrite the newer (still in flight or already
                            // applied) result with a stale one.
                            return;
                        }

                        const label = $('#billing_vat_number_field label.components-base-control__label');
                        const viesSpan = label.find('.message_vies');
                        if (viesSpan.length) {
                            viesSpan.remove();
                        }

                        updateTotalsAfterVies(evt, data, vatNumber, country);
                    })
                    .catch(err => {
                        console.error("VIES fetch error:", err);
                    });
            }

            function triggerViesCheck(evt)
            {
                clearTimeout(viesDebounce);
                viesDebounce = setTimeout(() => {
                    const requestSeq = ++viesRequestSeq;
                    const vatNumber = $('#billing_vat_number').val()?.trim();
                    const taxCode = $('#billing_tax_code').val()?.trim();
                    const invoiceType = $('#billing_invoice_type').val()?.trim();
                    const choiceType = $('#billing_choice_type').val()?.trim();
                    const country = $(getBlockAddressField('country')).val()?.trim();

                    callViesCheck(evt, vatNumber, taxCode, invoiceType, choiceType, country, requestSeq);
                }, 300);
            }

            // If requests are made too close together, the totals in the frontend are not guaranteed to be updated.
            // However, on the server side, taxes will only be removed if necessary.
            /**
             * updateTotalsAfterVies
             * @param viesData
             * @returns {Promise<void>}
             */
            async function updateTotalsAfterVies(evt, viesData, vatNumber, country)
            {
                // No invalidateResolution/resolveSelect here on purpose: this used
                // to eagerly refetch wc/store/cart + wc/store/checkout into two
                // variables ("totals"/"checkoutStatus") that turned out to be
                // unused by the rest of the function - dead weight left over from
                // an earlier version, and every extra refetch of wc/store/cart is
                // one more point where this code can race WC Blocks' own native
                // handling of an in-flight address change (see
                // resetViesExemptionOnAddressChange() for the fuller explanation).
                // forceBatchRequest() below is the one refresh that's actually used.

                // Message
                const label = $('#billing_vat_number_field label.components-base-control__label');
                const message = $('<small class="message_vies" style="margin-left:10px;"></small>');
                message.addClass(viesData.success ? 'valid' : 'not_valid');
                // .html(), not .text(): the server already HTML-escapes
                // this message (esc_html__), so .text() would show the
                // literal entities (e.g. "dell&#039;IVA") instead of
                // decoding them.
                message.html(viesData.data.message);
                message.css('color', viesData.success ? 'green' : 'red');
                label.append(message);

                // Reset billing_tax_code to force totals to change in checkout
                if (viesData.data.update_totals) {
                    const additionalFields = wp.data.select('wc/store/checkout').getAdditionalFields() || {};
                    wp.data.dispatch('wc/store/checkout').setAdditionalFields({
                        ...additionalFields,
                        billing_tax_code: ''
                    });
                }

                // Country changes no longer reach this function at all (see
                // resetViesExemptionOnAddressChange()), so this always runs
                // for whatever actually triggered a check (VAT/tax code/type
                // fields).
                if (evt && evt.target) {
                    await forceBatchRequest();
                }

                // Read totals again instead of reusing the ones from above:
                // those were fetched right after invalidating the resolution,
                // which can race the is_vat_exempt flag the AJAX response just
                // set server-side and still reflect the pre-exemption amount.
                // forceBatchRequest() (when it runs) is the point by which the
                // exemption is reliably reflected, so this checks the state
                // after it rather than before.
                const freshTotals = await wp.data.resolveSelect('wc/store/cart').getCartTotals();
                viesExemptRowActive = !!viesData.success && 0 === (freshTotals?.tax_lines || []).length;
                syncViesExemptTaxRow();
            }

            function forceBatchRequest()
            {
                // getCartData() invalidation/resolution is requested even though
                // this code never reads its return value: WC Blocks' own totals
                // display components are subscribed to getCartData(), not just
                // getCartTotals(), so without invalidating it too the visible UI
                // kept showing stale totals even after the underlying data (and
                // this function's own promise) had genuinely refreshed. Confirmed
                // by removing it: totals stopped updating in the actual checkout
                // UI. Kept here despite being unused locally - it's load-bearing
                // for WC Blocks' own rendering, not dead weight.

                // Invalida cache dei resolver
                wp.data.dispatch('wc/store/cart').invalidateResolution('getCartData');
                wp.data.dispatch('wc/store/cart').invalidateResolution('getCartTotals');
                wp.data.dispatch('wc/store/checkout').invalidateResolution('getCheckoutStatus');

                // Force resolution → trigger fetch wc/store/v1/batch?_locale=site
                return Promise.all([
                    wp.data.resolveSelect('wc/store/cart').getCartData(),
                    wp.data.resolveSelect('wc/store/cart').getCartTotals(),
                    wp.data.resolveSelect('wc/store/checkout').getCheckoutStatus()
                ]).then(([cartData, cartTotals, checkoutStatus]) => {
                    return {cartData, cartTotals, checkoutStatus};
                }).catch(err => {
                    if ('dev' === wc_el_inv_invoice.mode) {
                        console.error('[POP block] Errore nel forzare batch request:', err);
                    }
                });
            }

            /**
             * A VIES check is only meaningful triggered by the VAT number
             * itself. Country used to be one of the fields that re-ran the
             * full check too, but that raced with WC Blocks' own native
             * address-change handling: both this code and WC Blocks would
             * invalidate/refetch wc/store/cart around the same time, and
             * whichever request's response landed last "won", occasionally
             * making the country selector visually snap back to its previous
             * value. Country changes now only reset the (now stale, since it
             * was validated for a different country) exemption state, and
             * also clear the VAT number itself: a value that was valid for
             * the old country shouldn't keep looking valid for the new one,
             * and clearing it is what naturally makes the customer re-enter
             * it, which is what actually triggers a fresh check for the new
             * country.
             *
             * The store writes (setAdditionalFields, the reset fetch) are
             * still deliberately debounced/delayed here, confirmed necessary
             * live: firing them immediately on the same 'change' tick as the
             * country field raced WC Blocks' own in-flight address-persist
             * request closely enough that the customer's address sometimes
             * reverted server-side (visible directly in the /wc/store/v1/cart
             * response). Waiting lets WC Blocks' own update finish first.
             */
            var addressResetDebounce;

            function resetViesExemptionOnAddressChange()
            {
                const vatInput = document.getElementById('billing_vat_number');
                const vatNumber = $(vatInput).val()?.trim();
                if (!vatNumber) {
                    // Nothing was validated for this field yet, nothing to reset.
                    return;
                }

                // Immediate, purely visual cleanup: doesn't touch any wp.data
                // store, so it can't race WC Blocks' own address handling.
                $('#billing_vat_number_field label.components-base-control__label .message_vies').remove();
                viesExemptRowActive = false;
                syncViesExemptTaxRow();

                clearTimeout(addressResetDebounce);
                addressResetDebounce = setTimeout(() => {
                    // Clear through the Store API, not just the DOM: the field
                    // is a React-controlled input (PopCheckoutFields), so
                    // setting vatInput.value directly would just get
                    // overwritten back to the old value on the component's
                    // next re-render.
                    const vatFieldId = vatInput?.getAttribute('name') || 'pop/billing_vat_number';
                    const additionalFields = wp.data.select('wc/store/checkout').getAdditionalFields() || {};
                    wp.data.dispatch('wc/store/checkout').setAdditionalFields({
                        ...additionalFields,
                        [vatFieldId]: ''
                    });

                    fetch(wc_el_inv_invoice.ajax_url, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'popCheckoutViesCheck',
                            nonce: wc_el_inv_invoice.ajax_nonce,
                            vat_number: '',
                            invoice_type: $('#billing_invoice_type').val()?.trim(),
                            choice_type: $('#billing_choice_type').val()?.trim(),
                            country: $(getBlockAddressField('country')).val()?.trim(),
                        })
                    }).catch(err => {
                        console.error('VIES reset fetch error:', err);
                    });
                }, 600);
            }

            /**
             * setCompanyLabel
             *
             * @since 6.3.2
             */
            function setCompanyLabel()
            {
                const companyBlock = document.getElementById('billing-company');
                // Replace companyBlock label
                if (wcBlockCheckout && companyBlock) {
                    var companyBlockLabel = companyBlock.nextElementSibling;
                    companyBlockLabel.innerText = wc_el_inv_invoice.company_label
                }
            }

            /**
             * Init Select2
             *
             * @since 1.0.0
             *
             * @returns {boolean}
             */
            function initSelect2()
            {
                if (wcBlockCheckout) {
                    return false;
                }

                var invoiceType = document.getElementById('billing_invoice_type');
                if (!invoiceType) {
                    return false;
                }

                if ($(invoiceType).data('select2')) {
                    return false;
                }

                if (typeof $(invoiceType).select2 !== "undefined") {
                    $(invoiceType).select2(
                        {
                            minimumResultsForSearch: 3
                        }
                    );
                }

                var choiceType = document.getElementById('billing_choice_type');
                if (!choiceType) {
                    return false;
                }

                if ($(choiceType).data('select2')) {
                    return false;
                }

                if (typeof $(choiceType).select2 !== "undefined") {
                    $(choiceType).select2(
                        {
                            minimumResultsForSearch: 3
                        }
                    );
                }
            }

            /**
             * Clone Vat in tax code for only company
             * @returns {boolean}
             */
            function cloneValueVat()
            {
                if (wcBlockCheckout) {
                    return false;
                }

                var invoiceType = document.getElementById('billing_invoice_type');
                var country = document.getElementById('billing_country');
                var invoiceVat = document.getElementById('billing_vat_number');
                var invoiceTax = document.getElementById('billing_tax_code');

                // Return if tax code is disabled
                if ('on' === wc_el_inv_invoice.disable_cf) {
                    return false;
                }

                if (!invoiceVat && !invoiceTax) {
                    return false;
                }

                if (invoiceVat) {
                    invoiceVat.addEventListener('keyup', function (evt) {
                        if (invoiceType && 'company' !== invoiceType.value) {
                            return false;
                        }
                        invoiceTax.value = this.value;
                    })
                }
            }

            /**
             * Set Required
             *
             * @since 1.0.0
             *
             * @returns {boolean}
             */
            function clearTaxCodeValidationState(taxCode)
            {
                if (!taxCode) {
                    return;
                }

                taxCode.setCustomValidity('');

                var cfMessage = taxCode.nextElementSibling;
                if (cfMessage && cfMessage.classList.contains('no-valid-cf')) {
                    cfMessage.remove();
                }
            }

            /**
             * The tax code state of a private customer in Peppol and KSeF shops, classic checkout only.
             *
             * The server works out the state of each country (taxCodeState.js reads it from
             * `tax_code_state`); the checkout shows exactly that one and follows a change of country or
             * customer type. Everywhere else (SdI and the other shops, the block checkout) it answers an
             * empty string and the caller keeps the rules it had before.
             *
             * @param {string} type         Customer type.
             * @param {string} countryValue Billing country.
             *
             * @returns {string} "hidden", "optional", "required", or "" when the tax code is not managed here.
             */
            function managedTaxCodeState(type, countryValue)
            {
                if (!managedTaxCodeEnabled()) {
                    return '';
                }

                var taxCodeState = window.wc_el_inv_tax_code_state;
                if (taxCodeNotForCustomer(type)) {
                    return taxCodeState.STATES.HIDDEN;
                }

                return taxCodeState.stateFor(countryValue, wc_el_inv_invoice);
            }

            /**
             * Whether this page follows the tax code state of the server: classic checkout, and the server
             * localized a map (Peppol and KSeF shops).
             *
             * @returns {boolean}
             */
            function managedTaxCodeEnabled()
            {
                var taxCodeState = window.wc_el_inv_tax_code_state;

                return !wcBlockCheckout && !!taxCodeState && taxCodeState.isManaged(wc_el_inv_invoice);
            }

            /**
             * The receipt and the company or freelance customer do not get the tax code (a private customer
             * only): the field stays away whatever the country says, and its value is handled by their own code.
             * The rule is the shared helper's (taxCodeState.js, loaded before this script); it is only called where
             * the page is managed, so the helper is there.
             *
             * @param {string} type Customer type.
             *
             * @returns {boolean}
             */
            function taxCodeNotForCustomer(type)
            {
                return window.wc_el_inv_tax_code_state.notForCustomer(type, isReceiptChosen() ? 'receipt' : '');
            }

            /**
             * Whether the customer chose the receipt (classic checkout, select or radios).
             *
             * @returns {boolean}
             */
            function isReceiptChosen()
            {
                var choiceType = document.getElementById('billing_choice_type');
                if (choiceType) {
                    return 'receipt' === choiceType.value;
                }

                var chosen = document.querySelector('#billing_choice_type_field.form-radio_fields input[type=radio]:checked');

                return !!chosen && 'receipt' === chosen.value;
            }

            /**
             * Apply a tax code state to the field: asterisk or "not required" label, `validate-required`
             * class, `required` attribute, and the field itself when hidden. One place for the Italian and
             * the non-Italian branches of the switch functions.
             *
             * @param {Element} taxCodeField Field wrapper (#billing_tax_code_field).
             * @param {Element} taxCode      Input (#billing_tax_code).
             * @param {string}  state        "hidden", "optional" or "required".
             * @param {boolean} keepValue    Keep the value of a hidden field (the receipt and the company
             *                               types handle it in their own code).
             */
            function applyTaxCodeState(taxCodeField, taxCode, state, keepValue)
            {
                if (!taxCodeField || !taxCode) {
                    return;
                }

                var label = taxCodeField.querySelector('label[for="billing_tax_code"]');
                var invalidClasses = ['woocommerce-invalid', 'woocommerce-invalid-required-field'];

                if ('hidden' === state) {
                    taxCodeField.style.display = 'none';
                    taxCodeField.classList.remove('validate-required');
                    invalidClasses.forEach(function (name) {
                        taxCodeField.classList.remove(name);
                    });
                    taxCode.removeAttribute('required');
                    taxCode.removeAttribute('aria-required');
                    if (!keepValue) {
                        taxCode.value = '';
                    }
                    clearTaxCodeValidationState(taxCode);
                    return;
                }

                taxCodeField.style.display = 'block';

                if (label) {
                    Array.prototype.slice.call(label.children).forEach(function (child) {
                        // The mark of the "hide outside the EU" branch loses the class `required` but stays in
                        // the label (an `abbr` with only the asterisk): it goes too, or the label gets two marks.
                        if (child.classList.contains('required') ||
                            child.classList.contains('optional') ||
                            ('ABBR' === child.tagName && '*' === child.textContent.trim())
                        ) {
                            child.remove();
                        }
                    });

                    var marker;
                    if ('required' === state) {
                        marker = document.createElement('abbr');
                        marker.className = 'required';
                        marker.setAttribute('title', wc_el_inv_invoice.required_text);
                        marker.textContent = '*';
                    } else {
                        marker = document.createElement('span');
                        marker.className = 'optional';
                        marker.textContent = '(' + wc_el_inv_invoice.not_required_text + ')';
                    }
                    label.appendChild(marker);
                }

                if ('required' === state) {
                    taxCodeField.classList.add('validate-required');
                    taxCode.setAttribute('required', 'required');
                    taxCode.setAttribute('aria-required', 'true');
                } else {
                    // An error shown for a required field does not outlive the requirement.
                    taxCodeField.classList.remove('validate-required');
                    invalidClasses.forEach(function (name) {
                        taxCodeField.classList.remove(name);
                    });
                    taxCode.removeAttribute('required');
                    taxCode.removeAttribute('aria-required');
                    clearTaxCodeValidationState(taxCode);
                }

                checkManagedTaxCodeLength(taxCode);
            }

            /**
             * A tax code filled in outside Italy must have the minimum length the server asks for (Peppol and KSeF
             * shops, classic checkout; required or optional). The length is the server's: `tax_code_min_length` is
             * localized from TaxCodePolicy, this script has no length of its own. Italy keeps the codice fiscale check
             * (cfCheck()) and the message of the previous check is always cleared first.
             *
             * @param {Element} taxCode Input (#billing_tax_code).
             */
            function checkManagedTaxCodeLength(taxCode)
            {
                if (!taxCode || !managedTaxCodeEnabled()) {
                    return;
                }

                var country = document.getElementById('billing_country');
                var countryValue = country ? String(country.value || '').trim().toUpperCase() : '';
                if ('IT' === countryValue) {
                    return;
                }

                clearTaxCodeValidationState(taxCode);

                if (!window.wc_el_inv_tax_code_state.isTooShort(taxCode.value, countryValue, wc_el_inv_invoice)) {
                    return;
                }

                var message = String(wc_el_inv_invoice.pop_block_message.vat_tax__length || '').replace('%s', taxCodeLabelText(taxCode));
                taxCode.insertAdjacentHTML('afterend', "<p class='no-valid-cf'><small>(*) </small></p>");
                taxCode.nextElementSibling.firstChild.appendChild(document.createTextNode(message));
                taxCode.setCustomValidity(message);
            }

            /**
             * The label of the tax code field without the required / optional marker.
             *
             * @param {Element} taxCode Input (#billing_tax_code).
             *
             * @returns {string}
             */
            function taxCodeLabelText(taxCode)
            {
                var label = document.querySelector('label[for="' + taxCode.id + '"]');
                if (!label) {
                    return taxCode.getAttribute('placeholder') || '';
                }

                var text = '';
                Array.prototype.slice.call(label.childNodes).forEach(function (node) {
                    if (3 === node.nodeType) {
                        text += node.textContent;
                    }
                });

                return text.trim() || taxCode.getAttribute('placeholder') || '';
            }

            /**
             * Tax code of the other shops outside Italy: shown as it is, never required (the rule before
             * the state per country, kept for the shops where the tax code is not managed).
             *
             * @param {Element} taxCodeField Field wrapper.
             * @param {Element} taxCode      Input.
             * @param {Element} taxCodeAbbr  Required / optional marker of the label, when there is one.
             */
            function notRequiredTaxCode(taxCodeField, taxCode, taxCodeAbbr)
            {
                taxCodeField.classList.remove('validate-required');
                if (taxCodeAbbr) {
                    taxCodeAbbr.classList.remove('required');
                    taxCodeAbbr.classList.add('optional');
                    taxCodeAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                    taxCodeAbbr.outerHTML = taxCodeAbbr.outerHTML.replace(/abbr/g, "span");
                }
                if (taxCode) {
                    taxCode.removeAttribute('required');
                }
            }

            /**
             * Bring the tax code field in line with the current country and customer type (classic
             * checkout of Peppol and KSeF shops), for the times the form changes without one of the
             * switch functions running: the checkout refresh.
             */
            function syncManagedTaxCode()
            {
                var country = document.getElementById('billing_country');
                var taxCode = document.getElementById('billing_tax_code');
                var taxCodeField = document.getElementById('billing_tax_code_field');
                if (wcBlockCheckout || !country || !taxCode || !taxCodeField) {
                    return;
                }

                var invoiceType = document.getElementById('billing_invoice_type');
                var type = '';
                if (invoiceType) {
                    type = invoiceType.value;
                } else {
                    var chosen = document.querySelector('#billing_invoice_type_field.form-radio_fields input[type=radio]:checked');
                    if (!chosen) {
                        return;
                    }
                    type = chosen.value;
                }

                var state = managedTaxCodeState(type, country.value);
                if (state) {
                    applyTaxCodeState(taxCodeField, taxCode, state, taxCodeNotForCustomer(type));
                }
            }

            function setRequired()
            {
                if (wcBlockCheckout) {
                    const interval = setInterval(() => {
                        var invoiceType = document.getElementById('billing_invoice_type');
                        var country = getBlockAddressField('country');

                        if (!invoiceType) {
                            invoiceType = document.querySelectorAll('#billing_invoice_type_field.form-radio_fields input[type=radio]');
                        }

                        if (!invoiceType || !country) {
                            return false;
                        }

                        if ('SELECT' === invoiceType.tagName) {
                            invoiceType.addEventListener('change', changeInvoiceTypeEventHandler);
                        } else {
                            invoiceType.forEach(function (radio) {
                                radio.addEventListener('click', function (evt) {
                                    changeInvoiceTypeEventHandler(evt)
                                })
                            })
                        }

                        country.addEventListener('change', changeCountryEventHandler);

                        clearInterval(interval);
                    }, 300);
                } else {
                    var invoiceType = document.getElementById('billing_invoice_type');
                    var country = document.getElementById('billing_country');
                    if (!invoiceType) {
                        invoiceType = document.querySelectorAll('#billing_invoice_type_field.form-radio_fields input[type=radio]');
                    }

                    if (!invoiceType || !country) {
                        return false;
                    }

                    if ('SELECT' === invoiceType.tagName) {
                        document.addEventListener('DOMContentLoaded', function () {
                            invoiceType.onchange = changeInvoiceTypeEventHandler;
                        }, false);
                    } else {
                        invoiceType.forEach(function (radio) {
                            radio.addEventListener('click', function (evt) {
                                changeInvoiceTypeEventHandler(evt)
                            })
                        })
                    }

                    document.addEventListener('DOMContentLoaded', function () {
                        country.onchange = changeCountryEventHandler;
                    }, false);
                }
            }

            /**
             * Change Country Handler
             *
             * @since 1.0.0
             *
             * @param event
             */
            function changeCountryEventHandler(event)
            {
                var country = event.target.value;
                var invoiceTypeSelect = document.getElementById('billing_invoice_type');
                var invoiceTypeRadios = document.querySelectorAll('#billing_invoice_type_field.form-radio_fields input[type=radio]');
                var choiceTypeSelect = document.getElementById('billing_choice_type');
                var choiceTypeRadios = document.querySelectorAll('#billing_choice_type_field.form-radio_fields input[type=radio]');

                // Toggle fields based on choice type (handle select or radios safely)
                if (choiceTypeSelect) {
                    toggleFieldsDisplay(choiceTypeSelect.value || '', event);
                } else if (choiceTypeRadios.length) {
                    var currentChoiceTypeValue = null;
                    choiceTypeRadios.forEach(function (radio) {
                        if (radio.checked) {
                            currentChoiceTypeValue = radio.value;
                        }
                    });
                    if (currentChoiceTypeValue) {
                        toggleFieldsDisplay(currentChoiceTypeValue, event);
                    }
                }

                // Work out current invoice type value
                var invoiceTypeValue = null;
                if (invoiceTypeSelect) {
                    invoiceTypeValue = invoiceTypeSelect.value;
                } else if (invoiceTypeRadios.length) {
                    invoiceTypeRadios.forEach(function (radio) {
                        if (radio.checked) {
                            invoiceTypeValue = radio.value;
                        }
                    });
                }

                if (!invoiceTypeValue) {
                    return false;
                }

                if ('IT' !== country) {
                    switchTypeNoIT(invoiceTypeValue, event);
                } else {
                    switchType(invoiceTypeValue, event);
                }
            }

            /**
             * Change Invoice Type Handler
             *
             * @since 1.0.0
             *
             * @param event
             */
            function changeInvoiceTypeEventHandler(event)
            {
                var country = document.getElementById('billing_country');
                if (wcBlockCheckout) {
                    country = getBlockAddressField('country');
                }

                var type = event.target.value;

                // IT country and not required fields and country is in UE
                if (country && 'IT' === country.value &&
                    -1 !== wc_el_inv_invoice.eu_vat_country.indexOf(country.value)
                ) {
                    switchType(type, event);
                } else {
                    switchTypeNoIT(type, event)
                }
            }

            /**
             * Switch Country
             *
             * @param country
             * @param type
             * @param event
             */
            function switchCountry(country, type, event)
            {
                if ('IT' !== country) {
                    switchTypeNoIT(type, event);
                } else {
                    switchType(type, event);
                }
            }

            /**
             * Switch No IT type
             * @param type
             * @param ev
             */
            function switchTypeNoIT(type, ev)
            {
                var country = document.getElementById('billing_country');
                if (wcBlockCheckout) {
                    country = getBlockAddressField('country');
                }

                var choiceTypeField = document.getElementById('billing_choice_type_field');
                var invoiceTypeField = document.getElementById('billing_invoice_type_field');
                var choiceTypeFieldLabel = document.querySelector('#billing_choice_type_field label[for*="billing_choice_type"]');
                var invoiceTypeFieldLabel = document.querySelector('#billing_invoice_type_field label[for*="billing_invoice_type"]');

                if (wcBlockCheckout) {
                    if (choiceTypeField) {
                        choiceTypeFieldLabel = choiceTypeField.querySelector('.components-base-control__label');
                    }
                    invoiceTypeFieldLabel = invoiceTypeField.querySelector('.components-base-control__label');
                }

                var sdi = document.getElementById('billing_sdi_type');
                var sdiField = document.getElementById('billing_sdi_type_field');
                var sdiLabel = document.querySelector('#billing_sdi_type_field label[for*="billing_sdi_type"]');
                if (sdiLabel) {
                    var sdiAbbr = sdiLabel.firstElementChild;
                }

                if (wcBlockCheckout) {
                    if (sdiField) {
                        sdiLabel = sdiField.querySelector('.components-base-control__label');
                    }
                    sdiAbbr = false;
                }

                var vat = document.getElementById('billing_vat_number');
                var vatField = document.getElementById('billing_vat_number_field');
                var vatLabel = document.querySelector('#billing_vat_number_field label[for="billing_vat_number"]');
                if (vatLabel) {
                    var vatAbbr = vatLabel.firstElementChild;
                }

                if (wcBlockCheckout) {
                    if (vatField) {
                        vatLabel = vatField.querySelector('.components-base-control__label');
                    }
                    vatAbbr = false;
                }

                var taxCode = document.getElementById('billing_tax_code');
                var taxCodeField = document.getElementById('billing_tax_code_field');
                var taxCodeLabel = document.querySelector('#billing_tax_code_field label[for="billing_tax_code"]');
                if (taxCode) {
                    if (taxCodeLabel) {
                        var taxCodeAbbr = taxCodeLabel.firstElementChild;
                    }

                    if (wcBlockCheckout) {
                        if (taxCodeField) {
                            taxCodeLabel = taxCodeField.querySelector('.components-base-control__label');
                        }
                        taxCodeAbbr = false;
                    }

                    clearTaxCodeValidationState(taxCode);
                }

                var choiceType = document.getElementById('billing_choice_type');
                var currentChoiceTypeValue = null;
                if (!choiceType) {
                    var choiceTypeRadio = document.querySelectorAll('#billing_choice_type_field.form-radio_fields input[type=radio]');
                    choiceTypeRadio.forEach(function (radio) {
                        if (radio.checked) {
                            currentChoiceTypeValue = radio.value;
                        }
                    })
                }

                // Sdi not required for no IT country
                if (sdiField) {
                    // SDI
                    sdiField.style.display = 'none';
                    sdiField.classList.remove('validate-required');
                    if (sdiAbbr) {
                        sdiAbbr.classList.remove('required');
                        sdiAbbr.classList.add('optional');
                        sdiAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                        sdiAbbr.outerHTML = sdiAbbr.outerHTML.replace(/abbr/g, "span");
                    }
                    sdi.removeAttribute('required');
                    sdi.value = '';
                }

                // Reset value on change
                if ('change' === ev.type) {
                    if (sdi) {
                        sdi.value = '';
                    }
                    if (vat) {
                        vat.value = '';
                    }
                    if (taxCode) {
                        taxCode.value = '';
                    }
                }

                // Peppol and KSeF shops (classic checkout): the tax code state of this country, "" elsewhere.
                var managedState = managedTaxCodeState(type, country ? country.value : '');

                // No UE not required VAT and TAX
                if (country &&
                    'show' !== wc_el_inv_invoice.hide_outside_ue &&
                    -1 === wc_el_inv_invoice.eu_vat_country.indexOf(country.value)
                ) {
                    // Remove required billing_company
                    toggleBillingCompany('private');

                    if (choiceTypeField) {
                        choiceTypeField.style.display = 'none';
                        if (choiceTypeFieldLabel && choiceTypeFieldLabel.firstElementChild) {
                            choiceTypeFieldLabel.firstElementChild.remove();
                        }
                    }
                    if (invoiceTypeField) {
                        invoiceTypeField.style.display = 'none';
                        if (invoiceTypeFieldLabel && invoiceTypeFieldLabel.firstElementChild) {
                            invoiceTypeFieldLabel.firstElementChild.remove();
                        }
                    }

                    // TAX
                    if (taxCodeField) {
                        taxCodeField.style.display = 'none';
                        taxCode.value = ''; // reset value
                        if (taxCodeAbbr) {
                            taxCodeAbbr.classList.remove('required');
                        }
                        taxCodeField.classList.remove('validate-required');
                        taxCode.removeAttribute('required');
                        if ('hidden' === managedState) {
                            // Peppol and KSeF shops: the same state as the server, errors of the field cleared too.
                            applyTaxCodeState(taxCodeField, taxCode, managedState, false);
                        }
                    }

                    // VAT
                    if (vatField) {
                        vatField.style.display = 'none';
                        vat.value = ''; // reset value
                        if (vatAbbr) {
                            vatAbbr.classList.remove('required');
                        }
                        vatField.classList.remove('validate-required');
                        vat.removeAttribute('required');
                    }
                    return;
                } else {
                    if (choiceTypeField) {
                        if (choiceTypeFieldLabel && choiceTypeFieldLabel.firstElementChild) {
                            choiceTypeFieldLabel.firstElementChild.remove();
                        }
                        choiceTypeField.style.display = 'block';
                    }
                    if (invoiceTypeField) {
                        if (invoiceTypeFieldLabel && invoiceTypeFieldLabel.firstElementChild) {
                            invoiceTypeFieldLabel.firstElementChild.remove();
                        }
                        invoiceTypeField.style.display = 'block';
                    }
                }

                // The option only applies inside the EU: a customer outside the EU is never
                // blocked by the VAT number or the tax code (same rule as the server validation).
                var isExtraEuCountry = !!country && -1 === wc_el_inv_invoice.eu_vat_country.indexOf(country.value);

                if ('1' === wc_el_inv_invoice.invoice_required && !isExtraEuCountry) {
                    // Initialize display fields
                    if (choiceTypeField) {
                        choiceTypeField.style.display = 'block';
                        if (choiceTypeFieldLabel && choiceTypeFieldLabel.firstElementChild &&
                            'ABBR' !== choiceTypeFieldLabel.firstElementChild.nodeName &&
                            !choiceTypeFieldLabel.querySelector('.required')
                        ) {
                            $(choiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                        } else {
                            if (choiceTypeFieldLabel && null === choiceTypeFieldLabel.firstElementChild) {
                                $(choiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                            }
                        }
                    }
                    if (invoiceTypeField) {
                        invoiceTypeField.style.display = 'block';
                        if (invoiceTypeFieldLabel && invoiceTypeFieldLabel.firstElementChild &&
                            'ABBR' !== invoiceTypeFieldLabel.firstElementChild.nodeName &&
                            !invoiceTypeFieldLabel.querySelector('.required')
                        ) {
                            $(invoiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                        } else {
                            if (invoiceTypeFieldLabel && null === invoiceTypeFieldLabel.firstElementChild) {
                                $(invoiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                            }
                        }
                    }

                    // TAX
                    // Peppol and KSeF shops: the state the server enforces for this country. Elsewhere the
                    // tax code (codice fiscale) is an Italian concept: shown, but never required outside
                    // Italy, whatever the option says.
                    if (taxCodeField) {
                        if (managedState) {
                            applyTaxCodeState(taxCodeField, taxCode, managedState, taxCodeNotForCustomer(type));
                        } else {
                            taxCodeField.style.display = 'block';
                            notRequiredTaxCode(taxCodeField, taxCode, taxCodeAbbr);
                        }
                    }

                    // VAT
                    if (vatField) {
                        vatField.style.display = 'block';
                        vatField.classList.add('validate-required');
                        if (vatAbbr) {
                            vatAbbr.classList.remove('optional');
                            vatAbbr.classList.add('required');
                            vatAbbr.innerText = '*';
                            vatAbbr.setAttribute('title', wc_el_inv_invoice.required_text);
                            vatAbbr.outerHTML = vatAbbr.outerHTML.replace(/span/g, "abbr");
                        }
                        if (vat) {
                            vat.setAttribute('required', 'required');
                        }
                    }
                } else {

                    // TAX
                    if (taxCodeField) {
                        if (managedState) {
                            applyTaxCodeState(taxCodeField, taxCode, managedState, taxCodeNotForCustomer(type));
                        } else {
                            notRequiredTaxCode(taxCodeField, taxCode, taxCodeAbbr);
                        }
                    }

                    // VAT
                    if (vatField) {
                        vatField.classList.remove('validate-required');
                        if (vatAbbr) {
                            vatAbbr.classList.remove('required');
                            vatAbbr.classList.add('optional');
                            vatAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                            vatAbbr.outerHTML = vatAbbr.outerHTML.replace(/abbr/g, "span");
                        }
                        if (vat) {
                            vat.removeAttribute('required');
                        }
                    }
                }

                if (invoiceTypeField) {
                    invoiceTypeField.style.display = 'block';
                }

                if (currentChoiceTypeValue && 'receipt' === currentChoiceTypeValue) {
                    invoiceTypeField.style.display = 'none';
                }

                if (choiceType && 'receipt' === choiceType.value) {
                    invoiceTypeField.style.display = 'none';
                }

                if (currentChoiceTypeValue && 'receipt' === currentChoiceTypeValue ||
                    choiceType && 'receipt' === choiceType.value) {
                    type = '';
                }

                switch (type) {
                    default:
                    case 'private':
                        if (vat) {
                            // VAT
                            vatField.style.display = 'none';
                            if (vatAbbr) {
                                vatAbbr.classList.remove('required');
                                vatAbbr.classList.add('optional');
                            }
                            vatField.classList.remove('validate-required');
                            if (vatAbbr) {
                                vatAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                                vatAbbr.innerHTML = vatAbbr.outerHTML.replace(/abbr/g, "span");
                            }
                            vat.removeAttribute('required');
                        }
                        // disable_cf only applies to company/freelance, never
                        // to private (see switchType() above for the same note).
                        if (taxCode && 'hidden' !== managedState) {
                            taxCodeField.style.display = 'block';
                        }
                        break;
                    case 'company':
                    case 'freelance':
                        if (vat) {
                            vatField.style.display = 'block';
                        }
                        if (taxCode && 'on' === wc_el_inv_invoice.disable_cf) {
                            // TAX
                            if (taxCodeField) {
                                taxCodeField.style.display = 'none';
                            }
                            if (taxCodeAbbr) {
                                taxCodeAbbr.classList.remove('required');
                                taxCodeAbbr.classList.add('optional');
                            }
                            if (taxCodeField) {
                                taxCodeField.classList.remove('validate-required');
                            }
                            if (taxCodeAbbr) {
                                taxCodeAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                            }
                            if (vatAbbr && taxCodeAbbr) {
                                taxCodeAbbr.innerText = vatAbbr.outerHTML.replace(/abbr/g, "span");
                            }
                            if (taxCode) {
                                taxCode.removeAttribute('required');
                            }
                        }
                        break;
                    case '':
                        if (taxCodeField) {
                            taxCodeField.style.display = 'none';
                        }
                        if (sdiField) {
                            sdiField.style.display = 'none';
                        }
                        if (vatField) {
                            vatField.style.display = 'none';
                        }
                        break;
                }

                if (taxCode && type !== 'private' && type !== 'company' && type !== 'freelance') {
                    clearTaxCodeValidationState(taxCode);
                }

                // Toggle billing company by custom type
                toggleBillingCompany(type);
            }

            /**
             * toggleBillingCompany
             * Toggle billing company by custom type
             *
             * @since 4.4.0
             */
            function toggleBillingCompany(type)
            {
                var companyFiled = document.getElementById('billing_company');
                if (wcBlockCheckout) {
                    companyFiled = document.getElementById('billing-company');
                }

                if (companyFiled) {
                    var companyFieldWrap = companyFiled.closest('p');
                    var companyLabel = null;
                    var companySpan = null;
                    var abbrCompany = null;
                    if (companyFieldWrap) {
                        companyLabel = companyFieldWrap.querySelector('label');
                        if (companyLabel) {
                            abbrCompany = companyLabel.querySelector('.required');
                            companySpan = companyFieldWrap.querySelector('label .optional');
                        }

                        if ('company' === type) {
                            companyFiled.setAttribute('required', 'required');
                            companyFieldWrap.classList.add('validate-required');
                            if (companySpan) {
                                companySpan.style.display = 'none';
                            }
                            if (!abbrCompany && companyLabel) {
                                companyLabel.insertAdjacentHTML('beforeend', '<abbr class="required">*</abbr>');
                            }
                        } else {
                            companyFiled.removeAttribute('required');
                            companyFieldWrap.classList.remove('validate-required');
                            if (companySpan) {
                                companySpan.style.display = 'inline';
                            }
                            if (abbrCompany) {
                                abbrCompany.remove();
                            }
                        }
                    }
                }
            }

            /**
             * Switch Type and set args in input
             *
             * @since 1.0.0
             *
             * @param type
             * @param ev
             */
            function switchType(type, ev)
            {
                var country = document.getElementById('billing_country');
                if (wcBlockCheckout) {
                    country = getBlockAddressField('country');
                }

                var choiceTypeField = document.getElementById('billing_choice_type_field');
                var invoiceTypeField = document.getElementById('billing_invoice_type_field');
                var choiceTypeFieldLabel = document.querySelector('#billing_choice_type_field label[for*="billing_choice_type"]');
                var invoiceTypeFieldLabel = document.querySelector('#billing_invoice_type_field label[for*="billing_invoice_type"]');
                if (wcBlockCheckout) {
                    if (choiceTypeField) {
                        choiceTypeFieldLabel = choiceTypeField.querySelector('.components-base-control__label');
                    }
                    invoiceTypeFieldLabel = invoiceTypeField.querySelector('.components-base-control__label');
                }

                var choiceType = document.getElementById('billing_choice_type');
                if (!choiceType) {
                    var choiceType = document.querySelectorAll('#billing_choice_type_field.form-radio_fields input[type=radio]');
                }
                var sdi = document.getElementById('billing_sdi_type');
                var sdiField = document.getElementById('billing_sdi_type_field');
                var sdiInput = document.getElementById('billing_sdi_type');
                var sdiLabel = document.querySelector('#billing_sdi_type_field label[for="billing_sdi_type"]');
                var sdiDesc = document.querySelector('#billing_sdi_type_field #billing_sdi_type-description');
                if (sdi && sdiLabel) {
                    var sdiAbbr = sdiLabel.firstElementChild;
                }

                if (wcBlockCheckout) {
                    if (sdiField) {
                        sdiLabel = sdiField.querySelector('.components-base-control__label');
                    }
                    sdiAbbr = false;
                }

                var vat = document.getElementById('billing_vat_number');
                var vatField = document.getElementById('billing_vat_number_field');
                var vatLabel = document.querySelector('#billing_vat_number_field label[for="billing_vat_number"]');
                if (vatLabel) {
                    var vatAbbr = vatLabel.firstElementChild;
                }

                if (wcBlockCheckout) {
                    if (vatField) {
                        vatLabel = vatField.querySelector('.components-base-control__label');
                    }
                    vatAbbr = false;
                }

                var taxCode = document.getElementById('billing_tax_code');
                var taxCodeField = document.getElementById('billing_tax_code_field');
                var taxCodeLabel = document.querySelector('#billing_tax_code_field label[for="billing_tax_code"]');

                if (taxCode && taxCodeLabel) {
                    var taxCodeAbbr = taxCodeLabel.firstElementChild;
                }

                if (wcBlockCheckout) {
                    if (taxCodeField) {
                        taxCodeLabel = taxCodeField.querySelector('.components-base-control__label');
                    }
                    taxCodeAbbr = false;
                }

                // No UE check
                if (-1 === wc_el_inv_invoice.eu_vat_country.indexOf(country.value)) {
                    return;
                }

                // No IT check
                if ('IT' !== country.value) {
                    return;
                }

                // Reset value on change
                if ('change' === ev.type) {
                    if (sdi) {
                        sdi.value = '';
                    }
                    if (vat) {
                        vat.value = '';
                    }
                    if (taxCode) {
                        taxCode.value = '';
                    }
                }

                // Peppol and KSeF shops (classic checkout): the tax code state of Italy, "" elsewhere.
                var managedState = managedTaxCodeState(type, country.value);

                // Initialize display fields
                if (choiceTypeField) {
                    choiceTypeField.style.display = 'block';
                    if (choiceTypeFieldLabel && choiceTypeFieldLabel.firstElementChild &&
                        'ABBR' !== choiceTypeFieldLabel.firstElementChild.nodeName &&
                        !choiceTypeFieldLabel.querySelector('.required')
                    ) {
                        $(choiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                    } else {
                        if (choiceTypeFieldLabel && null === choiceTypeFieldLabel.firstElementChild) {
                            $(choiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                        }
                    }
                }

                if (invoiceTypeField) {
                    invoiceTypeField.style.display = 'block';
                    if (invoiceTypeFieldLabel && invoiceTypeFieldLabel.firstElementChild &&
                        'ABBR' !== invoiceTypeFieldLabel.firstElementChild.nodeName &&
                        !invoiceTypeFieldLabel.querySelector('.required')
                    ) {
                        $(invoiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                    } else {
                        if (invoiceTypeFieldLabel && null === invoiceTypeFieldLabel.firstElementChild) {
                            $(invoiceTypeFieldLabel).append('<abbr class="required">*</abbr>');
                        }
                    }
                }

                if (taxCodeField && 'hidden' !== managedState) {
                    taxCodeField.style.display = 'block';
                }
                if (vatField) {
                    vatField.style.display = 'block';
                }

                switch (type) {
                    default:
                    case 'private':
                        // TAX-CODE. Always shown for a private customer -
                        // disable_cf only applies to company/freelance (per
                        // its own admin description: "solo per aziende e
                        // liberi professionisti"), never to private.
                        if (taxCode) {
                            if (country &&
                                'IT' === country.value &&
                                'on' === wc_el_inv_invoice.active_js_cf_check
                            ) {
                                cfCheck();
                                taxCode.dispatchEvent(new Event('change'));
                            }

                            if (managedState) {
                                // Peppol/KSeF shop: the state the server enforces for Italy.
                                applyTaxCodeState(taxCodeField, taxCode, managedState, taxCodeNotForCustomer(type));
                            } else if ('optional' === wc_el_inv_invoice.tax_code_mode) {
                                // Peppol/KSeF shop: a private customer can leave the tax code. The server
                                // makes it required only when the shop asks for it (tax_code_mode "required").
                                taxCodeField.style.display = 'block';
                                taxCodeField.classList.remove('validate-required');
                                taxCode.removeAttribute('required');
                            } else {
                                taxCodeField.style.display = 'block';
                                if (taxCodeAbbr) {
                                    taxCodeAbbr.classList.remove('optional');
                                    taxCodeAbbr.classList.add('required');
                                }
                                taxCodeField.classList.add('validate-required');
                                if (taxCodeAbbr) {
                                    taxCodeAbbr.innerText = '*';
                                    taxCodeAbbr.outerHTML = taxCodeAbbr.outerHTML.replace(/span/g, "abbr");
                                }
                                taxCode.setAttribute('required', 'required');
                            }
                        }
                        // SDI check
                        if (sdiField) {
                            // SDI
                            sdiField.style.display = 'none';
                            sdiField.classList.remove('validate-required');
                            sdi.removeAttribute('required');
                            sdi.value = ''; // reset value
                            if (sdiAbbr) {
                                sdiAbbr.classList.remove('required');
                                sdiAbbr.classList.add('optional');
                                sdiAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                                sdiAbbr.outerHTML = sdiAbbr.outerHTML.replace(/abbr/g, "span");
                            }
                        }

                        // VAT
                        if (vatField) {
                            vatField.style.display = 'none';
                            vatField.classList.remove('validate-required');
                            if (vatAbbr) {
                                vatAbbr.classList.remove('required');
                                vatAbbr.classList.add('optional');
                                vatAbbr.innerText = '(' + wc_el_inv_invoice.not_required_text + ')';
                                vatAbbr.outerHTML = vatAbbr.outerHTML.replace(/abbr/g, "span");
                            }
                            if (vat) {
                                vat.removeAttribute('required');
                            }
                        }

                        break;
                    case 'company':
                    case 'freelance':
                        // SDI check
                        if (sdiField) {
                            if ('on' !== wc_el_inv_invoice.disable_pec_sdi) {
                                // SDI
                                sdiField.style.display = 'block';
                                sdiField.classList.add('validate-required');
                                if (sdiAbbr) {
                                    sdiAbbr.classList.remove('optional');
                                    sdiAbbr.classList.add('required');
                                    sdiAbbr.innerText = '*';
                                    sdiAbbr.setAttribute('title', wc_el_inv_invoice.required_text);
                                    sdiAbbr.outerHTML = sdiAbbr.outerHTML.replace(/span/g, "abbr");
                                }
                                sdi.setAttribute('required', 'required');
                                if (sdiDesc) {
                                    sdiDesc.innerText = wc_el_inv_invoice.sdi_description;
                                }
                                sdiInput.placeholder = wc_el_inv_invoice.sdi_placeholder;
                            } else {
                                sdiField.style.display = 'none';
                                sdi.removeAttribute('required');
                            }
                        }

                        // VAT
                        if (vatField) {
                            vatField.style.display = 'block';
                            vatField.classList.add('validate-required');
                            if (vatAbbr) {
                                vatAbbr.classList.remove('optional');
                                vatAbbr.classList.add('required');
                                vatAbbr.innerText = '*';
                                vatAbbr.setAttribute('title', wc_el_inv_invoice.required_text);
                                vatAbbr.outerHTML = vatAbbr.outerHTML.replace(/span/g, "abbr");
                            }
                            if (vat) {
                                vat.setAttribute('required', 'required');
                            }
                        }

                        // TAX-CODE
                        if (taxCode && 'on' !== wc_el_inv_invoice.disable_cf) {
                            taxCodeField.style.display = 'block';
                            taxCodeField.classList.add('validate-required');

                            if (taxCodeAbbr) {
                                taxCodeAbbr.classList.remove('optional');
                                taxCodeAbbr.classList.add('required');
                                taxCodeAbbr.innerText = '*';
                                taxCodeAbbr.setAttribute('title', wc_el_inv_invoice.required_text);
                                taxCodeAbbr.outerHTML = taxCodeAbbr.outerHTML.replace(/span/g, "abbr");
                            }
                            taxCode.setAttribute('required', 'required');
                        } else if (taxCode && 'on' === wc_el_inv_invoice.disable_cf) {
                            if (taxCodeField) {
                                taxCodeField.style.display = 'none';
                                taxCode.removeAttribute('required');
                            }
                            clearTaxCodeValidationState(taxCode);
                        }

                        if (taxCode) {
                            clearTaxCodeValidationState(taxCode);
                        }
                        break;
                    case '':
                        if (taxCodeField) {
                            taxCodeField.style.display = 'none';
                        }
                        if (sdiField) {
                            sdiField.style.display = 'none';
                        }
                        if (vatField) {
                            vatField.style.display = 'none';
                        }
                        break;
                }

                if (taxCode && type !== 'private' && type !== 'company' && type !== 'freelance') {
                    clearTaxCodeValidationState(taxCode);
                }

                // Peppol and KSeF shops: company, freelance and no type do not get the tax code.
                if (managedState && taxCodeNotForCustomer(type)) {
                    applyTaxCodeState(taxCodeField, taxCode, managedState, true);
                }

                // Logic for displaying the fields if set to "receipt" at the change of state.
                if ('SELECT' === choiceType.tagName) {
                    var currentChoiceType = choiceType.options[choiceType.selectedIndex];
                    if (currentChoiceType && 'receipt' === currentChoiceType.value) {
                        toggleFieldsDisplay(currentChoiceType.value, ev);
                    }
                } else {
                    if (choiceType && choiceType.length) {
                        var currentChoiceTypeValue = null;
                        choiceType.forEach(function (radio) {
                            if (radio.checked) {
                                currentChoiceTypeValue = radio.value;
                            }
                        })
                        if (currentChoiceTypeValue && 'receipt' === currentChoiceTypeValue) {
                            toggleFieldsDisplay(currentChoiceTypeValue, ev);
                        }
                    }
                }

                // Toggle billing company by custom type
                toggleBillingCompany(type);
            }

            /**
             * Choice type
             * @param ev
             */
            function choiceType(ev)
            {
                var editAddress = document.querySelector('body.woocommerce-edit-address');
                var choiceType = document.getElementById('billing_choice_type');
                var choiceTypeRadio = document.querySelectorAll('#billing_choice_type_field.form-radio_fields input[type=radio]');

                // billing_choice_type radio
                if (!choiceType && choiceTypeRadio) {
                    // load
                    var choiceTypeRadioValue = '';
                    choiceTypeRadio.forEach(function (radio) {
                        if (radio.checked) {
                            choiceTypeRadioValue = radio.value;
                        }
                    })
                    toggleFieldsDisplay(choiceTypeRadioValue, ev);
                    // Change
                    choiceTypeRadio.forEach(function (radio) {
                        radio.addEventListener('change', function (evt) {
                            toggleFieldsDisplay(this.value, evt);
                        })
                    })
                }

                initSelect2();

                // Remove optional text
                var choiceTypeLabel = document.querySelector('#billing_choice_type_field label[for="billing_choice_type"] span.optional');
                if (choiceTypeLabel) {
                    choiceTypeLabel.remove();
                }

                if (choiceType && 'load' === ev.type && !editAddress) {
                    toggleFieldsDisplay(choiceType.options[choiceType.selectedIndex].value, ev);
                }

                if (choiceType) {
                    $(choiceType).on('change', function (evt) {
                        toggleFieldsDisplay(this.value, evt);
                    });
                }

                if (editAddress) {
                    toggleFieldsDisplay('edit-address', ev);
                }
            }

            /**
             * Toggle Display fields
             *
             * @param type
             * @param ev
             */
            function toggleFieldsDisplay(type, ev)
            {
                var invoiceType = document.getElementById('billing_invoice_type');
                if (!invoiceType) {
                    invoiceType = document.querySelectorAll('#billing_invoice_type_field.form-radio_fields input[type=radio]');
                }
                var invoiceTypeField = document.getElementById('billing_invoice_type_field');
                var sdiField = document.getElementById('billing_sdi_type_field');
                var vatField = document.getElementById('billing_vat_number_field');
                var taxCodeField = document.getElementById('billing_tax_code_field');
                var sdi = document.getElementById('billing_sdi_type');
                var vat = document.getElementById('billing_vat_number');
                var taxCode = document.getElementById('billing_tax_code');


                switch (type) {
                    case'invoice':
                        var country = document.getElementById('billing_country');
                        if (wcBlockCheckout) {
                            country = getBlockAddressField('country');
                        }

                        if ('SELECT' === invoiceType.tagName) {
                            // Check condition for display fields based on country and invoice type selected
                            if ('' === invoiceType.options[invoiceType.selectedIndex].value) {
                                invoiceTypeField.style.display = 'block';
                            } else {
                                invoiceTypeField.style.display = 'block';

                                if ('private' === invoiceType.options[invoiceType.selectedIndex].value) {
                                    if (taxCodeField) {
                                        taxCodeField.style.display = 'block';
                                    }
                                    if (taxCode && (type === 'load' || taxCode.value === 'XXXXXX00L00L000X')) {
                                        taxCode.value = '';
                                    }

                                } else if ('company' === invoiceType.options[invoiceType.selectedIndex].value ||
                                           'freelance' === invoiceType.options[invoiceType.selectedIndex].value
                                ) {
                                    // Display and reset value
                                    if (vat) {
                                        vatField.style.display = 'block';
                                        if ('load' !== ev.type) {
                                            vat.value = '';
                                        }
                                    }
                                    // Display Only IT
                                    if ('IT' === country.value) {
                                        if (sdi) {
                                            sdiField.style.display = 'block';
                                            if ('load' !== ev.type) {
                                                sdi.value = '';
                                            }
                                        }
                                    }
                                    if (taxCode) {
                                        taxCodeField.style.display = 'block';
                                        if ('load' !== ev.type) {
                                            taxCode.value = '';
                                        }
                                    }
                                }

                                switchType(invoiceType.options[invoiceType.selectedIndex].value, ev);
                            }
                        } else {
                            if (!invoiceType.length) {
                                return false;
                            }
                            var invoiceTypeValue = invoiceType[0].value;
                            invoiceType.forEach(function (radio) {
                                if (radio.checked) {
                                    invoiceTypeValue = radio.value;
                                }
                            })
                            // Check condition for display fields based on country and invoice type selected
                            if ('' === invoiceTypeValue) {
                                invoiceTypeField.style.display = 'block';
                            } else {
                                invoiceTypeField.style.display = 'block';

                                if ('private' === invoiceTypeValue) {
                                    if (taxCodeField) {
                                        taxCodeField.style.display = 'block';
                                    }
                                    if (taxCode && (type === 'load' || taxCode.value === 'XXXXXX00L00L000X')) {
                                        taxCode.value = '';
                                    }

                                } else if ('company' === invoiceTypeValue ||
                                           'freelance' === invoiceTypeValue
                                ) {
                                    // Display and reset value
                                    if (vat) {
                                        vatField.style.display = 'block';
                                        if ('load' !== ev.type) {
                                            vat.value = '';
                                        }
                                    }
                                    // Display Only IT
                                    if ('IT' === country.value) {
                                        if (sdi) {
                                            sdiField.style.display = 'block';
                                            if ('load' !== ev.type) {
                                                sdi.value = '';
                                            }
                                        }
                                    }
                                    if (taxCode) {
                                        taxCodeField.style.display = 'block';
                                        if ('load' !== ev.type) {
                                            taxCode.value = '';
                                        }
                                    }
                                }

                                switchType(invoiceTypeValue, ev);
                            }
                        }
                        // Peppol and KSeF shops: back from the receipt, the tax code field takes the state
                        // of the current country (switchType() leaves the other countries alone).
                        syncManagedTaxCode();
                        break;
                    case'receipt':
                        // Reset billing company required
                        toggleBillingCompany(null);
                        // It serves as a discriminant to generate the receipt
                        // fake data to validate the fields
                        if (vat) {
                            vat.value = '11111111111';
                            vatField.style.display = 'none';
                        }
                        if (sdi) {
                            sdi.value = '1111111';
                            sdiField.style.display = 'none';
                        }
                        if (taxCode) {
                            taxCode.value = 'XXXXXX00L00L000X';
                            taxCodeField.style.display = 'none';
                            clearTaxCodeValidationState(taxCode);
                            if (managedTaxCodeEnabled()) {
                                // Peppol and KSeF shops: hidden and not required, the value is the receipt's own.
                                applyTaxCodeState(taxCodeField, taxCode, 'hidden', true);
                            }
                        }
                        invoiceTypeField.style.display = 'none';
                        break;
                    // Reset fields
                    case'reset':
                        // Reset billing company required
                        toggleBillingCompany(null);
                        if (vat) {
                            vat.value = '';
                        }
                        if (sdi) {
                            sdi.value = '';
                        }
                        if (taxCode) {
                            taxCode.value = '';
                            clearTaxCodeValidationState(taxCode);
                        }
                        break;
                    case 'edit-address':
                        // Support other plugin save fields
                        if (taxCode && taxCode.value !== '') {
                            taxCodeField.style.display = 'block';
                        }
                        if (vat && vat.value !== '') {
                            vatField.style.display = 'block';
                        }
                        if (sdi && sdi.value !== '') {
                            sdiField.style.display = 'block';
                        }
                        break
                    default:
                        break;
                }
            }

            /**
             * Vies check via ajax for default checkout
             */
            function viesCheckActions()
            {
                if (wcBlockCheckout) {
                    // Use block vies check function
                    return false
                }

                /**
                 * callViesCheck
                 * @param vatNumber
                 * @param taxCode
                 * @param invoiceType
                 * @param choiceType
                 * @param country
                 */
                function callViesCheck(vatNumber, taxCode, invoiceType, choiceType, country)
                {
                    fetch(wc_el_inv_invoice.ajax_url, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'popCheckoutViesCheck',
                            nonce: wc_el_inv_invoice.ajax_nonce,
                            vat_number: vatNumber,
                            tax_code: taxCode,
                            invoice_type: invoiceType,
                            choice_type: choiceType,
                            country: country,
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            var vatField = $('#billing_vat_number_field label');
                            var valid = $('#billing_vat_number_field label .valid_vies');
                            var notValid = $('#billing_vat_number_field label .not_valid_vies');
                            var viesTrigger = $('.order-total #wc_el_inv_vies_trigger');
                            if (viesTrigger.length !== 0) {
                                viesTrigger.remove();
                            }

                            if (valid.length !== 0) {
                                valid.remove();
                            }
                            if (notValid.length !== 0) {
                                notValid.remove();
                            }

                            if ('not_necessary' === data.data.vies) {
                                return;
                            }

                            if (data.success) {
                                vatField.append(' <small style="color:green;" class="valid_vies">' + data.data.message + '</small>');
                            } else {
                                vatField.append(' <small style="color:red;" class="not_valid_vies">' + data.data.message + '</small>');
                            }

                            $('body').trigger('update_checkout');
                        })
                        .catch(err => {
                            console.error("VIES fetch error:", err);
                        });
                }

                var viesDebounce;

                function triggerViesCheck()
                {
                    clearTimeout(viesDebounce);
                    viesDebounce = setTimeout(() => {
                        const vatNumber = $('#billing_vat_number').val()?.trim();
                        const taxCode = $('#billing_tax_code').val()?.trim();
                        const invoiceType = $('#billing_invoice_type').val()?.trim();
                        const choiceType = $('#billing_choice_type').val()?.trim();
                        const country = $('#billing_country').val()?.trim();

                        callViesCheck(vatNumber, taxCode, invoiceType, choiceType, country);
                    }, 300);
                }

                $('#billing_choice_type, #billing_invoice_type, #billing_country, #billing_vat_number, #billing_tax_code')
                    .on('change', triggerViesCheck);

                triggerViesCheck();
            }

            /**
             * Vies check via ajax for checkout block
             */
            function viesCheckCheckoutBlock()
            {
                if (!wcBlockCheckout) {
                    return;
                }

                // callViesCheck/triggerViesCheck/updateTotalsAfterVies/forceBatchRequest
                // are shared, init()-level functions (see above) rather than being
                // redefined here on every call - only the event binding below needs
                // to (re)run each time this is called.
                (function ($) {
                    // Namespaced and re-bound with .off() first: viesCheckCheckoutBlock()
                    // can run again after the initial load (fields can (re)mount on the
                    // block checkout), and without this a repeat call would stack a
                    // duplicate handler per call instead of replacing it. Country is
                    // deliberately not in this list - see resetViesExemptionOnAddressChange().
                    $('#billing_choice_type, #billing_invoice_type, #billing_vat_number, #billing_tax_code')
                        .off('change.pop_vies_check blur.pop_vies_check')
                        .on('change.pop_vies_check blur.pop_vies_check', triggerViesCheck);

                    // Both billing-country and shipping-country are bound: only one
                    // exists at a time depending on "Use same address for billing",
                    // but binding to both is a harmless no-op for whichever one isn't
                    // in the DOM.
                    $('#billing-country, #shipping-country')
                        .off('change.pop_vies_reset')
                        .on('change.pop_vies_reset', resetViesExemptionOnAddressChange);

                    triggerViesCheck();
                })(jQuery);
            }

            /**
             * CF check
             */
            function cfCheck()
            {
                var name = document.getElementById('billing_first_name');
                var lastName = document.getElementById('billing_last_name');
                if (wcBlockCheckout) {
                    name = getBlockAddressField('first_name');
                    lastName = getBlockAddressField('last_name');
                }

                var taxCode = document.getElementById('billing_tax_code');
                var invoiceType = document.getElementById('billing_invoice_type');
                var checkCodeFinal = false;
                var computeInverse = {};

                // Reset on change name and last name
                $(name).off('change.pop_cf_check').on('change.pop_cf_check', function () {
                    taxCode.value = ''
                });
                $(lastName).off('change.pop_cf_check').on('change.pop_cf_check', function () {
                    taxCode.value = ''
                });

                // Tax code change. Namespaced and re-bound with .off() first
                // so calling cfCheck() again (e.g. on the block checkout,
                // where fields can (re)mount after the initial load) never
                // stacks duplicate handlers on the same field.
                $(taxCode).off('change.pop_cf_check').on('change.pop_cf_check', function () {
                    taxCode.setCustomValidity("");
                    taxCode.setCustomValidity("");
                    var CF = this.value.toUpperCase();
                    var checkCode = CodiceFiscale.check(CF);

                    if ('private' === invoiceType.options[invoiceType.selectedIndex].value) {
                        // Final check
                        if (this.value.length <= 16 && true === checkCode) {
                            computeInverse = CodiceFiscale.computeInverse(CF);
                            var args = {
                                name: name.value,
                                surname: lastName.value,
                                gender: computeInverse.gender,
                                birthday: computeInverse.birthday,
                                birthplace: computeInverse.birthplace
                            };
                            var cfDataFinal = new CodiceFiscale(args);
                            checkCodeFinal = (0 === cfDataFinal.code.indexOf(computeInverse.surname + computeInverse.name));
                        } else {
                            checkCodeFinal = false;
                        }
                        if (!checkCodeFinal) {
                            setTimeout(function () {
                                var cfMessage = taxCode.nextElementSibling;
                                if (cfMessage) {
                                    cfMessage.remove();
                                }

                                //taxCode.value = '';
                                taxCode.insertAdjacentHTML('afterend',
                                    "<p class='no-valid-cf'><small>(*) <b>" + CF + "</b> " + wc_el_inv_invoice.invalid_tax_code + "</small></p>"
                                );
                                taxCode.setCustomValidity(wc_el_inv_invoice.pop_invalid_tax_code);
                            }, 200);
                            return false;
                        } else {
                            clearTaxCodeValidationState(taxCode);
                            return true;
                        }
                    } else {
                        clearTaxCodeValidationState(taxCode);
                    }
                })
            }

            /**
             * initializedScripts
             * @param ev
             * @returns {boolean}
             */
            function initializedScripts(ev)
            {
                // Default
                var invoiceType = document.getElementById('billing_invoice_type');
                var country = document.getElementById('billing_country');
                if (wcBlockCheckout) {
                    country = getBlockAddressField('country');
                }

                var taxCode = document.getElementById('billing_tax_code');

                if (!invoiceType) {
                    invoiceType = document.querySelectorAll('#billing_invoice_type_field.form-radio_fields input[type=radio]');
                }

                if (!invoiceType) {
                    return false;
                }

                if (!country) {
                    return false;
                }

                if (country) {
                    var readOnly = country.getAttribute('readonly');
                    if (readOnly && 'readonly' === readOnly) {
                        country.closest('#billing_country_field').style.display = 'none';
                    }
                }

                // Remove optional label
                var invoiceTypeLabelOption = document.querySelector('label[for="billing_invoice_type"] .optional');
                if (invoiceTypeLabelOption) {
                    invoiceTypeLabelOption.remove();
                }

                // Required and in not UE country
                if ('SELECT' === invoiceType.tagName) {
                    if (country &&
                        'IT' === country.value &&
                        -1 !== wc_el_inv_invoice.eu_vat_country.indexOf(country.value)
                    ) {
                        if (invoiceType.tagName.toLowerCase() === 'select') {
                            switchType(invoiceType.options[invoiceType.selectedIndex].value, ev);
                        } else if (invoiceType.tagName.toLowerCase() === 'input') {
                            switchType(invoiceType.value, ev);
                        }
                    } else {
                        if (invoiceType.tagName.toLowerCase() === 'select') {
                            switchTypeNoIT(invoiceType.options[invoiceType.selectedIndex].value, ev);
                        } else if (invoiceType.tagName.toLowerCase() === 'input') {
                            switchTypeNoIT(invoiceType.value, ev);
                        }
                    }

                    // Switch country
                    if (country) {
                        switchCountry(country.value, invoiceType.value, ev);
                    }

                } else {
                    if (!invoiceType || !invoiceType.length || !invoiceType[0]) {
                        return false;
                    }
                    if (country &&
                        'IT' === country.value &&
                        -1 !== wc_el_inv_invoice.eu_vat_country.indexOf(country.value)
                    ) {
                        switchType(invoiceType[0].value, ev);
                    } else {
                        switchTypeNoIT(invoiceType[0].value, ev);
                    }

                    // Switch country
                    if (country) {
                        switchCountry(country.value, invoiceType[0].value, ev);
                    }
                }

                choiceType(ev);
                initSelect2();
                cloneValueVat();
                if (taxCode && managedTaxCodeEnabled()) {
                    // Namespaced and re-bound with .off() first, as the other checks of this field.
                    $(taxCode).off('change.pop_tax_len blur.pop_tax_len').on('change.pop_tax_len blur.pop_tax_len', function () {
                        checkManagedTaxCodeLength(taxCode);
                    });
                }
                // VIES check is available on every plan (Fase 5), this leftover
                // free-plan gate blocked it client-side even though the AJAX
                // handler itself (popCheckoutViesCheck) never gated on plan.
                viesCheckActions();
                viesCheckCheckoutBlock();
                setCompanyLabel();

                // By activating the control of the Fiscal Code only for the "Private" customer type, the value
                // of the fiscal code will be validated through a correspondence
                // between the Fiscal Code and the Name and Surname fields
                if (country &&
                    'IT' === country.value &&
                    taxCode &&
                    'on' === wc_el_inv_invoice.active_js_cf_check
                ) {
                    cfCheck();
                    taxCode.dispatchEvent(new Event('change'));
                }
            }

            /**
             * rebindBlockCheckoutAjaxChecks
             *
             * pop-block.js dispatches "pop_checkout_fields_ready" every time its
             * fields actually exist in the DOM (initial mount, or after the
             * conditionally-visible set changes). The block checkout's VIES and
             * CF AJAX checks used to rely on a single fixed-delay attempt after
             * "load" (see loadEvent()/initializedScripts() below), which silently
             * never bound if the fields weren't mounted yet at that moment. This
             * re-runs just those two checks - not the full initializedScripts(),
             * to avoid re-triggering unrelated one-time setup like initSelect2().
             */
            function rebindBlockCheckoutAjaxChecks()
            {
                if (!wcBlockCheckout) {
                    return;
                }

                var country = getBlockAddressField('country');
                var taxCode = document.getElementById('billing_tax_code');

                // VIES check is available on every plan (Fase 5), same as above.
                viesCheckCheckoutBlock();

                if (country &&
                    'IT' === country.value &&
                    taxCode &&
                    'on' === wc_el_inv_invoice.active_js_cf_check
                ) {
                    cfCheck();
                }
            }

            /**
             * loadEvent
             */
            function loadEvent(ev)
            {
                if (wcBlockCheckout) {
                    const interval = setInterval(() => {
                        // Run once: the interval is cleared even if the init throws.
                        try {
                            initializedScripts(ev)
                            // Set required fields
                            setRequired();
                        } finally {
                            clearInterval(interval);
                        }
                    }, 300);
                } else {
                    initializedScripts(ev);
                }
            }

            if (!wcBlockCheckout) {
                // Set required fields
                setRequired();
            }

            // Load listener. In the block checkout init() runs only once the fields are in the DOM, and pop-block.js
            // mounts them with createRoot (#471), which can finish after the page "load": then the listener would
            // never fire and the start state (fields hidden outside the EU, required fields) would never be set.
            if (wcBlockCheckout && 'complete' === document.readyState) {
                loadEvent(new Event('load'));
            } else {
                window.addEventListener('load', loadEvent);
            }

            // Classic checkout refresh: keep the tax code state of Peppol and KSeF shops (no effect elsewhere).
            if (!wcBlockCheckout) {
                $(document.body).on('updated_checkout', syncManagedTaxCode);
            }

            // Reliable signal from pop-block.js instead of the fixed-delay
            // guess above: fires every time the fields actually exist in the
            // DOM, including after the visible set changes (e.g. switching
            // customer type), so a fresh mount is never missed.
            if (wcBlockCheckout) {
                window.addEventListener('pop_checkout_fields_ready', rebindBlockCheckoutAjaxChecks);

                // init() runs once the fields are in the DOM, and the first
                // "pop_checkout_fields_ready" may already have been dispatched
                // by then: bind the checks now, the rebind is idempotent.
                rebindBlockCheckoutAjaxChecks();
            }
        }

        if (document.querySelector('.wc-block-checkout')) {
            document.addEventListener('DOMContentLoaded', () => {
                // Watch the DOM until .wc-block-checkout appears
                const observer = new MutationObserver(function (mutations, obs) {
                    if (document.querySelector('.pop-checkout-fields')) {
                        obs.disconnect();
                        init();
                    }
                });
                observer.observe(document.body, {childList: true, subtree: true});
            });
        } else {
            // classic checkout: run init immediately
            init();
        }

    }(jQuery, window.wc_el_inv_invoice)
);
