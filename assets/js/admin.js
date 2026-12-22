/**
 * admin.js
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
            edit.innerHTML = '<svg class="pop-action-icon" viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.5 3.5a1.8 1.8 0 0 1 2.5 2.5L6 16l-3.5 1 1-3.5z"/><path d="M11.5 5.5l2.5 2.5"/></svg>';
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
            button.setAttribute('type', 'submit');
            button.setAttribute('class', 'button');
            button.innerText = wc_el_inv_admin.text_save;
            appendTo.insertAdjacentElement(position, button);
        }

        function createManualResetToggle(input, checkboxId)
        {
            if (!input || document.getElementById(checkboxId)) {
                return document.getElementById(checkboxId);
            }

            var wrap = document.createElement('div');
            wrap.setAttribute('id', checkboxId + '_wrap');
            wrap.style.marginTop = '10px';

            var label = document.createElement('label');
            label.setAttribute('for', checkboxId);
            label.style.display = 'inline-flex';
            label.style.alignItems = 'center';
            label.style.gap = '8px';

            var checkbox = document.createElement('input');
            checkbox.setAttribute('type', 'checkbox');
            checkbox.setAttribute('id', checkboxId);
            checkbox.setAttribute('name', 'wc_el_inv_options[' + checkboxId.replace('wc_el_inv-', 'wc_el_inv-settings-') + ']');
            checkbox.setAttribute('value', 'on');

            var text = document.createElement('span');
            text.innerText = wc_el_inv_admin.manual_reset_checkbox;

            label.appendChild(checkbox);
            label.appendChild(text);
            wrap.appendChild(label);

            var help = document.createElement('small');
            help.style.display = 'block';
            help.style.marginTop = '6px';
            help.innerText = wc_el_inv_admin.manual_reset_help;
            wrap.appendChild(help);

            input.insertAdjacentElement('afterend', wrap);

            return checkbox;
        }

        function attachManualResetConfirmation(button, input, checkbox)
        {
            if (!button || button.hasAttribute('data-manual-reset-bound')) {
                return;
            }

            button.setAttribute('data-manual-reset-bound', '1');
            button.addEventListener('click', function (event) {
                if ('1' === button.getAttribute('data-manual-reset-confirmed')) {
                    button.removeAttribute('data-manual-reset-confirmed');
                    return;
                }

                if (!checkbox || !checkbox.checked) {
                    return;
                }

                var nextValue = parseInt(input.value, 10);
                if (!nextValue || nextValue < 1) {
                    return;
                }

                event.preventDefault();
                confirmDialog(wc_el_inv_admin.manual_reset_confirm).then(function (confirmed) {
                    if (!confirmed) {
                        return;
                    }

                    var form = button.closest('form');
                    if (form) {
                        button.setAttribute('data-manual-reset-confirmed', '1');
                        if ('function' === typeof form.requestSubmit) {
                            form.requestSubmit(button);
                        } else {
                            form.submit();
                        }
                    }
                });
            });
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
            close.innerHTML = '<svg class="pop-action-icon" viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/></svg>';
            appendTo.insertAdjacentElement('beforeend', close);
        }

        function confirmDialog(message, options)
        {
            options = options || {};

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                return Promise.resolve(window.confirm(message));
            }

            return window.Swal.fire({
                title: options.title || '',
                text: message,
                icon: options.icon || 'warning',
                showCancelButton: true,
                confirmButtonText: options.confirmButtonText || 'OK',
                cancelButtonText: options.cancelButtonText || 'Cancel',
                reverseButtons: true,
            }).then(function (result) {
                return !!result.isConfirmed;
            });
        }

        function notifyDialog(message, options)
        {
            options = options || {};

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                window.alert(message);
                return Promise.resolve();
            }

            return window.Swal.fire({
                title: options.title || '',
                text: message,
                icon: options.icon || 'info',
                timer: options.timer || 2200,
                timerProgressBar: true,
                showConfirmButton: false,
            }).then(function () {
                return true;
            });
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
                var saveButton = document.getElementById('save_invoice_next_number');
                var resetCheckbox = createManualResetToggle(input, 'wc_el_inv-manual_reset_number_next_invoice');
                attachManualResetConfirmation(saveButton, input, resetCheckbox);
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
                var saveButton = document.getElementById('save_receipt_next_number');
                if (parseInt(input.value) > 0) {
                    var resetCheckbox = createManualResetToggle(input, 'wc_el_inv-manual_reset_number_next_receipt');
                    attachManualResetConfirmation(saveButton, input, resetCheckbox);
                }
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
                input.removeAttribute('readonly');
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
                if (edit2.hasAttribute('readonly')) {
                    return;
                }
                // Hide edit
                edit2.style.display = 'none';
                input2.removeAttribute('disabled');
                input2.removeAttribute('readonly');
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
         * saveBlobAsFile
         *
         * @param blob
         * @param fileName
         */
        function saveBlobAsFile(blob, fileName)
        {
            var url = window.URL.createObjectURL(blob);
            var link = document.createElement('a');
            link.href = url;
            link.download = fileName;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.setTimeout(function () {
                window.URL.revokeObjectURL(url);
            }, 1000);
        }

        /**
         * exportErrorNotice
         *
         * Show a server-side download error (optionally with a link to the existing file) in a dialog with the
         * same layout as the sending errors. Only text nodes: nothing of the answer is read as HTML.
         *
         * @param data
         */
        function exportErrorNotice(data)
        {
            var content = document.createElement('div');
            content.style.margin = '0';
            content.style.fontSize = '15px';
            content.style.lineHeight = '1.55';
            content.appendChild(document.createTextNode(data.message));

            if (data.file_url && /^https?:\/\//i.test(data.file_url)) {
                var link = document.createElement('a');
                link.setAttribute('href', data.file_url);
                link.setAttribute('target', '_blank');
                link.setAttribute('rel', 'noopener');
                link.textContent = data.link_label || data.file_url;
                content.appendChild(document.createTextNode(' '));
                content.appendChild(link);
            }

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                window.alert(data.message);
                return;
            }

            window.Swal.fire({
                title: '',
                html: content,
                icon: 'file_up_to_date' === data.code ? 'info' : 'error',
                confirmButtonText: 'OK',
            });
        }

        /**
         * exportErrorData
         *
         * The error carried by a JSON answer: the one of the download endpoint ({success: false, data: {message}})
         * or a bare string. Anything else is not an error this script knows how to show.
         *
         * @param body
         * @returns {object|null}
         */
        function exportErrorData(body)
        {
            if ('string' === typeof body && '' !== body) {
                return {message: body};
            }

            if (body && false === body.success && body.data && body.data.message) {
                return body.data;
            }

            return null;
        }

        /**
         * setDocumentLoader
         *
         * The loading overlay the plugin uses for the actions of the invoice channels.
         *
         * @param busy
         */
        function setDocumentLoader(busy)
        {
            var loader = document.getElementById('loading-overlay');
            if (!loader) {
                loader = document.createElement('span');
                loader.id = 'loading-overlay';
                document.body.appendChild(loader);
            }
            loader.classList.toggle('loading', busy);
            loader.classList.toggle('hidden', !busy);
        }

        /**
         * downloadDocument
         *
         * Download a file without leaving the page and without opening a tab: the loading overlay is shown, then
         * the file is saved or the error is shown in a dialog. Any other answer is opened from its own address.
         * The links that preview a document do not pass from here: they open their address in a new tab.
         *
         * @param link
         * @param href
         */
        function downloadDocument(link, href)
        {
            if (link.hasAttribute('data-pop-downloading')) {
                return;
            }

            if (!window.fetch || !window.URL || 'function' !== typeof window.URL.createObjectURL) {
                window.open(href);
                return;
            }

            function done()
            {
                link.removeAttribute('data-pop-downloading');
                setDocumentLoader(false);
            }

            function openAddress()
            {
                if (!window.open(href, '_blank')) {
                    window.location.href = href;
                }
            }

            link.setAttribute('data-pop-downloading', '1');
            setDocumentLoader(true);

            window.fetch(href, {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json, */*;q=0.5'},
            }).then(function (response) {
                var disposition = response.headers.get('Content-Disposition') || '';
                var type = (response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();

                if (response.ok && 0 === disposition.toLowerCase().indexOf('attachment')) {
                    var match = /filename="?([^";]+)"?/i.exec(disposition);

                    return response.blob().then(function (blob) {
                        saveBlobAsFile(blob, match ? match[1] : 'document');
                    });
                }

                if ('application/json' !== type) {
                    openAddress();
                    return null;
                }

                return response.json().then(function (body) {
                    var error = exportErrorData(body);

                    if (!error) {
                        throw new Error('unexpected response');
                    }

                    exportErrorNotice(error);
                });
            }).then(done, function () {
                done();
                openAddress();
            });
        }

        var csvDownloadRunning = false;

        /**
         * setCsvDownloadBusy
         *
         * Show the progress bar as busy and lock the button while the CSV is prepared.
         *
         * @param busy
         */
        function setCsvDownloadBusy(busy)
        {
            var container = document.getElementById('progress-container');
            var button = document.querySelector('.save-all-csv');

            csvDownloadRunning = busy;

            if (container) {
                container.classList.toggle('is-busy', busy);
            }

            if (button) {
                button.classList.toggle('disabled', busy);
                button.setAttribute('aria-disabled', busy ? 'true' : 'false');
            }
        }

        /**
         * downloadCsvOrders
         *
         * Download the orders CSV without leaving the page: a file response is saved,
         * a JSON error response is shown in a dialog. Any other outcome falls back to
         * opening the endpoint in a new tab.
         *
         * @param href
         */
        function downloadCsvOrders(href)
        {
            if (csvDownloadRunning) {
                return;
            }

            if (!window.fetch || !window.URL || 'function' !== typeof window.URL.createObjectURL) {
                window.open(href, '_blank');
                return;
            }

            setCsvDownloadBusy(true);

            window.fetch(href, {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json, text/csv;q=0.9, */*;q=0.5'},
            }).then(function (response) {
                var disposition = response.headers.get('Content-Disposition') || '';

                if (response.ok && -1 !== disposition.indexOf('attachment')) {
                    var match = /filename="?([^";]+)"?/i.exec(disposition);
                    var fileName = match ? match[1] : 'orders.csv';

                    return response.blob().then(function (blob) {
                        saveBlobAsFile(blob, fileName);
                    });
                }

                return response.json().then(function (body) {
                    if (!body || !body.data || !body.data.message) {
                        throw new Error('unexpected response');
                    }
                    setCsvDownloadBusy(false);
                    exportErrorNotice(body.data);
                });
            }).then(function () {
                setCsvDownloadBusy(false);
            }, function () {
                setCsvDownloadBusy(false);
                window.open(href, '_blank');
            });
        }

        /**
         * filterByDate
         *
         * Filter by date
         *
         */
        function filterByDate()
        {
            var actions = [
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
                        downloadCsvOrders(setUrlForFilter(item.href));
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
         *
         * @param baseHref
         * @returns {string|null}
         */
        function setUrlForFilter(baseHref)
        {
            var href;
            var valType = null;
            var valState = null;
            var valSent = null;
            var valProvider = null;

            var dateIN = document.getElementById('date_in');
            var dateOUT = document.getElementById('date_out');
            var filterType = document.getElementById('filter_type');
            var filterState = document.getElementById('filter_state');
            var filterSent = document.getElementById('filter_sent');
            var filterProvider = document.getElementById('filter_provider');

            if (filterType) {
                valType = filterType.options[filterType.selectedIndex].value;
            }

            if (filterState) {
                valState = filterState.options[filterState.selectedIndex].value;
            }

            if (filterSent) {
                valSent = filterSent.options[filterSent.selectedIndex].value;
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

            // add sent param
            if (valSent) {
                href = href + '&filter_sent=' + valSent;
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
                    notifyDialog(wc_el_inv_admin.bulk_invoice_cb, {icon: 'warning'});
                    return;
                }

                var confirmMessage = '';
                if ('sent' === value) {
                    confirmMessage = wc_el_inv_admin.invoice_sent_confirm;
                } else if ('no_sent' === value) {
                    confirmMessage = wc_el_inv_admin.invoice_undo_confirm;
                }

                if (!confirmMessage) {
                    return;
                }

                confirmDialog(confirmMessage).then(function (confirmed) {
                    if (!confirmed) {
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

                    var confirmMessage = '';

                    if (this.classList.contains('mark_as_sent')) {
                        confirmMessage = wc_el_inv_admin.invoice_sent_confirm;
                    } else if (this.classList.contains('mark_undo')) {
                        confirmMessage = wc_el_inv_admin.invoice_undo_confirm;
                    }

                    if (!confirmMessage) {
                        return;
                    }

                    confirmDialog(confirmMessage).then(function (confirmed) {
                        if (!confirmed) {
                            return;
                        }

                        $.ajax({
                            url: wc_el_inv_admin.ajax_url,
                            method: 'POST',
                            cache: false,
                            data: {
                                'action': 'markInvoice',
                                'action_url': trigger.href,
                                'nonce': wc_el_inv_admin.ajax_nonce
                            },
                            /**
                             * Before Send
                             */
                            beforeSend: function () {

                            },
                            /**
                             * Complete
                             */
                            complete: function (xhr, status) {
                            },
                            /**
                             * Error
                             */
                            error: function (xhr, status, error) {
                                console.warn('markInvoice ' + error, status);
                            },
                            /**
                             * Success
                             */
                            success: function (response) {
                                window.location.reload();
                            }
                        });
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
            // Delegated: WooCommerce prints the order items, and with them the links of the refunds, again.
            document.addEventListener('click', function (evt) {
                var link = evt.target && evt.target.closest ? evt.target.closest('.action-endpoint') : null;
                if (!link) {
                    return;
                }

                evt.preventDefault();
                evt.stopImmediatePropagation();

                // A disabled action has no document to open.
                if (link.hasAttribute('disabled')) {
                    return;
                }

                if (wc_el_inv_admin.missing_fiscal_data_now) {
                    showMissingFiscalDataDialog();
                    return;
                }

                var type = link.parentElement.querySelector('.choice_type--current');
                var href = link.href;
                if (type) {
                    href = href + '&choice_type=' + type.value;
                }
                // A download stays on this page; a preview opens in a new tab, with its error if there is one.
                if (link.classList.contains('action-download')) {
                    downloadDocument(link, href);
                } else {
                    window.open(href);
                }
            });
        }

        /**
         * confirmPopDisconnect
         *
         * Ask for confirmation before following the "Disconnect from POP" link,
         * since it is a destructive GET action with no other safeguard.
         */
        function confirmPopDisconnect()
        {
            var link = document.getElementById('button_pop_cloud_disconnect');
            if (!link) {
                return;
            }

            link.addEventListener('click', function (evt) {
                evt.preventDefault();
                evt.stopImmediatePropagation();

                confirmDialog(wc_el_inv_admin.pop_disconnect_confirm, {icon: 'warning'}).then(function (confirmed) {
                    if (confirmed) {
                        window.location.href = link.href;
                    }
                });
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
                function runSearch(evt) {
                    var url = new URL(window.location.href);
                    var filterProvider = document.getElementById('filter_provider');
                    var searchValue = searchInput.value.trim();

                    evt.preventDefault();
                    evt.stopImmediatePropagation();

                    if ('' !== searchValue) {
                        url.searchParams.set('order_search', searchValue);
                    } else {
                        url.searchParams.delete('order_search');
                    }

                    if (filterProvider && filterProvider.value) {
                        url.searchParams.set('filter_provider', filterProvider.value);
                    }

                    window.location = url.toString();
                }

                searchInput.addEventListener('change', runSearch);
                searchTrigger.addEventListener('click', function (evt) {
                    if ('' === searchInput.value.trim()) {
                        evt.preventDefault();
                        evt.stopImmediatePropagation();
                        notifyDialog(wc_el_inv_admin.search_by_id, {icon: 'warning'});
                        return;
                    }

                    runSearch(evt);
                });
            }
        }

        /**
         * advancedNav
         */
        function advancedNav()
        {
            var navLinks = document.querySelectorAll('.nav_section_advanced#wc_output_fields_nav ul li a');

            if (navLinks) {
                if ('IT' !== wc_el_inv_admin.shop_country) {
                    activeSection('webhook');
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

            }
        }

        /**
         * showDialogAndMaybeReload
         *
         * @param message
         * @param raw
         * @param notice
         * @param timeout
         */
        function showDialogAndMaybeReload(message, raw, notice, timeout)
        {
            if (!timeout) {
                timeout = 4000;
            }

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                window.alert(message);
                if ('success' === notice || 'notify' === notice || 'error' === notice) {
                    setTimeout(function () {
                        location.reload();
                    }, 'error' === notice ? 0 : timeout);
                }
                return Promise.resolve(true);
            }

            let detailHtml = '';

            if (Array.isArray(raw?.readable_violations) && raw.readable_violations.length) {
                // Texts already prepared by the server: field name, value sent, reason and suggestion.
                raw.readable_violations.forEach(function (item) {
                    detailHtml += '<hr><strong>' + _.escape(item.field || '') + '</strong><br>';
                    detailHtml += _.escape('- ' + wc_el_inv_admin.sdi_notice_value + ': ' + (item.value || ''));
                    if (item.reason) {
                        detailHtml += '<br>' + _.escape('- ' + wc_el_inv_admin.sdi_notice_reason + ': ' + item.reason);
                    }
                    if (item.hint) {
                        detailHtml += '<br>' + _.escape('- ' + wc_el_inv_admin.sdi_notice_hint + ': ' + item.hint);
                    }
                });
            } else if (raw?.response?.data?.violations) {
                raw.response.data.violations.forEach(function (violation) {
                    detailHtml += '<hr><strong>';
                    detailHtml += _.escape('- ' + wc_el_inv_admin.sdi_notice_path + ': ' + (violation.propertyPath || ''));
                    detailHtml += '</strong><br>';
                    detailHtml += _.escape('- ' + wc_el_inv_admin.sdi_notice_content + ': ' + (violation.propertyContent || ''));
                    detailHtml += '<br>';
                    detailHtml += _.escape('- ' + wc_el_inv_admin.sdi_notice_message + ': ' + (violation.message || ''));
                });
            } else if (raw?.detail?.detail) {
                detailHtml += _.escape('- ' + raw.detail.detail);
            } else if (raw?.error) {
                detailHtml += _.escape('- ' + raw.error);
            }

            let html = '<div style="margin:0;font-size:15px;line-height:1.55;">' + _.escape(message || '') + '</div>';
            if (detailHtml) {
                html += '<div style="margin:14px 0 0 0;font-size:13px;line-height:1.5;opacity:0.9;">';
                html += '<strong>' + _.escape(wc_el_inv_admin.sdi_notice_details + ':') + '</strong><br>';
                html += detailHtml;
                html += '</div>';
            }

            const iconMap = {
                success: 'success',
                notify: 'info',
                preserve: 'info',
                error: 'error'
            };
            const shouldReload = 'success' === notice || 'notify' === notice || 'error' === notice;
            const autoClose = 'error' !== notice;

            return window.Swal.fire({
                title: '',
                html: html,
                icon: iconMap[notice] || 'info',
                timer: autoClose ? timeout : undefined,
                timerProgressBar: autoClose,
                showConfirmButton: !autoClose,
                confirmButtonText: 'OK',
                allowOutsideClick: autoClose,
                allowEscapeKey: true,
            }).then(function () {
                if (shouldReload) {
                    location.reload();
                }

                return true;
            });
        }

        /**
         * Parse AJAX response with non-JSON fallback.
         *
         * @param response
         * @returns {Promise<object>}
         */
        function parseAjaxJsonOrThrow(response)
        {
            return response.text().then(function (text) {
                var parsed = null;

                if (text && text.trim() !== '') {
                    try {
                        parsed = JSON.parse(text);
                    } catch (e) {
                        parsed = null;
                    }
                }

                if (!parsed || 'object' !== typeof parsed) {
                    var extractedOverquota = extractPopApiOverquotaPayload(text);
                    if (extractedOverquota) {
                        return extractedOverquota;
                    }

                    var fallbackMessage = text && text.trim() !== ''
                                          ? extractAjaxErrorMessage(text)
                                          : 'Unexpected response from server';
                    var err = new Error(fallbackMessage);
                    err.status = response.status;
                    err.raw = text;
                    throw err;
                }

                return parsed;
            });
        }

        function extractAjaxErrorMessage(raw)
        {
            if ('string' !== typeof raw || '' === raw.trim()) {
                return 'Unexpected response from server';
            }

            var errorMessageMatch = raw.match(/\[\s*error_message\s*\]\s*=>\s*(.+)/i);
            if (errorMessageMatch && errorMessageMatch[1]) {
                return errorMessageMatch[1].trim();
            }

            var jsonStringMatch = raw.match(/\[\s*xml_string\s*\]\s*=>\s*([\s\S]*?)\n\s*\[\s*errors\s*\]\s*=>/i);
            if (jsonStringMatch && jsonStringMatch[1]) {
                var overquotaPayload = extractPopApiOverquotaPayload(jsonStringMatch[1].trim());
                if (overquotaPayload && overquotaPayload.message) {
                    return overquotaPayload.message;
                }
            }

            return raw.trim();
        }

        /**
         * Normalize data payload from WordPress JSON response.
         *
         * @param data
         * @returns {object}
         */
        function getAjaxDataPayload(data)
        {
            if (!data || 'object' !== typeof data) {
                return {};
            }
            if (data.data && 'object' === typeof data.data) {
                return data.data;
            }

            return {};
        }

        /**
         * Extract user-facing message from mixed AJAX response shapes.
         *
         * @param data
         * @param payload
         * @returns {string}
         */
        function getAjaxMessage(data, payload)
        {
            if (payload && 'string' === typeof payload.message && payload.message.trim() !== '') {
                return payload.message;
            }
            if (data && 'string' === typeof data.message && data.message.trim() !== '') {
                return data.message;
            }
            if (data && 'string' === typeof data.data && data.data.trim() !== '') {
                return data.data;
            }

            return 'Unexpected response from server';
        }

        /**
         * Extract raw payload details for dialog rendering.
         *
         * @param data
         * @param payload
         * @returns {*|null}
         */
        function getAjaxRawPayload(data, payload)
        {
            if (payload && payload.raw) {
                return payload.raw;
            }
            if (data && data.raw) {
                return data.raw;
            }

            return null;
        }

        function extractPopApiOverquotaPayload(data)
        {
            var parsed = data;

            if (!parsed || 'object' !== typeof parsed) {
                return null;
            }

            if (parsed.type === 'pop_api_overquota') {
                return parsed;
            }

            if (parsed.data && 'object' === typeof parsed.data && parsed.data.type === 'pop_api_overquota') {
                return parsed.data;
            }

            if (parsed.responseJSON && 'object' === typeof parsed.responseJSON) {
                return extractPopApiOverquotaPayload(parsed.responseJSON);
            }

            var restErrorPayload = normalizeRestStylePopApiOverquotaPayload(parsed);
            if (restErrorPayload) {
                return restErrorPayload;
            }

            return null;
        }

        function normalizeRestStylePopApiOverquotaPayload(parsed)
        {
            if (!parsed || 'object' !== typeof parsed || !parsed.errors || !parsed.error_data) {
                return null;
            }

            var errorCode = '';
            Object.keys(parsed.errors).some(function (candidateCode) {
                if (parsed.error_data[candidateCode] && 'object' === typeof parsed.error_data[candidateCode]) {
                    errorCode = candidateCode;
                    return true;
                }

                return false;
            });

            if (!errorCode) {
                return null;
            }

            var errorData = parsed.error_data[errorCode];
            var reasonCode = errorData.reason_code || '';
            var suggestedAction = errorData.suggested_action || '';
            var messageKey = reasonCode;
            if ('overquota_disabled' === reasonCode && 'settle_now' === suggestedAction) {
                messageKey = 'pending_billing_settlement_required';
            }
            var businessMessages = {
                quota_limit_reached: {
                    title: wc_el_inv_admin.overquota_title_quota_limit || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_quota_limit || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                overquota_disabled: {
                    title: wc_el_inv_admin.overquota_title_disabled || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_disabled || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                pending_billing_settlement_required: {
                    title: wc_el_inv_admin.overquota_title_settlement_required || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_settlement_required || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                overquota_cap_reached: {
                    title: wc_el_inv_admin.overquota_title_cap_reached || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_cap_reached || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                overquota_no_payment_method: {
                    title: wc_el_inv_admin.overquota_title_payment_required || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_payment_required || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                overquota_unpaid_older_than_30d: {
                    title: wc_el_inv_admin.overquota_title_unpaid || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_unpaid || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                },
                overquota_guardrail_unavailable: {
                    title: wc_el_inv_admin.overquota_title_guardrail || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                    message: wc_el_inv_admin.overquota_message_guardrail || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.'
                }
            };
            var ctaMap = {
                enable_overquota: {
                    label: wc_el_inv_admin.overquota_cta_open_pop || 'Open POP'
                },
                increase_cap: {
                    label: wc_el_inv_admin.overquota_cta_open_pop || 'Open POP'
                },
                update_payment_method: {
                    label: wc_el_inv_admin.overquota_cta_open_pop || 'Open POP'
                },
                settle_now: {
                    label: wc_el_inv_admin.overquota_cta_open_pop || 'Open POP'
                },
                open_billing: {
                    label: wc_el_inv_admin.overquota_cta_open_pop || 'Open POP'
                },
                retry_later: {
                    label: wc_el_inv_admin.overquota_cta_contact_support || 'Contact support'
                }
            };
            var firstMessage = '';
            if (Array.isArray(parsed.errors[errorCode]) && parsed.errors[errorCode].length) {
                firstMessage = parsed.errors[errorCode][0];
            }

            return {
                type: 'pop_api_overquota',
                status: errorData.status || 429,
                code: errorCode,
                reason_code: reasonCode,
                suggested_action: suggestedAction,
                retryable: 'overquota_guardrail_unavailable' === reasonCode || 'retry_later' === suggestedAction,
                title: (businessMessages[messageKey] && businessMessages[messageKey].title) || wc_el_inv_admin.overquota_title_default || 'POP API limit reached',
                message: (businessMessages[messageKey] && businessMessages[messageKey].message) || firstMessage || wc_el_inv_admin.overquota_message_default || 'The request could not be completed.',
                cta: {
                    label: (ctaMap[suggestedAction] && ctaMap[suggestedAction].label) || 'OK',
                    url: '',
                    step_label: wc_el_inv_admin.overquota_step_label || 'Next step',
                    breadcrumb: ''
                },
                details: errorData
            };
        }

        function showPopApiOverquotaDialog(payload)
        {
            var title = payload && payload.title ? payload.title : 'POP API limit reached';
            var message = payload && payload.message ? payload.message : 'The request could not be completed.';
            var cta = payload && payload.cta && 'object' === typeof payload.cta ? payload.cta : null;
            var confirmText = cta && cta.label ? cta.label : 'OK';
            var icon = payload && payload.retryable ? 'info' : 'warning';
            var stepLabel = cta && cta.step_label ? cta.step_label : 'Next step';
            var dialogHtml = '<div style="margin:0;font-size:15px;line-height:1.55;">' + _.escape(message) + '</div>';

            if (cta && cta.breadcrumb) {
                dialogHtml += '<div style="margin:14px 0 0 0;font-size:13px;line-height:1.45;opacity:0.8;">'
                              + '<strong>' + _.escape(stepLabel) + ':</strong><br>'
                              + _.escape(cta.breadcrumb)
                              + '</div>';
            }

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                window.alert(
                    title + "\n\n" + message +
                    (cta && cta.breadcrumb ? "\n\n" + stepLabel + ":\n" + cta.breadcrumb : '')
                );
                if (cta && cta.url) {
                    window.open(cta.url, '_blank', 'noopener,noreferrer');
                }
                return Promise.resolve(true);
            }

            return window.Swal.fire({
                title: title,
                html: dialogHtml,
                icon: icon,
                showCancelButton: !!(cta && cta.url),
                confirmButtonText: confirmText,
                cancelButtonText: 'Close',
                reverseButtons: true,
            }).then(function (result) {
                if (result.isConfirmed && cta && cta.url) {
                    window.open(cta.url, '_blank', 'noopener,noreferrer');
                }

                return true;
            });
        }

        function handlePopApiOverquotaResponse(data)
        {
            var payload = extractPopApiOverquotaPayload(data);
            if (!payload) {
                return false;
            }

            showPopApiOverquotaDialog(payload);

            return true;
        }

        window.wcElInvExtractPopApiOverquotaPayload = extractPopApiOverquotaPayload;
        window.wcElInvShowPopApiOverquotaDialog = showPopApiOverquotaDialog;
        window.wcElInvHandlePopApiOverquotaResponse = handlePopApiOverquotaResponse;

        /**
         * showMissingFiscalDataDialog
         *
         * Shown once, on the first admin page load after a document generation
         * attempt was blocked because the company's fiscal data (General tab)
         * is incomplete.
         *
         * @since 1.0.0
         */
        function showMissingFiscalDataDialog()
        {
            var title = wc_el_inv_admin.missing_fiscal_data_title || 'Complete your fiscal data';
            var message = wc_el_inv_admin.missing_fiscal_data_message || '';
            var cta = wc_el_inv_admin.missing_fiscal_data_cta || 'OK';
            var url = wc_el_inv_admin.general_tab_url || '';

            if (!window.Swal || 'function' !== typeof window.Swal.fire) {
                window.alert(title + "\n\n" + message);
                if (url) {
                    window.location.href = url;
                }
                return;
            }

            window.Swal.fire({
                title: title,
                text: message,
                icon: 'warning',
                showCancelButton: !!url,
                confirmButtonText: cta,
                cancelButtonText: 'Close',
                reverseButtons: true,
            }).then(function (result) {
                if (result.isConfirmed && url) {
                    window.location.href = url;
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (wc_el_inv_admin.show_missing_fiscal_data_dialog) {
                showMissingFiscalDataDialog();
            }
        });

        /**
         * Store VAT number format check, per company registration country.
         *
         * Mirrors the same per-country regex/format-example map used server-side
         * by the POP onboarding wizard, so the hint shown here matches what the
         * wizard would accept. Non-blocking: it only helps catch an accidental
         * typo, it never prevents saving.
         *
         * @since 1.0.0
         */
        var STORE_VAT_FORMAT_PATTERNS = {
            IT: /^([A-Z]{2})?[0-9]{11}$/i,
            SM: /^([A-Z]{2})?[0-9]{11}$/i,
            AT: /^([A-Z]{2})?U[0-9]{8}$/i,
            BE: /^([A-Z]{2})?[0-9]{9,10}$/i,
            BG: /^([A-Z]{2})?[0-9]{9,10}$/i,
            CY: /^([A-Z]{2})?[0-9]{8}L$/i,
            CZ: /^([A-Z]{2})?[0-9]{8,10}$/i,
            DE: /^([A-Z]{2})?[0-9]{9}$/i,
            DK: /^([A-Z]{2})?[0-9]{8}$/i,
            EE: /^([A-Z]{2})?[0-9]{9}$/i,
            ES: /^([A-Z]{2})?[A-Z0-9][0-9]{7}[A-Z0-9]$/i,
            FI: /^([A-Z]{2})?[0-9]{8}$/i,
            FR: /^([A-Z]{2})?[A-Z0-9]{2}[0-9]{9}$/i,
            GR: /^([A-Z]{2})?[0-9]{9}$/i,
            HR: /^([A-Z]{2})?[0-9]{11}$/i,
            HU: /^([A-Z]{2})?[0-9]{8}$/i,
            IE: /^([A-Z]{2})?[0-9][A-Z0-9][0-9]{5}[A-Z]{1,2}$/i,
            LT: /^([A-Z]{2})?([0-9]{9}|[0-9]{12})$/i,
            LU: /^([A-Z]{2})?[0-9]{8}$/i,
            LV: /^([A-Z]{2})?[0-9]{11}$/i,
            MT: /^([A-Z]{2})?[0-9]{8}$/i,
            NL: /^([A-Z]{2})?[0-9]{9}B[0-9]{2}$/i,
            PL: /^([A-Z]{2})?[0-9]{10}$/i,
            PT: /^([A-Z]{2})?[0-9]{9}$/i,
            RO: /^([A-Z]{2})?[0-9]{2,10}$/i,
            SE: /^([A-Z]{2})?[0-9]{12}$/i,
            SI: /^([A-Z]{2})?[0-9]{8}$/i,
            SK: /^([A-Z]{2})?[0-9]{10}$/i,
            GB: /^([A-Z]{2})?([0-9]{9}|[0-9]{12}|(GD|HA)[0-9]{3})$/i,
            CH: /^(CHE[- ]?)?[0-9]{3}[. ]?[0-9]{3}[. ]?[0-9]{3}( ?(MWST|TVA|IVA))?$/i,
            NO: /^(NO)?[0-9]{9}( ?MVA)?$/i,
            AE: /^([A-Z]{2})?[0-9]{15}$/i,
            SA: /^([A-Z]{2})?3[0-9]{14}$/i,
            BH: /^([A-Z]{2})?2[0-9]{14}$/i,
            OM: /^OM[0-9]{10}$/i
        };

        var STORE_VAT_FORMAT_EXAMPLES = {
            IT: 'IT01234567890',
            SM: 'SM01234567890',
            AT: 'ATU12345678',
            BE: 'BE0123456789',
            BG: 'BG123456789',
            CY: 'CY12345678L',
            CZ: 'CZ12345678',
            DE: 'DE123456789',
            DK: 'DK12345678',
            EE: 'EE123456789',
            ES: 'ESX1234567A',
            FI: 'FI12345678',
            FR: 'FR12345678901',
            GR: 'GR123456789',
            HR: 'HR12345678901',
            HU: 'HU12345678',
            IE: 'IE1234567A',
            LT: 'LT123456789',
            LU: 'LU12345678',
            LV: 'LV12345678901',
            MT: 'MT12345678',
            NL: 'NL123456789B01',
            PL: 'PL1234567890',
            PT: 'PT123456789',
            RO: 'RO1234567890',
            SE: 'SE123456789012',
            SI: 'SI12345678',
            SK: 'SK1234567890',
            GB: 'GB123456789',
            CH: 'CHE-123.456.789 MWST',
            NO: 'NO123456789MVA',
            AE: '123456789012345',
            SA: '300123456789003',
            BH: '200123456789012',
            OM: 'OM1100018164'
        };

        function validateStoreVatFormat()
        {
            var countryField = document.getElementById('wc_el_inv-general_store_country');
            var vatField = document.getElementById('wc_el_inv-general_store_vat_number');
            if (!countryField || !vatField) {
                return;
            }

            var hintId = 'wc_el_inv-general_store_vat_number-format_hint';
            var existingHint = document.getElementById(hintId);
            if (existingHint) {
                existingHint.remove();
            }
            vatField.classList.remove('field-verification');

            var country = (countryField.value || '').toUpperCase();
            var vat = (vatField.value || '').trim();
            var pattern = STORE_VAT_FORMAT_PATTERNS[country];

            if (!vat || !pattern || pattern.test(vat)) {
                return;
            }

            vatField.classList.add('field-verification');

            var example = STORE_VAT_FORMAT_EXAMPLES[country] || country;
            var message = (wc_el_inv_admin.vat_format_hint || '').replace('%s', example);

            var hint = document.createElement('small');
            hint.id = hintId;
            hint.style.display = 'block';
            hint.style.color = '#dc3232';
            hint.style.marginTop = '4px';
            hint.textContent = message;
            vatField.insertAdjacentElement('afterend', hint);
        }

        document.addEventListener('DOMContentLoaded', function () {
            var countryField = document.getElementById('wc_el_inv-general_store_country');
            var vatField = document.getElementById('wc_el_inv-general_store_vat_number');
            if (countryField && vatField) {
                countryField.addEventListener('change', validateStoreVatFormat);
                vatField.addEventListener('blur', validateStoreVatFormat);
                vatField.addEventListener('input', validateStoreVatFormat);
                validateStoreVatFormat();
            }
        });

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
            rcNatureSelect();
            confirmPopDisconnect();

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
         * 1. Create UBL(XML) invoice
         * 2. Peppol document state
         * The actions of the other invoice channels are in other-channels-admin.js.
         */
        document.addEventListener('DOMContentLoaded', function () {
            /**
             * PEPPOL via POP Actions - create
             */
            document.querySelectorAll('.peppol_pop_actions a.api-action.create').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.peppol_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
                    const uuid = apiAction.dataset.uuid;
                    const documentType = apiAction.dataset.documentType || 'shop_order';

                    this.setAttribute('disabled', 'disabled');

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
                            action: 'createAndSendUblInvoice',
                            nonce: wc_el_inv_admin.ajax_nonce,
                            method: 'ajax',
                            provider: provider,
                            id: id,
                            uuid: uuid,
                            document_type: documentType
                        })
                    })
                        .then(parseAjaxJsonOrThrow)
                        .then(data => {
                            if (handlePopApiOverquotaResponse(data)) {
                                return;
                            }
                            const payload = getAjaxDataPayload(data);
                            const message = getAjaxMessage(data, payload);
                            const raw = getAjaxRawPayload(data, payload);
                            showDialogAndMaybeReload(message, raw, data.success ? 'success' : 'error', 6000);
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showDialogAndMaybeReload(error.message, null, 'error');
                        }).finally(() => {
                        this.removeAttribute('disabled')
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

            /**
             * PEPPOL via POP Actions - state
             */
            document.querySelectorAll('.peppol_pop_actions a.api-action.state').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.peppol_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
                    const uuid = apiAction.dataset.uuid;
                    const type = apiAction.dataset.type || 'invoice';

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
                            action: 'stateInvoice',
                            nonce: wc_el_inv_admin.ajax_nonce,
                            method: 'ajax',
                            provider: provider,
                            id: id,
                            uuid: uuid,
                            type: type
                        })
                    })
                        .then(parseAjaxJsonOrThrow)
                        .then(data => {
                            if (handlePopApiOverquotaResponse(data)) {
                                return;
                            }
                            const payload = getAjaxDataPayload(data);
                            const message = getAjaxMessage(data, payload);
                            showDialogAndMaybeReload(message, null, data.success ? 'success' : 'notify');
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showDialogAndMaybeReload(error.message, null, 'error');
                        }).finally(() => {
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

            /**
             * Native timeout pending actions - confirm UUID
             */
            document.querySelectorAll('.sdi_pop_actions a.api-action.confirm-timeout-uuid, .peppol_pop_actions a.api-action.confirm-timeout-uuid, .ksef_pop_actions a.api-action.confirm-timeout-uuid').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const provider = btn.dataset.provider;
                    const id = btn.dataset.id;
                    const channel = btn.dataset.channel;
                    const documentType = btn.dataset.documentType || 'shop_order';
                    const wrapper = btn.closest('.sdi_pop_actions, .peppol_pop_actions, .ksef_pop_actions');
                    const uuidInput = wrapper ? wrapper.querySelector('.native-timeout-uuid-input') : null;
                    const uuid = uuidInput ? uuidInput.value.trim() : '';

                    if (!uuid) {
                        showDialogAndMaybeReload(wc_el_inv_admin.timeout_uuid_required, null, 'error');
                        return;
                    }

                    this.setAttribute('disabled', 'disabled');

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
                            action: 'confirmNativeSendWithUuid',
                            nonce: wc_el_inv_admin.ajax_nonce,
                            provider: provider,
                            id: id,
                            channel: channel,
                            document_type: documentType,
                            uuid: uuid
                        })
                    })
                        .then(parseAjaxJsonOrThrow)
                        .then(data => {
                            if (handlePopApiOverquotaResponse(data)) {
                                return;
                            }
                            const payload = getAjaxDataPayload(data);
                            const message = getAjaxMessage(data, payload);
                            const raw = getAjaxRawPayload(data, payload);
                            showDialogAndMaybeReload(message, raw, data.success ? 'success' : 'error', 6000);
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showDialogAndMaybeReload(error.message, null, 'error');
                        }).finally(() => {
                        this.removeAttribute('disabled');
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });

            /**
             * Native timeout pending actions - cancel timeout
             */
            document.querySelectorAll('.sdi_pop_actions a.api-action.cancel-timeout-pending, .peppol_pop_actions a.api-action.cancel-timeout-pending, .ksef_pop_actions a.api-action.cancel-timeout-pending, .zoho_pop_actions a.api-action.cancel-timeout-pending').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    confirmDialog(wc_el_inv_admin.timeout_cancel_confirm).then(function (confirmed) {
                        if (!confirmed) {
                            return;
                        }

                        const provider = btn.dataset.provider;
                        const id = btn.dataset.id;
                        const channel = btn.dataset.channel;
                        const documentType = btn.dataset.documentType || 'shop_order';

                        btn.setAttribute('disabled', 'disabled');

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
                                action: 'cancelNativeTimeoutPending',
                                nonce: wc_el_inv_admin.ajax_nonce,
                                provider: provider,
                                id: id,
                                channel: channel,
                                document_type: documentType
                            })
                        })
                            .then(parseAjaxJsonOrThrow)
                            .then(data => {
                                if (handlePopApiOverquotaResponse(data)) {
                                    return;
                                }
                                const payload = getAjaxDataPayload(data);
                                const message = getAjaxMessage(data, payload);
                                const raw = getAjaxRawPayload(data, payload);
                                showDialogAndMaybeReload(message, raw, data.success ? 'success' : 'error', 6000);
                            })
                            .catch(error => {
                                console.error('AJAX error:', error);
                                showDialogAndMaybeReload(error.message, null, 'error');
                            }).finally(() => {
                            btn.removeAttribute('disabled');
                            loader.classList.remove('loading');
                            loader.classList.add('hidden');
                        });
                    });
                });
            });

        });

        /**
         * Webhook
         */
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

                    this.setAttribute('disabled', 'disabled');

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
                            nonce: wc_el_inv_admin.ajax_nonce,
                            method: 'ajax',
                            provider: provider,
                            id: id,
                        })
                    })
                        .then(parseAjaxJsonOrThrow)
                        .then(data => {
                            if (handlePopApiOverquotaResponse(data)) {
                                return;
                            }
                            const payload = getAjaxDataPayload(data);
                            const message = getAjaxMessage(data, payload);
                            const raw = getAjaxRawPayload(data, payload);
                            showDialogAndMaybeReload(message, raw, data.success ? 'success' : 'error', 6000);
                        })
                        .catch(error => {
                            console.error('AJAX error:', error);
                            showDialogAndMaybeReload(error.message, null, 'error');
                        }).finally(() => {
                        this.removeAttribute('disabled');
                        loader.classList.remove('loading');
                        loader.classList.add('hidden');
                    });
                });
            });
        });

        /**
         * Ajax Download
         *
         * - saveDownloadState
         * - getDownloadState
         * - clearDownloadState
         * - processBatch
         */
        const batchSize = 5;
        let currentOffset = 0;
        let totalFiles = wc_el_inv_admin.count_filtered;

        function saveDownloadState(offset)
        {
            localStorage.setItem('downloadOffset', offset);
            localStorage.setItem('downloadStarted', '1');
        }

        function getDownloadState()
        {
            return {
                offset: parseInt(localStorage.getItem('downloadOffset') || '0'),
                started: localStorage.getItem('downloadStarted') === '1'
            };
        }

        function clearDownloadState()
        {
            localStorage.removeItem('downloadOffset');
            localStorage.removeItem('downloadStarted');
        }

        // Replace %1$s, %2$s... in a translated string.
        function formatText(text, values)
        {
            return String(text || '').replace(/%(\d+)\$s/g, function (match, index) {
                const value = values[parseInt(index, 10) - 1];
                return undefined === value ? match : String(value);
            });
        }

        // The text of the confirmation: how many documents and the filters the list was built with (the values the
        // page was rendered with, not a date typed and not applied yet).
        function bulkXmlConfirmText()
        {
            const filters = [];
            const dateIn = document.getElementById('date_in');
            const dateOut = document.getElementById('date_out');
            if (dateIn && dateOut && dateIn.defaultValue && dateOut.defaultValue) {
                filters.push(formatText(wc_el_inv_admin.bulk_xml_confirm_period, [dateIn.defaultValue, dateOut.defaultValue]));
            }
            ['filter_type', 'filter_state', 'filter_sent', 'filter_provider'].forEach(function (id) {
                const select = document.getElementById(id);
                if (!select) {
                    return;
                }
                const applied = Array.prototype.find.call(select.options, function (option) {
                    return option.defaultSelected;
                });
                if (applied && '' !== applied.value && 'all' !== applied.value) {
                    filters.push(applied.text.trim());
                }
            });

            return formatText(wc_el_inv_admin.bulk_xml_confirm_text, [totalFiles, filters.join(', ')]);
        }

        function enableXmlDownloadButton()
        {
            $('#start-download-btn').removeClass('disabled');
        }

        function processBatch()
        {
            if (currentOffset >= totalFiles) {
                clearDownloadState();
                enableXmlDownloadButton();
                return;
            }

            $.ajax({
                url: wc_el_inv_admin.ajax_url,
                method: 'POST',
                data: {
                    action: 'processFileBatch',
                    nonce: wc_el_inv_admin.ajax_nonce,
                    offset: currentOffset,
                    limit: batchSize,
                },
                success: function (response) {
                    if (response.success) {
                        if (response.data.total) {
                            totalFiles = response.data.total;
                        }

                        currentOffset += batchSize;
                        if (currentOffset > totalFiles) {
                            currentOffset = totalFiles;
                        }

                        saveDownloadState(currentOffset);

                        $('.pop-progress span').remove();

                        let percent = Math.min((currentOffset / totalFiles) * 100, 100);
                        $('#progress-bar').css('width', percent + '%').text(Math.round(percent) + '%');

                        if (!response.data.done) {
                            processBatch();
                        } else {
                            clearDownloadState();
                            enableXmlDownloadButton();
                            $('#progress-bar').css('width', '100%').text('100%');
                            window.location.href = response.data.zip_url;
                        }
                    } else {
                        clearDownloadState();
                        enableXmlDownloadButton();
                        notifyDialog("Errore: " + response.data.message, {icon: 'error', timer: 2600});
                    }
                },
                error: function () {
                    enableXmlDownloadButton();
                }
            });
        }

        $(document).ready(function () {
            const state = getDownloadState();

            if (state.started) {
                currentOffset = state.offset;
                processBatch();
            }

            $('#start-download-btn').on('click', function (evt) {
                const button = $(this);
                evt.preventDefault();
                evt.stopImmediatePropagation();
                if (button.hasClass('disabled')) {
                    return;
                }

                // The documents with no saved XML file are generated now: ask first. Cancel
                // does nothing.
                confirmDialog(bulkXmlConfirmText(), {
                    title: wc_el_inv_admin.bulk_xml_confirm_title,
                    confirmButtonText: wc_el_inv_admin.bulk_xml_confirm_button,
                    cancelButtonText: wc_el_inv_admin.bulk_xml_confirm_cancel,
                }).then(function (confirmed) {
                    if (!confirmed) {
                        return;
                    }

                    button.addClass('disabled');
                    $('.pop-progress span').text(wc_el_inv_admin.start_download);

                    currentOffset = 0;
                    saveDownloadState(currentOffset);
                    $('#progress-bar').css('width', '0%');
                    processBatch();
                });
            });
        });

        /**
         * Change api key
         */
        let triggerChange = document.getElementById('change_api_key');
        if (triggerChange) {
            triggerChange.addEventListener('click', () => {
                let inputKeyWrap = document.querySelector('.wc_el_inv-form table.form-table .license_key');
                if (!inputKeyWrap) {
                    return;
                }

                // Toggle classe 'hidden'
                let isHidden = inputKeyWrap.classList.contains('hidden');
                inputKeyWrap.classList.toggle('hidden');

                // Recupera l'input
                let input = inputKeyWrap.querySelector('td label[for="wc_el_inv-settings-license_key"] input[type="text"]');
                if (!input) {
                    return;
                }

                // Toggle readonly
                if (isHidden) {
                    input.removeAttribute('readonly');
                } else {
                    input.setAttribute('readonly', 'readonly');
                }

                // Aggiungi bottone se non esiste già
                if (!document.getElementById('save_license_key')) {
                    createButtonSave('save_license_key', input, 'afterend');
                }
            });
        }

        // Helpers shared with other-channels-admin.js, the script of the invoice channels a channel-vertical
        // package may not ship.
        window.wc_el_inv_admin_ui = {
            parseAjaxJsonOrThrow: parseAjaxJsonOrThrow,
            handlePopApiOverquotaResponse: handlePopApiOverquotaResponse,
            getAjaxDataPayload: getAjaxDataPayload,
            getAjaxMessage: getAjaxMessage,
            getAjaxRawPayload: getAjaxRawPayload,
            showDialogAndMaybeReload: showDialogAndMaybeReload
        };

    }(window._, window.jQuery, window.wc_el_inv_admin)
);
