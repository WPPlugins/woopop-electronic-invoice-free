(function ($) {
    'use strict';

    var cfg = window.wc_el_inv_wizard || {};
    var i18n = cfg.i18n || {};

    var root = document.getElementById('pop-native-wizard');
    if (!root) {
        return;
    }

    var STEP_ORDER = ['account', 'verify', 'details', 'channels', 'done'];

    var state = {
        email: '',
        onboardingToken: '',
        schema: null,
        resendTimer: null,
        consentsShown: false,
    };

    /**
     * translate
     * Minimal {placeholder} interpolation for the resend-cooldown string.
     */
    function translate(key, vars) {
        var text = i18n[key] || key;
        if (vars) {
            Object.keys(vars).forEach(function (name) {
                text = text.replace('{' + name + '}', vars[name]);
            });
        }
        return text;
    }

    function applyStaticText() {
        root.querySelectorAll('[data-i18n]').forEach(function (el) {
            el.textContent = translate(el.getAttribute('data-i18n'));
        });
    }

    // The sidebar (summary + contextual card) has nothing to show before the company
    // details step, and no longer matters once the account is being finalized -- keep it
    // for the two data-entry steps only, so the main column can center its own content
    // on the others instead of sitting oddly next to an empty aside.
    var SIDEBAR_STEPS = ['details', 'channels'];
    var sidebarEl = root.querySelector('.pop-native-wizard__sidebar');

    function showPanel(name) {
        root.querySelectorAll('.pop-native-wizard__panel').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-panel') !== name;
        });

        var activeIndex = STEP_ORDER.indexOf(name);
        root.querySelectorAll('.pop-native-wizard__step').forEach(function (step, index) {
            step.classList.toggle('is-active', index === activeIndex);
            step.classList.toggle('is-done', index < activeIndex);
        });

        if (sidebarEl) {
            sidebarEl.hidden = -1 === SIDEBAR_STEPS.indexOf(name);
        }
    }

    function setError(panel, message) {
        var el = root.querySelector('.pop-native-wizard__error[data-error="' + panel + '"]');
        if (!el) {
            return;
        }
        if (message) {
            el.textContent = message;
            el.hidden = false;
        } else {
            el.textContent = '';
            el.hidden = true;
        }
    }

    function setBusy(button, busy) {
        if (!button) {
            return;
        }
        button.disabled = !!busy;
    }

    /**
     * ajaxCall
     * @param {string} action wp_ajax_ action name (without the pop_native_wizard_ prefix handling)
     * @param {object} data
     * @returns {jQuery.jqXHR}
     */
    function ajaxCall(action, data) {
        return $.post(cfg.ajax_url, $.extend({
            action: action,
            security: cfg.nonce,
        }, data || {}));
    }

    function extractErrorMessage(xhr) {
        if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
            return xhr.responseJSON.data.message;
        }
        return translate('generic_error');
    }

    // --- Step 1: email -------------------------------------------------

    var emailInput = document.getElementById('pop-wizard-email');
    var requestOtpBtn = document.getElementById('pop-wizard-request-otp');

    function requestOtp() {
        var email = (emailInput.value || '').trim();
        setError('account', '');

        if (!email || -1 === email.indexOf('@')) {
            setError('account', translate('email_invalid'));
            emailInput.focus();
            return;
        }

        setBusy(requestOtpBtn, true);

        ajaxCall('pop_native_wizard_request_otp', {email: email, lang: cfg.lang})
            .done(function () {
                state.email = email;
                showPanel('verify');
                startResendCooldown(60);
                var otpInput = document.getElementById('pop-wizard-otp');
                if (otpInput) {
                    otpInput.value = '';
                    otpInput.focus();
                }
            })
            .fail(function (xhr) {
                setError('account', extractErrorMessage(xhr));
            })
            .always(function () {
                setBusy(requestOtpBtn, false);
            });
    }

    if (requestOtpBtn) {
        requestOtpBtn.addEventListener('click', requestOtp);
    }
    if (emailInput) {
        emailInput.addEventListener('keydown', function (evt) {
            if ('Enter' === evt.key) {
                evt.preventDefault();
                requestOtp();
            }
        });
    }

    // --- Step 2: verify --------------------------------------------------

    var otpInput = document.getElementById('pop-wizard-otp');
    var verifyBtn = document.getElementById('pop-wizard-verify-otp');
    var backBtn = document.getElementById('pop-wizard-back-to-account');
    var resendBtn = document.getElementById('pop-wizard-resend-otp');

    function verifyOtp() {
        var otp = (otpInput.value || '').trim();
        setError('verify', '');

        if (!otp) {
            setError('verify', translate('otp_invalid'));
            otpInput.focus();
            return;
        }

        setBusy(verifyBtn, true);

        ajaxCall('pop_native_wizard_verify_otp', {email: state.email, otp: otp})
            .done(function (response) {
                var data = (response && response.data) || {};
                state.onboardingToken = data.onboarding_token || '';

                if (!state.onboardingToken) {
                    setError('verify', translate('generic_error'));
                    return;
                }

                // An account whose details were already saved (an earlier attempt that was
                // left before the end, or a reconnection) still goes through the channels
                // step: the required consents live there and are asked every time.
                loadSchemaAndShowDetails(true);
            })
            .fail(function (xhr) {
                setError('verify', extractErrorMessage(xhr));
            })
            .always(function () {
                setBusy(verifyBtn, false);
            });
    }

    if (verifyBtn) {
        verifyBtn.addEventListener('click', verifyOtp);
    }
    if (otpInput) {
        otpInput.addEventListener('keydown', function (evt) {
            if ('Enter' === evt.key) {
                evt.preventDefault();
                verifyOtp();
            }
        });
    }
    if (backBtn) {
        backBtn.addEventListener('click', function () {
            setError('verify', '');
            showPanel('account');
        });
    }

    function startResendCooldown(seconds) {
        if (state.resendTimer) {
            clearInterval(state.resendTimer);
        }
        if (!resendBtn) {
            return;
        }

        var remaining = seconds;
        resendBtn.disabled = true;
        resendBtn.textContent = translate('resend_wait', {seconds: remaining});

        state.resendTimer = setInterval(function () {
            remaining -= 1;
            if (remaining <= 0) {
                clearInterval(state.resendTimer);
                resendBtn.disabled = false;
                resendBtn.textContent = translate('resend_code');
                return;
            }
            resendBtn.textContent = translate('resend_wait', {seconds: remaining});
        }, 1000);
    }

    if (resendBtn) {
        resendBtn.addEventListener('click', function () {
            if (resendBtn.disabled) {
                return;
            }
            setError('verify', '');
            ajaxCall('pop_native_wizard_request_otp', {email: state.email, lang: cfg.lang})
                .done(function () {
                    startResendCooldown(60);
                })
                .fail(function (xhr) {
                    setError('verify', extractErrorMessage(xhr));
                });
        });
    }

    // --- Step 3: dynamic company details ----------------------------------

    var fieldsContainer = document.getElementById('pop-wizard-fields');
    var optionalFieldsContainer = document.getElementById('pop-wizard-optional-fields');
    var saveStepBtn = document.getElementById('pop-wizard-save-step');
    var detailsPanel = root.querySelector('[data-panel="details"]');

    // Optional fields the wizard offers in addition to whatever required_fields the
    // schema reports -- mirrors the external wizard's OPTIONAL_FIELDS set
    // (onboarding-wizard-schema-service.php), minus the ones already handled elsewhere
    // (de_document_corridor/no_vat belong to the channels step; general_store_email is
    // unused/commented out there too).
    var OPTIONAL_FIELD_KEYS = [
        'general_store_phone',
        'company_operate',
        'company_employees',
        'company_main_market',
    ];

    // REA (Italian business register) and SDI transmitter fields only make sense for
    // Italy/San Marino accounts; do not show them for any other country.
    var IT_SM_ONLY_OPTIONAL_FIELD_KEYS = [
        'province_business_register_office',
        'rea_registration_number',
        'liquidation_status',
        'general_store_vat_number_transmitter',
        'general_store_phone_transmitter',
        'general_store_email_transmitter',
    ];

    // Countries where a national tax ID cannot replace the VAT number, mirrors
    // schema.lookup.use_national_id.disallowed_countries (onboarding-wizard-schema-service.php).
    // Kept as a plain list here (not read live from the schema) so the "no VAT" checkbox
    // reacts immediately when the country select changes, the same way the tax regime
    // dropdown already does, instead of needing a fresh schema fetch.
    var NO_VAT_DISALLOWED_COUNTRIES = ['IT', 'SM', 'GB', 'PL'];

    // Field types this renderer knows how to build. Anything not listed here
    // (e.g. peppol/ksef-specific fields) falls back to a plain text input so the
    // wizard never gets stuck on a field it doesn't have a specific widget for.
    // A handler may return either an object (value => label, e.g. country codes)
    // or a plain array (each entry used as both value and label).
    var SELECT_FIELDS = {
        general_store_country: function () {
            return cfg.countries || {};
        },
        general_store_tax_regime: function (schema) {
            var country = (document.getElementById('pop-wizard-field-general_store_country') || {}).value;
            var regimes = schema && schema.lookup && schema.lookup.tax_regimes;
            return (regimes && regimes[country]) || {};
        },
        company_operate: function (schema) {
            return (schema && schema.lookup && schema.lookup.company_operate) || [];
        },
        company_employees: function (schema) {
            return (schema && schema.lookup && schema.lookup.company_employees) || [];
        },
        company_main_market: function (schema) {
            return (schema && schema.lookup && schema.lookup.company_main_market) || [];
        },
    };

    function fieldLabel(key) {
        if (cfg.field_labels && cfg.field_labels[key]) {
            return cfg.field_labels[key];
        }
        return key
            .replace(/^general_store_/, '')
            .replace(/_/g, ' ')
            .replace(/\b\w/g, function (c) {
                return c.toUpperCase();
            });
    }

    function buildFieldRow(key, schema, currentValue) {
        var wrap = document.createElement('div');
        wrap.className = 'pop-native-wizard__field';

        var label = document.createElement('label');
        label.className = 'pop-native-wizard__label';
        label.setAttribute('for', 'pop-wizard-field-' + key);
        label.textContent = fieldLabel(key);
        wrap.appendChild(label);

        var input;
        if (SELECT_FIELDS[key]) {
            input = document.createElement('select');
            var options = SELECT_FIELDS[key](schema);
            var placeholderOpt = document.createElement('option');
            placeholderOpt.value = '';
            placeholderOpt.textContent = translate('select_placeholder');
            input.appendChild(placeholderOpt);
            var optionEntries = Array.isArray(options)
                ? options.map(function (value) {
                    return [value, value];
                })
                : Object.keys(options).map(function (code) {
                    return [code, options[code]];
                });
            optionEntries.forEach(function (entry) {
                var opt = document.createElement('option');
                opt.value = entry[0];
                opt.textContent = entry[1];
                if (entry[0] === currentValue) {
                    opt.selected = true;
                }
                input.appendChild(opt);
            });

            if ('general_store_country' === key) {
                if (cfg.locked_country) {
                    // Channel-vertical build (e.g. Belgium/PEPPOL): the shop country is
                    // fixed and must not be editable here either, same as the General
                    // tab. The authoritative enforcement is server-side in
                    // Wizard::nativeWizardSaveStep(); this only keeps the UI honest.
                    input.value = cfg.locked_country;
                    input.disabled = true;
                } else {
                    input.addEventListener('change', function () {
                        // Re-render so the tax-regime dropdown (if present) picks up
                        // the country-specific option list.
                        var values = collectFieldValues();
                        renderFields(state.schema, values);
                        renderOptionalFields(state.schema, values);
                        renderSidebarContext(state.schema);
                        updateSummary();
                    });
                }
            }
        } else {
            input = document.createElement('input');
            input.type = 'text';
            input.autocomplete = 'off';
            input.value = currentValue || '';
        }

        input.className = 'pop-native-wizard__input';
        input.id = 'pop-wizard-field-' + key;
        input.setAttribute('data-field', key);
        wrap.appendChild(input);

        if (cfg.field_hints && cfg.field_hints[key]) {
            var hint = document.createElement('small');
            hint.className = 'pop-native-wizard__hint';
            hint.textContent = cfg.field_hints[key];
            wrap.appendChild(hint);
        }

        return wrap;
    }

    function buildFieldCheckboxRow(key, checked, labelText) {
        var wrap = document.createElement('div');
        wrap.className = 'pop-native-wizard__field pop-native-wizard__field--checkbox';

        var label = document.createElement('label');
        label.className = 'pop-native-wizard__checkbox-label';

        var input = document.createElement('input');
        input.type = 'checkbox';
        input.id = 'pop-wizard-field-' + key;
        input.setAttribute('data-field', key);
        input.checked = !!checked;

        label.appendChild(input);
        label.appendChild(document.createTextNode(' ' + labelText));
        wrap.appendChild(label);

        return {wrap: wrap, input: input};
    }

    function renderFields(schema, existingValues) {
        state.schema = schema;
        fieldsContainer.innerHTML = '';

        var requiredFields = (schema.required_fields || []).slice();
        var configurations = (existingValues || schema.configurations || {});

        // Tax regime only shows up in required_fields once a save attempt reveals it is
        // needed for the selected country (see the 422 error-recovery below) -- but if the
        // country is already known (e.g. pre-filled from local data, see
        // localConfigurationDefaults() PHP-side) and the schema's own lookup already has
        // regime options for it, show the field right away instead of waiting for a
        // pointless failed save first.
        var country = configurations.general_store_country;
        var regimeLookup = schema.lookup && schema.lookup.tax_regimes;
        if (country && regimeLookup && regimeLookup[country] && -1 === requiredFields.indexOf('general_store_tax_regime')) {
            requiredFields.push('general_store_tax_regime');
        }

        requiredFields.forEach(function (key) {
            fieldsContainer.appendChild(buildFieldRow(key, schema, configurations[key]));

            if ('general_store_vat_number' === key && country && -1 === NO_VAT_DISALLOWED_COUNTRIES.indexOf(country)) {
                var noVatChecked = 'yes' === configurations.use_national_id || 1 === configurations.use_national_id;
                fieldsContainer.appendChild(
                    buildFieldCheckboxRow('use_national_id', noVatChecked, translate('no_vat_checkbox_label')).wrap
                );
            }
        });
    }

    function renderOptionalFields(schema, existingValues) {
        optionalFieldsContainer.innerHTML = '';

        var requiredFields = schema.required_fields || [];
        var configurations = (existingValues || schema.configurations || {});
        var country = configurations.general_store_country;
        var keys = OPTIONAL_FIELD_KEYS.slice();
        if ('IT' === country || 'SM' === country) {
            keys = keys.concat(IT_SM_ONLY_OPTIONAL_FIELD_KEYS);
        }

        keys
            .filter(function (key) {
                // Already shown as required for this country -- do not duplicate.
                return -1 === requiredFields.indexOf(key);
            })
            .forEach(function (key) {
                optionalFieldsContainer.appendChild(buildFieldRow(key, schema, configurations[key]));
            });
    }

    function collectFieldValues() {
        var values = {};
        detailsPanel.querySelectorAll('[data-field]').forEach(function (el) {
            var key = el.getAttribute('data-field');
            values[key] = 'checkbox' === el.type ? (el.checked ? 'yes' : '') : el.value;
        });
        return values;
    }

    // --- Sidebar: live summary + contextual channel card --------------------

    var summaryBox = document.getElementById('pop-wizard-summary');
    var summaryList = document.getElementById('pop-wizard-summary-list');
    var contextCard = document.getElementById('pop-wizard-context-card');
    var SIDEBAR_CONTEXTS = cfg.sidebar_context || {};
    var SUMMARY_EXCLUDED_FIELDS = ['pop_disclaimer', 'pop_newsletter'];

    function updateSummary() {
        if (!summaryBox || !summaryList) {
            return;
        }

        var items = [];

        function isHiddenWithin(el, container) {
            var node = el;
            while (node && node !== container) {
                if (node.hidden) {
                    return true;
                }
                node = node.parentElement;
            }
            return false;
        }

        function addFromContainer(container, dataAttr, labelsMap) {
            if (!container) {
                return;
            }
            container.querySelectorAll('[' + dataAttr + ']').forEach(function (el) {
                var key = el.getAttribute(dataAttr);
                // Only skip fields hidden by in-step toggle logic (e.g. SDI signature/
                // storage sub-options while SDI is unchecked), not fields that belong to
                // a different wizard step -- the whole panel being hidden must not wipe
                // that step's values from the running summary once the user moves on.
                if (-1 !== SUMMARY_EXCLUDED_FIELDS.indexOf(key) || isHiddenWithin(el, container)) {
                    return;
                }

                var label = (labelsMap && labelsMap[key]) || fieldLabel(key);
                var value = '';

                if ('checkbox' === el.type) {
                    if (!el.checked) {
                        return;
                    }
                    value = label;
                    label = '';
                } else if ('SELECT' === el.tagName) {
                    if (!el.value) {
                        return;
                    }
                    value = el.options[el.selectedIndex] ? el.options[el.selectedIndex].textContent : el.value;
                } else {
                    if (!el.value) {
                        return;
                    }
                    value = el.value;
                }

                items.push({label: label, value: value});
            });
        }

        addFromContainer(detailsPanel, 'data-field', cfg.field_labels);
        addFromContainer(channelsContainer, 'data-channel', cfg.channel_labels);
        addFromContainer(channelsContainer, 'data-channel-select', cfg.channel_labels);
        addFromContainer(channelsContainer, 'data-channel-field', cfg.channel_labels);

        summaryList.innerHTML = '';
        items.forEach(function (item) {
            var li = document.createElement('li');
            if (item.label) {
                var strong = document.createElement('strong');
                strong.textContent = item.label;
                li.appendChild(strong);
                li.appendChild(document.createTextNode(item.value));
            } else {
                li.textContent = item.value;
            }
            summaryList.appendChild(li);
        });

        summaryBox.hidden = 0 === items.length;
    }

    function getSidebarContextKey(schema) {
        // schema.wizard_variant/capabilities only reflect what is already saved
        // account-side, so a pre-filled (but not yet saved) or just-changed country
        // would otherwise keep showing a stale/generic card. IT/SM (SdI) and PL (KSeF)
        // are unambiguous regardless of country-list nuances, so resolve those directly
        // from the live country selection.
        var countryEl = document.getElementById('pop-wizard-field-general_store_country');
        var country = (countryEl && countryEl.value)
            || (schema.configurations && schema.configurations.general_store_country)
            || '';

        if ('IT' === country || 'SM' === country) {
            return 'sdi';
        }
        if ('PL' === country) {
            return 'ksef';
        }

        var capabilities = schema.capabilities || {};
        if (capabilities.supports_de_document_corridor) {
            return 'de';
        }
        if ('sdi' === schema.wizard_variant) {
            return 'sdi';
        }
        if ('ksef' === schema.wizard_variant) {
            return 'ksef';
        }
        if ('peppol' === schema.wizard_variant) {
            return 'peppol';
        }
        // The server hasn't confirmed PEPPOL eligibility yet (capabilities/wizard_variant
        // are stale until the first save) - fall back to the same UBL country list
        // Integrations::isUblCountry() uses server-side, so an unambiguously
        // PEPPOL-eligible country (e.g. Belgium) doesn't show the generic "no channel"
        // card while the wizard catches up. DE is excluded: its document-corridor
        // capability check above is the authoritative source for that country.
        var ublCountries = cfg.ubl_countries || [];
        if ('DE' !== country && -1 !== ublCountries.indexOf(country)) {
            return 'peppol';
        }
        return 'basic';
    }

    function renderSidebarContext(schema) {
        if (!contextCard || !schema) {
            return;
        }

        var ctx = SIDEBAR_CONTEXTS[getSidebarContextKey(schema)];
        if (!ctx || !ctx.title) {
            contextCard.hidden = true;
            return;
        }

        contextCard.innerHTML = '';

        var title = document.createElement('h4');
        title.textContent = ctx.title;
        contextCard.appendChild(title);

        if (ctx.intro) {
            var intro = document.createElement('p');
            intro.textContent = ctx.intro;
            contextCard.appendChild(intro);
        }

        if (ctx.steps && ctx.steps.length) {
            var ol = document.createElement('ol');
            ctx.steps.forEach(function (step) {
                var li = document.createElement('li');
                li.textContent = step;
                ol.appendChild(li);
            });
            contextCard.appendChild(ol);
        }

        [['note_label', 'note'], ['disclaimer_label', 'disclaimer']].forEach(function (pair) {
            if (!ctx[pair[1]]) {
                return;
            }
            var p = document.createElement('p');
            p.className = 'pop-native-wizard__sidebar-note';
            var strong = document.createElement('strong');
            strong.textContent = ctx[pair[0]] + ' ';
            p.appendChild(strong);
            p.appendChild(document.createTextNode(ctx[pair[1]]));
            contextCard.appendChild(p);
        });

        contextCard.hidden = false;
    }

    if (detailsPanel) {
        detailsPanel.addEventListener('input', updateSummary);
        detailsPanel.addEventListener('change', updateSummary);
    }

    function loadSchemaAndShowDetails(goToChannelsWhenComplete) {
        if (!goToChannelsWhenComplete) {
            showPanel('details');
        }
        fieldsContainer.innerHTML = '';
        optionalFieldsContainer.innerHTML = '';

        ajaxCall('pop_native_wizard_get_schema', {onboarding_token: state.onboardingToken})
            .done(function (response) {
                var schema = (response && response.data) || {};
                renderFields(schema);
                renderOptionalFields(schema);
                renderSidebarContext(schema);
                updateSummary();

                if (goToChannelsWhenComplete && schema.wizard_completed) {
                    // The consents are asked once: an account that already recorded the disclaimer
                    // is reconnected as it is. One that did not (left before the end, or connected
                    // before the consents were saved) is asked now.
                    var saved = schema.configurations || {};
                    if ('yes' === saved.pop_disclaimer) {
                        finalizeWizard();
                        return;
                    }
                    showChannelsStep(schema);
                    return;
                }

                showPanel('details');
            })
            .fail(function (xhr) {
                showPanel('details');
                setError('details', extractErrorMessage(xhr));
            });
    }

    function saveDetailsStep() {
        setError('details', '');

        var values = collectFieldValues();
        var missing = (state.schema && state.schema.required_fields || []).filter(function (key) {
            return !values[key];
        });

        if (missing.length) {
            setError('details', translate('field_required'));
            return;
        }

        setBusy(saveStepBtn, true);

        ajaxCall('pop_native_wizard_save_step', {
            onboarding_token: state.onboardingToken,
            fields: values,
            environment: cfg.environment || 'live',
        })
            .done(function (response) {
                var data = (response && response.data) || {};
                if (data.wizard_completed) {
                    state.schema = data;
                    // Always show the channels step, even when this country has no
                    // official delivery channel to activate: the required consents
                    // (disclaimer/privacy) live there, right before the final save.
                    showChannelsStep(data);
                    return;
                }
                // Backend still reports missing fields (e.g. a conditional field this
                // renderer does not know about yet). Refresh the schema and keep going
                // rather than getting stuck.
                renderFields(data, values);
                renderOptionalFields(data, values);
                renderSidebarContext(data);
                updateSummary();
            })
            .fail(function (xhr) {
                var errors = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.errors;

                if (errors && 'object' === typeof errors) {
                    // The backend found a conditionally-required field this render pass
                    // did not know about yet (e.g. tax regime, unlocked once a country is
                    // picked) -- add it to the form instead of leaving the user stuck on a
                    // generic error with no visible way to fix it.
                    var newKeys = Object.keys(errors).filter(function (key) {
                        return -1 === (state.schema.required_fields || []).indexOf(key);
                    });

                    if (newKeys.length) {
                        state.schema.required_fields = (state.schema.required_fields || []).concat(newKeys);
                        renderFields(state.schema, values);
                        renderOptionalFields(state.schema, values);
                        updateSummary();
                    }

                    var messages = [];
                    Object.keys(errors).forEach(function (key) {
                        var fieldMessages = errors[key];
                        if (Array.isArray(fieldMessages)) {
                            messages.push(fieldLabel(key) + ': ' + fieldMessages.join(' '));
                        }
                    });

                    setError('details', messages.length ? messages.join('. ') : extractErrorMessage(xhr));

                    return;
                }

                setError('details', extractErrorMessage(xhr));
            })
            .always(function () {
                setBusy(saveStepBtn, false);
            });
    }

    if (saveStepBtn) {
        saveStepBtn.addEventListener('click', saveDetailsStep);
    }

    // --- Step 4: delivery channels (optional) -------------------------------

    var channelsContainer = document.getElementById('pop-wizard-channels');
    var saveChannelsBtn = document.getElementById('pop-wizard-save-channels');
    var skipChannelsBtn = document.getElementById('pop-wizard-skip-channels');

    if (channelsContainer) {
        channelsContainer.addEventListener('input', updateSummary);
        channelsContainer.addEventListener('change', updateSummary);
    }

    function buildCheckboxRow(key, checked, indent) {
        var wrap = document.createElement('div');
        wrap.className = 'pop-native-wizard__field pop-native-wizard__field--checkbox' + (indent ? ' pop-native-wizard__field--indent' : '');

        var label = document.createElement('label');
        label.className = 'pop-native-wizard__checkbox-label';

        var input = document.createElement('input');
        input.type = 'checkbox';
        input.id = 'pop-wizard-channel-' + key;
        input.setAttribute('data-channel', key);
        input.checked = !!checked;

        label.appendChild(input);
        label.appendChild(document.createTextNode(' ' + ((cfg.channel_labels && cfg.channel_labels[key]) || key)));
        wrap.appendChild(label);

        return {wrap: wrap, input: input};
    }

    // Field keys that must accompany a channel activation checkbox, per
    // OnboardingWizardSchemaService's PEPPOL_FIELDS/KSeF legal-entity fields. Rendered as
    // plain text inputs (no dedicated widget needed) and shown only while the parent
    // channel checkbox is checked.
    var CHANNEL_TEXT_FIELDS = {
        active_peppol_integration: ['peppol_le_address', 'peppol_le_city', 'peppol_le_zipcode'],
        active_ksef_integration: ['ksef_le_address_line_1', 'ksef_le_city', 'ksef_le_postcode', 'ksef_le_email'],
    };

    function buildChannelTextRow(key, currentValue) {
        var wrap = document.createElement('div');
        wrap.className = 'pop-native-wizard__field pop-native-wizard__field--indent';

        var label = document.createElement('label');
        label.className = 'pop-native-wizard__label';
        label.setAttribute('for', 'pop-wizard-channel-field-' + key);
        label.textContent = (cfg.channel_labels && cfg.channel_labels[key]) || key;
        wrap.appendChild(label);

        var input = document.createElement('input');
        input.type = -1 !== key.indexOf('email') ? 'email' : 'text';
        input.autocomplete = 'off';
        input.className = 'pop-native-wizard__input';
        input.id = 'pop-wizard-channel-field-' + key;
        input.setAttribute('data-channel-field', key);
        input.value = currentValue || '';
        wrap.appendChild(input);

        return wrap;
    }

    function renderChannels(schema) {
        channelsContainer.innerHTML = '';

        var toggles = schema.allowed_integration_toggles || {};
        var capabilities = schema.capabilities || {};
        var configurations = schema.configurations || {};

        if (toggles.active_sdipop_integration) {
            var sdiRow = buildCheckboxRow('active_sdipop_integration', 'active' === configurations.active_sdipop_integration);
            channelsContainer.appendChild(sdiRow.wrap);

            var signatureRow = buildCheckboxRow('business_apply_signature', !!configurations.business_apply_signature, true);
            var storageRow = buildCheckboxRow('business_apply_legal_storage', !!configurations.business_apply_legal_storage, true);
            channelsContainer.appendChild(signatureRow.wrap);
            channelsContainer.appendChild(storageRow.wrap);

            var toggleSubOptions = function () {
                signatureRow.wrap.hidden = !sdiRow.input.checked;
                storageRow.wrap.hidden = !sdiRow.input.checked;
            };
            sdiRow.input.addEventListener('change', toggleSubOptions);
            toggleSubOptions();
        }

        if (toggles.active_peppol_integration) {
            var peppolRow = buildCheckboxRow('active_peppol_integration', 'active' === configurations.active_peppol_integration);
            channelsContainer.appendChild(peppolRow.wrap);

            var peppolFieldRows = CHANNEL_TEXT_FIELDS.active_peppol_integration.map(function (fieldKey) {
                var row = buildChannelTextRow(fieldKey, configurations[fieldKey]);
                channelsContainer.appendChild(row);
                return row;
            });

            var togglePeppolFields = function () {
                peppolFieldRows.forEach(function (row) {
                    row.hidden = !peppolRow.input.checked;
                });
            };
            peppolRow.input.addEventListener('change', togglePeppolFields);
            togglePeppolFields();
        }

        if (toggles.de_document_corridor) {
            var corridorWrap = document.createElement('div');
            corridorWrap.className = 'pop-native-wizard__field';
            var corridorLabel = document.createElement('label');
            corridorLabel.className = 'pop-native-wizard__label';
            corridorLabel.setAttribute('for', 'pop-wizard-field-de_document_corridor');
            corridorLabel.textContent = (cfg.channel_labels && cfg.channel_labels.de_document_corridor) || 'de_document_corridor';
            corridorWrap.appendChild(corridorLabel);

            var corridorSelect = document.createElement('select');
            corridorSelect.className = 'pop-native-wizard__input';
            corridorSelect.id = 'pop-wizard-field-de_document_corridor';
            corridorSelect.setAttribute('data-channel-select', 'de_document_corridor');
            var corridorOptions = cfg.de_document_corridor_options || {};
            Object.keys(corridorOptions).forEach(function (value) {
                var opt = document.createElement('option');
                opt.value = value;
                opt.textContent = corridorOptions[value];
                if (value === configurations.de_document_corridor) {
                    opt.selected = true;
                }
                corridorSelect.appendChild(opt);
            });
            corridorWrap.appendChild(corridorSelect);
            channelsContainer.appendChild(corridorWrap);
        }

        if (capabilities.supports_ksef_onboarding) {
            var ksefRow = buildCheckboxRow('active_ksef_integration', 'active' === configurations.active_ksef_integration);
            channelsContainer.appendChild(ksefRow.wrap);

            var ksefFieldRows = CHANNEL_TEXT_FIELDS.active_ksef_integration.map(function (fieldKey) {
                var row = buildChannelTextRow(fieldKey, configurations[fieldKey]);
                channelsContainer.appendChild(row);
                return row;
            });

            var toggleKsefFields = function () {
                ksefFieldRows.forEach(function (row) {
                    row.hidden = !ksefRow.input.checked;
                });
            };
            ksefRow.input.addEventListener('change', toggleKsefFields);
            toggleKsefFields();
        }
    }

    function collectChannelValues() {
        var values = {};
        channelsContainer.querySelectorAll('[data-channel]').forEach(function (el) {
            values[el.getAttribute('data-channel')] = el.checked ? 'active' : '';
        });
        channelsContainer.querySelectorAll('[data-channel-select]').forEach(function (el) {
            values[el.getAttribute('data-channel-select')] = el.value;
        });
        channelsContainer.querySelectorAll('[data-channel-field]').forEach(function (el) {
            values[el.getAttribute('data-channel-field')] = el.value;
        });
        return values;
    }

    // The consents given on this step that the account records: the disclaimer and the newsletter
    // ('yes' when ticked, the same values the details step uses for its checkboxes). The privacy
    // consent only gates the step in the browser.
    function collectConsentValues() {
        var values = {};
        ['pop-wizard-consent-disclaimer', 'pop-wizard-consent-newsletter'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) {
                values[el.getAttribute('data-field')] = el.checked ? 'yes' : '';
            }
        });
        return values;
    }

    function consentsAccepted() {
        var disclaimerInput = document.getElementById('pop-wizard-consent-disclaimer');
        var privacyInput = document.getElementById('pop-wizard-consent-privacy');
        return (!disclaimerInput || disclaimerInput.checked) && (!privacyInput || privacyInput.checked);
    }

    function showChannelsStep(schema) {
        state.consentsShown = true;
        setError('channels', '');
        renderChannels(schema);
        renderSidebarContext(schema);

        var hasChannelOptions = channelsContainer.children.length > 0;
        if (skipChannelsBtn) {
            skipChannelsBtn.hidden = !hasChannelOptions;
        }
        var introEl = document.getElementById('pop-wizard-channels-intro');
        if (introEl) {
            introEl.textContent = translate(hasChannelOptions ? 'channels_intro' : 'channels_intro_none');
        }

        updateSummary();
        showPanel('channels');
    }

    function saveChannelsStep() {
        setError('channels', '');

        if (!consentsAccepted()) {
            setError('channels', translate('consent_required'));
            return;
        }

        setBusy(saveChannelsBtn, true);

        ajaxCall('pop_native_wizard_save_step', {
            onboarding_token: state.onboardingToken,
            fields: Object.assign({}, collectChannelValues(), collectConsentValues()),
            environment: cfg.environment || 'live',
        })
            .done(function () {
                finalizeWizard();
            })
            .fail(function (xhr) {
                setError('channels', extractErrorMessage(xhr));
            })
            .always(function () {
                setBusy(saveChannelsBtn, false);
            });
    }

    if (saveChannelsBtn) {
        saveChannelsBtn.addEventListener('click', saveChannelsStep);
    }
    if (skipChannelsBtn) {
        skipChannelsBtn.addEventListener('click', function () {
            setError('channels', '');
            if (!consentsAccepted()) {
                setError('channels', translate('consent_required'));
                return;
            }

            // No channel is activated, but the consents are still recorded on the account.
            setBusy(skipChannelsBtn, true);
            ajaxCall('pop_native_wizard_save_step', {
                onboarding_token: state.onboardingToken,
                fields: collectConsentValues(),
                environment: cfg.environment || 'live',
            })
                .done(function () {
                    finalizeWizard();
                })
                .fail(function (xhr) {
                    setError('channels', extractErrorMessage(xhr));
                })
                .always(function () {
                    setBusy(skipChannelsBtn, false);
                });
        });
    }
    var backToDetailsBtn = document.getElementById('pop-wizard-back-to-details');
    if (backToDetailsBtn) {
        backToDetailsBtn.addEventListener('click', function () {
            setError('channels', '');
            showPanel('details');
        });
    }

    // --- Step 5: finalize --------------------------------------------------

    // Small dependency-free confetti burst for the "account connected" moment -- no
    // external library, just a handful of CSS-animated pieces removed once done.
    var CONFETTI_COLORS = ['#f26b5e', '#ffb347', '#4caf50', '#4a90d9', '#a768d4'];

    function celebrate() {
        var container = document.createElement('div');
        container.className = 'pop-native-wizard__confetti';
        document.body.appendChild(container);

        for (var i = 0; i < 60; i++) {
            var piece = document.createElement('span');
            piece.className = 'pop-native-wizard__confetti-piece';
            piece.style.left = (Math.random() * 100) + 'vw';
            piece.style.background = CONFETTI_COLORS[i % CONFETTI_COLORS.length];
            piece.style.animationDuration = (2 + Math.random() * 1.5) + 's';
            piece.style.animationDelay = (Math.random() * 0.4) + 's';
            piece.style.transform = 'rotate(' + Math.floor(Math.random() * 360) + 'deg)';
            container.appendChild(piece);
        }

        setTimeout(function () {
            container.remove();
        }, 4000);
    }

    function finalizeWizard() {
        showPanel('done');
        var message = document.getElementById('pop-wizard-done-message');
        if (message) {
            message.textContent = translate('connecting');
        }

        var finalizeData = {
            onboarding_token: state.onboardingToken,
        };
        // Optional and unchecked by default: only sent when the consents step was shown and the checkbox
        // exists on the page. A reconnection that skips the step must not switch off an earlier choice.
        var usageInput = document.getElementById('pop-wizard-consent-usage');
        if (usageInput && state.consentsShown) {
            finalizeData.usage_consent = usageInput.checked ? '1' : '0';
        }

        ajaxCall('pop_native_wizard_finalize', finalizeData)
            .done(function (response) {
                var data = (response && response.data) || {};
                if (message) {
                    message.textContent = translate('connected');
                }
                celebrate();
                setTimeout(function () {
                    window.location = data.redirect_url || cfg.pop_general_page;
                }, 900);
            })
            .fail(function (xhr) {
                showFinalizeError(message, extractErrorMessage(xhr));
            });
    }

    // Any finalize error (a 409 for an account that is not the verified one, or any other) stops the
    // spinner, shows the message with a reload button and reloads the page by itself after a countdown.
    var FINALIZE_RELOAD_SECONDS = 10;

    // Put the text in the element with a line break after its first sentence, built as text nodes
    // (never HTML): "First sentence.<br>The rest." A text with a single sentence stays as it is.
    function setTextWithLineBreak(element, text) {
        var value = String(text || '');
        var split = value.search(/[.!?]\s+\S/);
        element.textContent = '';
        if (split < 0) {
            element.textContent = value;
            return;
        }
        element.appendChild(document.createTextNode(value.slice(0, split + 1)));
        element.appendChild(document.createElement('br'));
        element.appendChild(document.createTextNode(value.slice(split + 1).replace(/^\s+/, '')));
    }

    function showFinalizeError(message, text) {
        var panel = root.querySelector('.pop-native-wizard__panel[data-panel="done"]');
        var spinner = panel ? panel.querySelector('.pop-native-wizard__spinner') : null;
        if (spinner) {
            spinner.hidden = true;
        }
        if (message) {
            setTextWithLineBreak(message, text);
            message.setAttribute('role', 'alert');
        }
        if (!panel || panel.querySelector('.pop-native-wizard__reload')) {
            return;
        }

        var countdown = document.createElement('p');
        countdown.className = 'pop-native-wizard__intro pop-native-wizard__reload-countdown';
        countdown.setAttribute('aria-live', 'polite');

        var actions = document.createElement('div');
        actions.className = 'pop-native-wizard__actions pop-native-wizard__reload';
        var reloadBtn = document.createElement('button');
        reloadBtn.type = 'button';
        reloadBtn.className = 'button-primary';
        reloadBtn.textContent = translate('reload_page');
        actions.appendChild(reloadBtn);

        panel.appendChild(countdown);
        panel.appendChild(actions);

        function reload() {
            window.location.reload();
        }

        var seconds = FINALIZE_RELOAD_SECONDS;
        countdown.textContent = translate('reload_countdown', {seconds: seconds});
        var timer = setInterval(function () {
            seconds -= 1;
            if (seconds <= 0) {
                clearInterval(timer);
                reload();
                return;
            }
            countdown.textContent = translate('reload_countdown', {seconds: seconds});
        }, 1000);

        reloadBtn.addEventListener('click', function () {
            clearInterval(timer);
            reload();
        });
        reloadBtn.focus();
    }

    applyStaticText();
    showPanel('account');
})(jQuery);
