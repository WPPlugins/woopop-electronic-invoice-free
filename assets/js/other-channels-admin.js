/**
 * other-channels-admin.js
 *
 * Admin actions of the invoice channels a channel-vertical package may not ship (SdI via POP, KSeF, Zoho) and
 * the numeration lock of the Fatture in Cloud add-on. Loaded after admin.js, which shares its helpers through
 * window.wc_el_inv_admin_ui.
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
    function (wc_el_inv_admin) {
        document.addEventListener('DOMContentLoaded', function () {
            var ui = window.wc_el_inv_admin_ui;
            if (!ui) {
                return;
            }

            var parseAjaxJsonOrThrow = ui.parseAjaxJsonOrThrow;
            var handlePopApiOverquotaResponse = ui.handlePopApiOverquotaResponse;
            var getAjaxDataPayload = ui.getAjaxDataPayload;
            var getAjaxMessage = ui.getAjaxMessage;
            var getAjaxRawPayload = ui.getAjaxRawPayload;
            var showDialogAndMaybeReload = ui.showDialogAndMaybeReload;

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
                if (fields) {
                    fields.forEach(function (field) {
                        field.setAttribute('disabled', 'disabled');
                        field.setAttribute('readonly', 'readonly');
                    })
                }
            }

            disabledFieldsForFic();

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
                            action: 'createAndSendInvoice',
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
                    const documentType = apiAction.dataset.documentType || 'shop_order';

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
                            showDialogAndMaybeReload(message, null, data.success ? 'notify' : 'error');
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
                    const documentType = apiAction.dataset.documentType || 'shop_order';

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
                            showDialogAndMaybeReload(message, null, data.success ? 'preserve' : 'error');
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
             * KSeF via POP Actions - create
             */
            document.querySelectorAll('.ksef_pop_actions a.api-action.create').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.ksef_pop_actions').querySelector('a.api-action');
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
                            action: 'createAndSendKsefInvoice',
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
             * KSeF via POP Actions - state
             */
            document.querySelectorAll('.ksef_pop_actions a.api-action.state').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const apiAction = btn.closest('.ksef_pop_actions').querySelector('a.api-action');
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
                            action: 'ksefStateInvoice',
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
             * Zoho via POP Actions - create
             */
            document.querySelectorAll('.zoho_pop_actions a.api-action.create').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    if (this.hasAttribute('disabled') || this.classList.contains('disabled')) {
                        return;
                    }

                    const apiAction = btn.closest('.zoho_pop_actions').querySelector('a.api-action');
                    if (!apiAction) {
                        return;
                    }

                    const provider = apiAction.dataset.provider;
                    const id = apiAction.dataset.id;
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
                            action: 'createAndSendZohoInvoice',
                            nonce: wc_el_inv_admin.ajax_nonce,
                            method: 'ajax',
                            provider: provider,
                            id: id,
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
        });
    }(window.wc_el_inv_admin)
);
