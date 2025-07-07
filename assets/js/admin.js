/**
 * admin.js
 *
 * @since      ${SINCE}
 * @package    ${NAMESPACE}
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
    function (_, $, wc_el_inv_admin) {

        /**
         * createEditLink
         *
         * Edit Link
         *
         * @since 1.0.0
         *
         * @param id
         * @param appendTo
         * @param position
         */
        function createEditLink(id, appendTo, position)
        {
            var edit = document.createElement('a');
            edit.setAttribute('id', id);
            edit.setAttribute('href', 'javascript:;');
            edit.innerHTML = '<i class="dashicons dashicons-edit"></i>';
            appendTo.insertAdjacentElement(position, edit);
        }

        /**
         * Button Save
         *
         * @since 1.0.0
         *
         * @param id
         * @param appendTo
         * @param position
         */
        function createButtonSave(id, appendTo, position)
        {
            var button = document.createElement('button');
            button.setAttribute('id', id);
            button.setAttribute('name', id);
            button.setAttribute('class', 'button');
            button.innerText = wc_el_inv_admin.text_save;
            appendTo.insertAdjacentElement(position, button);
        }

        /**
         * createCloseLink
         *
         * Close Link
         *
         * @since 1.0.0
         *
         * @param id
         * @param appendTo
         * @param position
         */
        function createCloseLink(id, appendTo, position)
        {
            var close = document.createElement('a');
            close.setAttribute('id', id);
            close.setAttribute('href', 'javascript:;');
            close.innerHTML = '<i class="dashicons dashicons-no"></i>';
            appendTo.insertAdjacentElement('beforeend', close);
        }

        /**
         * editInvoiceNumber
         *
         * Edit and Save invoice next number
         *
         * @since 1.0.0
         */
        function editInvoiceNumber()
        {
            var input = document.getElementById('wc_el_inv-settings-number_next_invoice');
            if (!input) {
                return;
            }

            if ('' !== input.value) {
                input.setAttribute('disabled', 'disabled');
            }

            createEditLink('edit_invoice_next_number', input, 'afterend');
            var edit = document.getElementById('edit_invoice_next_number');

            // Edit.
            edit.addEventListener('click', function () {
                if (edit.hasAttribute('readonly')) {
                    return;
                }
                // Hide edit
                edit.style.display = 'none';
                input.removeAttribute('disabled');
                createButtonSave('save_invoice_next_number', input, 'afterend');
            });
        }

        /**
         * editReceiptNumber
         *
         * Edit and Save receipt next number
         *
         * @since 1.0.0
         */
        function editReceiptNumber()
        {
            var input = document.getElementById('wc_el_inv-settings-number_next_receipt');
            if (!input) {
                return;
            }

            if ('' !== input.value) {
                input.setAttribute('disabled', 'disabled');
            }

            createEditLink('edit_receipt_next_number', input, 'afterend');
            var edit = document.getElementById('edit_receipt_next_number');

            // Edit.
            edit.addEventListener('click', function () {
                if (edit.hasAttribute('readonly')) {
                    return;
                }
                // Hide edit
                edit.style.display = 'none';
                input.removeAttribute('disabled');
                createButtonSave('save_receipt_next_number', input, 'afterend');
            });
        }

        /**
         * editCreditNoteNumber
         *
         * Edit and Save credit note next number
         *
         * @since 1.0.0
         */
        function editCreditNoteNumber()
        {
            var input = document.getElementById('wc_el_inv-settings-number_next_credit_note');
            if (!input) {
                return;
            }

            if ('' !== input.value) {
                input.setAttribute('disabled', 'disabled');
            }

            createEditLink('edit_credit_note_next_number', input, 'afterend');
            var edit = document.getElementById('edit_credit_note_next_number');

            // Edit.
            edit.addEventListener('click', function () {
                if (edit.hasAttribute('readonly')) {
                    return;
                }
                // Hide edit
                edit.style.display = 'none';
                input.removeAttribute('disabled');
                createButtonSave('save_credit_note_next_number', input, 'afterend');
            });

            var input2 = document.getElementById('wc_el_inv-settings-number_next_credit_note_receipt');
            if (!input2) {
                return;
            }

            if ('' !== input2.value) {
                input2.setAttribute('disabled', 'disabled');
            }

            createEditLink('edit_credit_note_receipt_next_number', input2, 'afterend');
            var edit2 = document.getElementById('edit_credit_note_receipt_next_number');

            // Edit.
            edit2.addEventListener('click', function () {
                if (edit.hasAttribute('readonly')) {
                    return;
                }
                // Hide edit
                edit2.style.display = 'none';
                input2.removeAttribute('disabled');
                createButtonSave('save_credit_note_receipt_next_number', input2, 'afterend');
            });
        }

        /**
         * editOrderInvoiceNumber
         *
         * Edit order invoice number
         *
         * @since 1.0.0
         */
        function editOrderInvoiceNumber()
        {
            var inputs = document.querySelectorAll('.wc_el_inv-order_fields');
            if (0 === inputs.length) {
                return;
            }

            _.forEach(inputs, function (input) {
                if ('' !== input.value) {
                    input.setAttribute('disabled', 'disabled');
                }
            });

            var wrapTitle = document.querySelector('.wc_el_inv__general-order h3');
            var fields = document.querySelector('.wc_el_inv__general-order--hidden-fields');
            var textData = document.querySelector('.wc_el_inv__general-order--text-data');

            if (wrapTitle && fields && textData) {
                // Create edit action
                createEditLink('edit_invoice_next_number', wrapTitle, 'beforeend');
                var edit = document.getElementById('edit_invoice_next_number');
                // Create close action
                createCloseLink('close_invoice_next_number', wrapTitle, 'beforeend');
                var close = document.getElementById('close_invoice_next_number');

                // Close default hidden
                close.style.display = 'none';

                // Edit click event.
                edit.addEventListener('click', function () {
                    // Show fields and hide text data
                    fields.style.display = 'block';
                    textData.style.display = 'none';
                    // Hide edit
                    this.style.display = 'none';
                    // Show close
                    close.style.display = 'block';

                    _.forEach(inputs, function (input) {
                        input.removeAttribute('disabled');
                    });
                });

                // Close click event.
                close.addEventListener('click', function () {
                    // Show text data and hide fields
                    fields.style.display = 'none';
                    textData.style.display = 'block';

                    // Hide close
                    close.style.display = 'none';
                    edit.style.display = '';

                    _.forEach(inputs, function (input) {
                        input.setAttribute('disabled', 'disabled');
                    });

                });
            }
        }

        /**
         * editRefundInvoiceNumber
         *
         * Edit refund invoice number
         *
         * @since 1.0.0
         */
        function editRefundInvoiceNumber()
        {
            var refundLine = document.querySelectorAll('.wc_el_inv__refund-invoice[data-order_refund_id]');
            var inputs = document.querySelectorAll('.wc_el_inv-order_fields');
            if (0 === inputs.length) {
                return;
            }

            // Set disabled attr
            _.forEach(inputs, function (input) {
                if ('' !== input.value) {
                    input.setAttribute('disabled', 'disabled');
                }
            });

            // Refund line
            _.forEach(refundLine, function (item, index) {
                var wrapTitle = item.querySelector('.wc_el_inv__refund-invoice td h3');
                var fields = item.querySelector('.wc_el_inv__refund-invoice--hidden-fields');
                var textData = item.querySelector('.wc_el_inv__refund-invoice--text-data');

                if (wrapTitle && fields && textData) {
                    // Create edit action
                    createEditLink('edit_refund_invoice_next_number-' + index, wrapTitle, 'beforeend');
                    var edit = document.getElementById('edit_refund_invoice_next_number-' + index);
                    // Create close action
                    createCloseLink('close_refund_invoice_next_number-' + index, wrapTitle, 'beforeend');
                    var close = document.getElementById('close_refund_invoice_next_number-' + index);

                    // Close default hidden
                    close.style.display = 'none';

                    // Close click event.
                    close.addEventListener('click', function () {
                        // Show text data and hide fields
                        fields.style.display = 'none';
                        textData.style.display = 'block';

                        // Hide close
                        close.style.display = 'none';
                        edit.style.display = '';
                        _.forEach(inputs, function (input) {
                            input.setAttribute('disabled', 'disabled');
                        });

                    });

                    // Edit click event.
                    edit.addEventListener('click', function () {
                        // Show fields and hide text data
                        fields.style.display = 'block';
                        textData.style.display = 'none';
                        // Hide edit
                        this.style.display = 'none';
                        // Show close
                        close.style.display = 'block';

                        _.forEach(inputs, function (input) {
                            input.removeAttribute('disabled');
                        });
                    });
                }
            });

        }

        /**
         * filterByDate
         *
         * Filter by date
         *
         * @since ${SINCE}
         */
        function filterByDate()
        {
            var actions = [
                document.querySelector('.save-all'),
                document.querySelector('.save-all-csv')
            ];

            if ([] === actions) {
                return;
            }

            // Filter in admin table
            var filter = document.querySelector('.filter');
            if (filter) {
                var filterHref = filter.getAttribute('href');
                filter.addEventListener('click', function (evt) {
                    evt.preventDefault();
                    evt.stopImmediatePropagation();
                    var targetHref = setUrlForFilter(filterHref);
                    if (targetHref) {
                        window.location = targetHref;
                    }
                })
            }

            // Endpoint filer
            if (actions) {
                _.forEach(actions, function (item) {

                    if (!item) {
                        return;
                    }

                    item.addEventListener('click', function (evt) {
                        evt.preventDefault();
                        evt.stopImmediatePropagation();
                        var href = setUrlForFilter(evt.target.href);
                        window.open(href, '_blank');
                    })
                });
            }
        }

        /**
         * parseDate
         *
         * Parse Date
         * @param date
         * @returns {number}
         */
        function parseDate(date)
        {
            var dateSplit = date.split(/[^0-9]/);
            var DateString = dateSplit[0] + '-' +
                             dateSplit[1] + '-' +
                             dateSplit[2] + 'T' +
                             dateSplit[3] + ':' +
                             dateSplit[4] + ':' +
                             dateSplit[5] + '+0000';
            var dateObj = new Date(DateString.toString());

            return dateObj.getTime() / 1000;
        }

        /**
         * setUrlForFilter
         *
         * Set url for filter
         *
         * @since ${SINCE}
         *
         * @param baseHref
         * @returns {string|null}
         */
        function setUrlForFilter(baseHref)
        {
            var href;
            var valType = null;
            var valState = null;
            var valProvider = null;

            var dateIN = document.getElementById('date_in');
            var dateOUT = document.getElementById('date_out');
            var filterType = document.getElementById('filter_type');
            var filterState = document.getElementById('filter_state');
            var filterProvider = document.getElementById('filter_provider');

            if (filterType) {
                valType = filterType.options[filterType.selectedIndex].value;
            }

            if (filterState) {
                valState = filterState.options[filterState.selectedIndex].value;
            }

            if (filterProvider) {
                valProvider = filterProvider.options[filterProvider.selectedIndex].value;
            }

            // Add date params
            if (dateIN.value || dateOUT.value) {
                var IN = dateIN.value + 'T00:00:00';
                var OUT = dateOUT.value + 'T23:59:59';

                IN = IN.split(" - ").map(function (date) {
                    return parseDate(date);
                }).join(" - ");

                OUT = OUT.split(" - ").map(function (date) {
                    return parseDate(date);
                }).join(" - ");

                if (dateIN.value && '' === dateOUT.value) {
                    href = baseHref + '&date_in=' + IN;
                }

                if ('' === dateIN.value && dateOUT.value) {
                    href = baseHref + '&date_out=' + OUT
                }

                if (dateIN.value && dateOUT.value) {
                    href = baseHref + '&date_in=' + IN + '&date_out=' + OUT;
                }
            } else {
                href = baseHref;
            }

            // add type param
            if (valType) {
                href = href + '&filter_type=' + valType;
            }

            // add state param
            if (valState) {
                href = href + '&filter_state=' + valState;
            }

            // add state param
            if (valProvider) {
                href = href + '&filter_provider=' + valProvider;
            }

            // Current invoice in table
            var filtered = null;
            if (baseHref && baseHref.indexOf('filtered') > -1) {
                var vars = {};
                baseHref.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
                    vars[key] = value;
                });
                filtered = vars['filtered'];
                if ('no' === filtered) {
                    return baseHref;
                }
            }

            return href;
        }

        /**
         * bulkMarkActions
         *
         * Bulk Mark actions
         */
        function bulkMarkActions()
        {
            var actionBulk = document.getElementById('action_bulk');
            if (!actionBulk) {
                return;
            }

            actionBulk.addEventListener('change', function (evt) {
                var value = evt.target.value;
                var cbs = document.querySelectorAll('input[name="pop-invoice[]"]');
                var cbChecked = false;
                _.forEach(cbs, function (cb) {
                    if (true === cb.checked) {
                        cbChecked = cb.checked;
                    }
                });

                if (!cbChecked && '' !== value) {
                    alert(wc_el_inv_admin.bulk_invoice_cb);
                    return;
                }

                var confirm = false;
                if ('sent' === value) {
                    if (window.confirm(wc_el_inv_admin.invoice_sent_confirm)) {
                        confirm = true;
                    }
                } else if ('no_sent' === value) {
                    if (window.confirm(wc_el_inv_admin.invoice_undo_confirm)) {
                        confirm = true;
                    }
                }

                if (!confirm) {
                    return;
                }

                var form = document.getElementById("wp-list-table-invoice-form");
                if (form) {
                    var action = document.createElement("input");
                    action.setAttribute('type', 'hidden');
                    action.setAttribute('id', 'bulk-sent');
                    action.setAttribute('name', 'bulk-sent');
                    action.setAttribute('value', value);
                    form.appendChild(action);
                    form.submit();
                }
            });
        }

        /**
         * markInvoice
         *
         * Ajax mark invoice action
         */
        function markInvoice()
        {
            var triggers = document.querySelectorAll('.mark_trigger');
            if (!triggers) {
                return;
            }
            _.forEach(triggers, function (trigger) {

                trigger.addEventListener('click', function (evt) {
                    evt.preventDefault();
                    evt.stopImmediatePropagation();

                    var confirm = false;

                    if (this.classList.contains('mark_as_sent')) {
                        if (window.confirm(wc_el_inv_admin.invoice_sent_confirm)) {
                            confirm = true;
                        }
                    } else if (this.classList.contains('mark_undo')) {
                        if (window.confirm(wc_el_inv_admin.invoice_undo_confirm)) {
                            confirm = true;
                        }
                    }

                    if (!confirm) {
                        return;
                    }

                    $.ajax({
                        url: wc_el_inv_admin.ajax_url,
                        method: 'POST',
                        cache: false,
                        data: {
                            'action': 'markInvoice',
                            'action_url': this.href,
                            'nonce': wc_el_inv_admin.ajax_nonce
                        },
                        /**
                         * Before Send
                         */
                        beforeSend: function () {

                        }.bind(this),
                        /**
                         * Complete
                         */
                        complete: function (xhr, status) {
                            if ('dev' === wc_el_inv_admin.mode) {
                                // Stop running.
                                console.log(xhr, status)
                            }
                        }.bind(this),
                        /**
                         * Error
                         */
                        error: function (xhr, status, error) {
                            console.warn('markInvoice ' + error, status);
                        }.bind(this),
                        /**
                         * Success
                         */
                        success: function (response) {
                            console.log(response);
                            window.location.reload();
                        }.bind(this)
                    });

                })
            });
        }

        /**
         * refundItemControl
         *
         * Refund item control
         */
        function refundItemControl()
        {
            var buttonRefund = document.querySelector('#woocommerce-order-items .inside .refund-items');
            var marks = document.querySelectorAll('#order_refunds .actions .mark_trigger');

            if (!marks) {
                return
            }
            _.forEach(marks, function (mark) {
                if (mark.classList.contains('mark_as_sent')) {
                    if (buttonRefund) {
                        buttonRefund.setAttribute('disabled', true);
                        buttonRefund.innerText = wc_el_inv_admin.refund_item_disabled_text;
                    }
                }
            });

        }

        /**
         * invoiceItemControl
         *
         * invoice item control refund amount
         */
        function invoiceItemControl()
        {
            var refundAmount = document.querySelector('#woocommerce-order-items .inside input#refund_amount');
            var mark = document.querySelector('.wc_el_inv__general-order .actions .mark_trigger');

            if (!refundAmount || !mark) {
                return;
            }

            if (mark.classList.contains('mark_as_sent')) {
                refundAmount.setAttribute('readonly', true);
                refundAmount.insertAdjacentHTML(
                    'afterend',
                    '<p id="readonly-info">' + wc_el_inv_admin.refund_amount_read_only_info_text + '</p>'
                )
            }
        }

        /**
         * choiceType
         *
         * Choice type
         */
        function choiceType()
        {
            var docTypeInputs = document.querySelectorAll('.doc-type-input');
            if (!docTypeInputs) {
                return;
            }

            _.forEach(docTypeInputs, function (input) {
                input.addEventListener('change', function (evt) {
                    this.parentElement
                        .parentElement
                        .parentElement
                        .querySelectorAll('.choice_type--current')[0]
                        .setAttribute('value', this.value);
                })
            });

        }

        /**
         * endPointActions
         *
         * Set document type in query args
         */
        function endPointActions()
        {
            var actions = document.querySelectorAll('.action-endpoint');
            if (!actions) {
                return;
            }

            _.forEach(actions, function (action) {
                action.addEventListener('click', function (evt) {
                    evt.preventDefault();
                    evt.stopImmediatePropagation();

                    var type = this.parentElement.querySelector('.choice_type--current');
                    var href = this.href;
                    if (type) {
                        href = href + '&choice_type=' + type.value;
                    }
                    window.open(href);
                })
            });
        }

        /**
         * getUrlVars
         *
         * Get Url vars
         * @returns {{}}
         */
        function getUrlVars()
        {
            var vars = {};
            var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
                vars[key] = value;
            });
            return vars;
        }

        /**
         * getUrlParam
         *
         * Get url param
         * @param parameter
         * @param defaultvalue
         * @returns {*}
         */
        function getUrlParam(parameter, defaultvalue)
        {
            var urlparameter = defaultvalue;
            if (window.location.href.indexOf(parameter) > -1) {
                urlparameter = getUrlVars()[parameter];
            }
            return urlparameter;
        }

        /**
         * activeSubMenu
         *
         * Active sub menu item
         */
        function activeSubMenu()
        {
            var urlParam = getUrlParam('tab');

            var list = document.querySelectorAll('#toplevel_page_wc_el_inv-options-page ul.wp-submenu li a');
            if (list) {
                list.forEach(function (item) {
                    if (item.parentElement.classList.contains('wp-first-item')) {
                        item.parentElement.remove();
                    }
                    item.parentElement.classList.remove('current');
                    var href = item.getAttribute('href');
                    if (-1 !== href.indexOf(urlParam)) {
                        item.parentElement.classList.add('current');
                    }
                })
            }
        }

        /**
         * reverseChargeEdit
         *
         * Reverse charge quick edit
         */
        function reverseChargeEdit()
        {
            // Gift QuickEdit
            // we create a copy of the WP inline edit post function
            if (typeof inlineEditPost === "undefined") {
                return;
            }

            var wpInlineEdit = inlineEditPost.edit;
            // and then we overwrite the function with our own code

            inlineEditPost.edit = function (id) {
                // "call" the original WP edit function
                // we don't want to leave WordPress hanging
                wpInlineEdit.apply(this, arguments);

                // get the post ID
                var postID = 0;
                if ('object' === typeof (id)) {
                    postID = parseInt(this.getId(id));
                }

                if (postID > 0) {
                    // define the edit row
                    var editRow = $('#edit-' + postID);
                    var postRow = $('#post-' + postID);

                    // get the data
                    var reverseCharge = !!$('.column-reverse_charge > *', postRow).prop('checked');
                    $(':input[name="active_reverse_charge"]', editRow).prop('checked', reverseCharge);
                }
            };
        }

        /**
         * searchOrderByID
         */
        function searchOrderByID()
        {
            var searchInput = document.getElementById('wc_el_inv_order_search');
            var searchTrigger = document.querySelector('.wc_el_inv_order_search_trigger');
            if (searchInput && searchTrigger) {
                searchInput.addEventListener('change', function (evt) {
                    evt.preventDefault();
                    evt.stopImmediatePropagation();
                    if ('dev' === wc_el_inv_admin.mode) {
                        console.log('search:', searchInput.value);
                    }
                    if ('' !== searchInput.value) {
                        window.location = searchTrigger.href + "&order_search=" + searchInput.value;
                    } else {
                        window.location = searchTrigger.href + "&order_search";
                    }
                })
                searchTrigger.addEventListener('click', function (evt) {
                    evt.preventDefault();
                    evt.stopImmediatePropagation();
                    if ('dev' === wc_el_inv_admin.mode) {
                        console.log('search:', searchInput.value);
                    }
                    if ('' === searchInput.value) {
                        alert(wc_el_inv_admin.search_by_id);
                    } else {
                        window.location = searchTrigger.href + "&order_search=" + searchInput.value;
                    }
                })
            }
        }

        /**
         * advancedNav
         */
        function advancedNav()
        {
            var navLinks = document.querySelectorAll('.nav_section_advanced#wc_output_fields_nav ul li a');

            if (navLinks) {
                if ('free' === wc_el_inv_admin.user_level || 'growth' === wc_el_inv_admin.user_level) {
                    activeSection('automatic-sending');
                } else {
                    if (window.location.hash === '#reverse-charge' || !window.location.hash) {
                        activeSection('reverse-charge')
                    } else if (window.location.hash === '#import-export') {
                        activeSection('import-export')
                    } else if (window.location.hash === '#automatic-sending') {
                        activeSection('automatic-sending')
                    } else if (window.location.hash === '#webhook') {
                        activeSection('webhook')
                    }
                }

                navLinks.forEach(function (navLink) {
                    navLink.addEventListener('click', function (evt) {
                        navLinks.forEach(function (link) {
                            link.classList.remove('active')
                        });
                        navLink.classList.add('active');
                        var section = evt.target.hash.replace('#', '');
                        activeSection(section)

                    })
                })
            }

            function activeSection(section)
            {
                navLinks.forEach(function (navLink) {
                    if (navLink.getAttribute('href') === '#' + section) {
                        navLink.classList.add('active')
                    } else {
                        navLink.classList.remove('active')
                    }
                });

                var Import = document.querySelector('.wc_el_inv-form .form-table tr.import_collections');
                var Export = document.querySelector('.wc_el_inv-form .form-table tr.export_collections');
                var ReverseCharge = document.querySelector('.wc_el_inv-form .form-table tr.reverse_charge');
                var AutomaticSending = document.querySelector('.wc_el_inv-form .form-table tr.automatic_sending');
                var PopWebhook = document.querySelector('.wc_el_inv-form .form-table tr.pop_webhook');

                if ('reverse-charge' === section) {
                    if (Export) {
                        Export.style.display = 'none';
                    }
                    if (Import) {
                        Import.style.display = 'none';
                    }
                    if (ReverseCharge) {
                        ReverseCharge.style.display = 'table-row';
                    }
                    if (AutomaticSending) {
                        AutomaticSending.style.display = 'none';
                    }
                    if (PopWebhook) {
                        PopWebhook.style.display = 'none';
                    }
                }

                if ('import-export' === section) {
                    if (Export) {
                        Export.style.display = 'table-row';
                    }
                    if (Import) {
                        Import.style.display = 'table-row';
                    }
                    if (ReverseCharge) {
                        ReverseCharge.style.display = 'none';
                    }
                    if (AutomaticSending) {
                        AutomaticSending.style.display = 'none';
                    }
                    if (PopWebhook) {
                        PopWebhook.style.display = 'none';
                    }
                }

                if ('automatic-sending' === section) {
                    if (Export) {
                        Export.style.display = 'none';
                    }
                    if (Import) {
                        Import.style.display = 'none';
                    }
                    if (ReverseCharge) {
                        ReverseCharge.style.display = 'none';
                    }
                    if (AutomaticSending) {
                        AutomaticSending.style.display = 'table-row';
                    }
                    if (PopWebhook) {
                        PopWebhook.style.display = 'none';
                    }
                }

                if ('webhook' === section) {
                    if (Export) {
                        Export.style.display = 'none';
                    }
                    if (Import) {
                        Import.style.display = 'none';
                    }
                    if (ReverseCharge) {
                        ReverseCharge.style.display = 'none';
                    }
                    if (AutomaticSending) {
                        AutomaticSending.style.display = 'none';
                    }
                    if (PopWebhook) {
                        PopWebhook.style.display = 'table-row';
                    }
                }
            }
        }

        /**
         * rcNatureSelect
         */
        function rcNatureSelect()
        {
            var selects = document.querySelectorAll('.rc-nature-select');
            if (selects.length > 0) {
                selects.forEach(function (select) {
                    rcNatureSelectAction(select, false);
                    select.addEventListener('change', function (evt) {
                        rcNatureSelectAction(select, true);
                    });
                })
            }

            /**
             * rcNatureSelectAction
             * @param select
             * @param event
             */
            function rcNatureSelectAction(select, event)
            {
                var data = select.options[select.selectedIndex].text.split(" - ");
                var val = data.length === 2 ? data[0] : '';
                var text = data.length === 2 ? data[1] : '';
                var input = null;

                if ('N7' === val) {
                    text = "IVA assolta in altro stato UE (vendite a distanza ex art. 40 c. 3 e 4 e art. 41 c. 1 lett. b, DL 331/93; prestazione di servizi di telecomunicazioni, teleradiodiffusione ed elettronici ex art. 7-sexies lett. f, g, art. 74-sexies DPR 633/72)"
                }

                if ('wc_el_inv-ue_private_nature_code' === select.getAttribute('id')) {
                    input = document.getElementById('wc_el_inv-ue_private_normative_reference');
                    if (event) {
                        if ('Personalizzato' === text) {
                            input.setAttribute('value', '');
                            input.value = '';
                        } else {
                            input.setAttribute('value', text);
                            input.value = text;
                        }
                    }
                } else if ('wc_el_inv-ue_company_nature_code' === select.getAttribute('id')) {
                    input = document.getElementById('wc_el_inv-ue_company_normative_reference');
                    if (event) {
                        if ('Personalizzato' === text) {
                            input.setAttribute('value', '');
                            input.value = '';
                        } else {
                            input.setAttribute('value', text);
                            input.value = text;
                        }
                    }
                } else if ('wc_el_inv-ue_company_no_vies_nature_code' === select.getAttribute('id')) {
                    input = document.getElementById('wc_el_inv-ue_company_no_vies_normative_reference');
                    if (event) {
                        if ('Personalizzato' === text) {
                            input.setAttribute('value', '');
                            input.value = '';
                        } else {
                            input.setAttribute('value', text);
                            input.value = text;
                        }
                    }
                } else if ('wc_el_inv-extra_ue_private_nature_code' === select.getAttribute('id')) {
                    input = document.getElementById('wc_el_inv-extra_ue_private_normative_reference');
                    if (event) {
                        if ('Personalizzato' === text) {
                            input.setAttribute('value', '');
                            input.value = '';
                        } else {
                            input.setAttribute('value', text);
                            input.value = text;
                        }
                    }
                } else if ('wc_el_inv-extra_ue_company_nature_code' === select.getAttribute('id')) {
                    input = document.getElementById('wc_el_inv-extra_ue_company_normative_reference');
                    if (event) {
                        if ('Personalizzato' === text) {
                            input.setAttribute('value', '');
                            input.value = '';
                        } else {
                            input.setAttribute('value', text);
                            input.value = text;
                        }
                    }
                }

                if (input) {
                    var tr = input.closest('tr');
                    if ('Personalizzato' === text) {
                        tr.style.display = 'table-row';
                    } else {
                        tr.style.display = 'none';
                    }
                }

                if ('dev' === wc_el_inv_admin.mode) {
                    console.log('CODE:', val, 'REF:', text);
                }
            }
        }

        /**
         * showToastAndReload
         *
         * @param message
         * @param raw
         * @param notice
         * @param timeout
         */
        function showToastAndReload(message, raw, notice, timeout)
        {
            if (!timeout) {
                timeout = 4000;
            }

            if ('dev' === wc_el_inv_admin.mode) {
                console.log('message', message);
                console.log('raw', raw);
            }

            const toast = document.createElement('div');
            toast.className = 'toast ' + notice;

            let messageText = '';
            if ('error' === notice) {
                messageText += `<span class="close" title="close">X</span>`;
            }

            messageText += message

            let details = '';
            if (raw?.response?.data?.violations) {
                raw.response.data.violations.forEach(violation => {
                    details += `<hr><b>`;
                    details += `- ${wc_el_inv_admin.sdi_notice_path}: ${violation.propertyPath}\n`;
                    details += `</b>`;
                    details += `- ${wc_el_inv_admin.sdi_notice_content}: ${violation.propertyContent}\n`;
                    details += `- ${wc_el_inv_admin.sdi_notice_message}: ${violation.message}\n`;
                });
            } else if (raw?.detail?.detail) {
                details += `- ${raw.detail.detail}\n`;
            } else if (raw?.error) {
                details += `- ${raw.error}\n`;
            }

            if (details) {
                messageText += `<small>`;
                messageText += "\n" + wc_el_inv_admin.sdi_notice_details + ":\n"
                messageText += details;
                messageText += `</small>`;
            }

            toast.innerHTML = messageText.replace(/\n/g, '<br>');

            window.requestAnimationFrame(() => {
                document.body.appendChild(toast);
                toast.style.opacity = '1';

                if ('error' === notice) {
                    toast.querySelector('.close').addEventListener('click', function () {
                        toast.remove();
                        location.reload();
                    })
                } else {
                    setTimeout(() => {
                        toast.remove();
                        if ('success' === notice || 'notify' === notice) {
                            location.reload();
                        }
                    }, timeout);
                }
            });
        }

        document.addEventListener('scroll', function () {
            const header = document.querySelector('.wc_el_inv__header');
            if (header) {
                if (window.scrollY > 20) {
                    header.classList.add('is-scrolled');
                } else {
                    header.classList.remove('is-scrolled');
                }
            }
        });

        window.addEventListener('load', function () {

            // Invoice xml data
            var contentInv = $('#store_invoice-description');
            if (contentInv) {
                var titleInv = $(contentInv).prev();
                titleInv.addClass('store_invoice_title');
            }

            var contentInvT = $('#store_invoice_transmitter-description');
            if (contentInvT) {
                var titleInvT = $(contentInvT).prev();
                titleInvT.addClass('store_invoice_transmitter_title');
            }

            // Hide the info by clicking on the edit link
            $('a.edit_address').on('click', function (evt) {
                $('.order_data_column > p').addClass('hide');
            });

            /**
             * Disabled Fields For Fic
             */
            function disabledFieldsForFic()
            {
                var fields = document.querySelectorAll('.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .number_digits input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .reset_numerations input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .suffix_invoice input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .suffix_year input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .suffix_year_format input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .number_next_invoice input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .number_next_receipt input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .numeration_credit_note input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .number_next_credit_note input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .numeration_credit_note_receipt input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table .number_next_credit_note_receipt input,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table #edit_invoice_next_number,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table #edit_receipt_next_number,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table #edit_credit_note_next_number,\n' +
                                                       '.wc_el_inv-fic-addon.current-setting_section_numeration .form-table #edit_credit_note_receipt_next_number');

                console.log(fields);
                if (fields) {
                    fields.forEach(function (field) {
                        field.setAttribute('disabled', 'disabled');
                        field.setAttribute('readonly', 'readonly');
                    })
                }
            }

            activeSubMenu();
            editInvoiceNumber();
            editReceiptNumber();
            editCreditNoteNumber();
            editOrderInvoiceNumber();
            editRefundInvoiceNumber();
            filterByDate();
            refundItemControl();
            invoiceItemControl();
            searchOrderByID();
            bulkMarkActions();
            choiceType();
            endPointActions();
            reverseChargeEdit();
            advancedNav();
            disabledFieldsForFic();
            rcNatureSelect();

            // Remove refund ajax complete action
            $(document).ajaxComplete(function () {
                var refundAmount = document.querySelector('#woocommerce-order-items .inside input#refund_amount');
                var mark = document.querySelector('.wc_el_inv__general-order .actions .mark_trigger');

                if (!refundAmount || !mark) {
                    return;
                }

                if (!refundAmount.hasAttribute('readonly') && mark.classList.contains('mark_as_sent')) {
                    refundAmount.setAttribute('readonly', true);
                    refundAmount.insertAdjacentHTML(
                        'afterend',
                        '<p id="readonly-info">' + wc_el_inv_admin.refund_amount_read_only_info_text + '</p>'
                    )
                } else if (refundAmount.hasAttribute('readonly') && !mark.classList.contains('mark_as_sent')) {
                    refundAmount.removeAttribute('readonly');
                }
            });
        });

        // Disable clicks
        document.body.classList.add('disable-clicks');
        document.addEventListener('DOMContentLoaded', function () {
            markInvoice();
            document.body.classList.remove('disable-clicks');
        });

        /**
         * Invoice API scrips
         *
         * 1. Create invoice
         * 2. Notifications invoice
         */
        document.addEventListener('DOMContentLoaded', function () {
            /**
             * SDI via POP Actions - create
             */
            document.querySelectorAll('.sdi_pop_actions a.api-action.create').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.sdi_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
                    const uuid = apiAction.dataset.uuid;

                    let loader = document.getElementById('loading-overlay');
                    if (!loader) {
                        loader = document.createElement('span');
                        loader.id = 'loading-overlay';
                        document.body.appendChild(loader);
                    }
                    loader.classList.remove('hidden');
                    loader.classList.add('loading');

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'createAndSendInvoice',
                            method: 'ajax',
                            provider: provider,
                            id: id,
                            uuid: uuid
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            if ('dev' === wc_el_inv_admin.mode) {
                                console.log('Response:', data);
                            }
                            showToastAndReload(data.data.message, data.data.raw, data.success ? 'success' : 'error', 6000);
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showToastAndReload(error.message, null, 'error');
                        }).finally(() => {
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

            /**
             * SDI via POP Actions - notifications
             */
            document.querySelectorAll('.sdi_pop_actions a.api-action.notifications').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.sdi_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
                    const uuid = apiAction.dataset.uuid;

                    let loader = document.getElementById('loading-overlay');
                    if (!loader) {
                        loader = document.createElement('span');
                        loader.id = 'loading-overlay';
                        document.body.appendChild(loader);
                    }
                    loader.classList.remove('hidden');
                    loader.classList.add('loading');

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'notificationsInvoice',
                            method: 'ajax',
                            provider: provider,
                            id: id,
                            uuid: uuid
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            if ('dev' === wc_el_inv_admin.mode) {
                                console.log('Response:', data);
                            }
                            showToastAndReload(data.data.message, null, data.success ? 'notify' : 'error');
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showToastAndReload(error.message, null, 'error');
                        }).finally(() => {
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

            /**
             * SDI via POP Actions - preserve
             */
            document.querySelectorAll('.sdi_pop_actions a.api-action.preserve').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.sdi_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
                    const uuid = apiAction.dataset.uuid;

                    let loader = document.getElementById('loading-overlay');
                    if (!loader) {
                        loader = document.createElement('span');
                        loader.id = 'loading-overlay';
                        document.body.appendChild(loader);
                    }
                    loader.classList.remove('hidden');
                    loader.classList.add('loading');

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'preserveInvoice',
                            method: 'ajax',
                            provider: provider,
                            id: id,
                            uuid: uuid
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            if ('dev' === wc_el_inv_admin.mode) {
                                console.log('Response:', data);
                            }
                            showToastAndReload(data.data.message, null, data.success ? 'preserve' : 'error');
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showToastAndReload(error.message, null, 'error');
                        }).finally(() => {
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });
        });


        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.pop_to_webhook_actions a.api-action.send-webhook').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.pop_to_webhook_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;

                    let loader = document.getElementById('loading-overlay');
                    if (!loader) {
                        loader = document.createElement('span');
                        loader.id = 'loading-overlay';
                        document.body.appendChild(loader);
                    }
                    loader.classList.remove('hidden');
                    loader.classList.add('loading');

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'sendWebhook',
                            method: 'ajax',
                            provider: provider,
                            id: id,
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            if ('dev' === wc_el_inv_admin.mode) {
                                console.log('Response:', data);
                            }
                            showToastAndReload(data.data.message, data.data.raw, data.success ? 'success' : 'error', 6000);
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showToastAndReload(error.message, null, 'error');
                        }).finally(() => {
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

        });

    }(window._, window.jQuery, window.wc_el_inv_admin)
);
