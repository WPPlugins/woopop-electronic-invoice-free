/**
 * Profile / edit-user screens: the POP provider billing fields are read-only here,
 * so disable them and point the admin to the "POP Invoice Fields" section instead.
 *
 * The notice markup (already escaped/translated server-side) comes from
 * window.wcElInvProfileReadonly.noticeHtml, set by wp_add_inline_script() in inc/filtersAdmin.php.
 */
(function () {
    var config = window.wcElInvProfileReadonly || {};
    var noticeHtml = config.noticeHtml || '';
    var fieldNames = [
        'billing_choice_type',
        'billing_invoice_type',
        'billing_sdi_type',
        'billing_vat_number',
        'billing_company',
        'billing_tax_code'
    ];

    var globalWrap = document.getElementById('pop-global-invoice-fields-wrap');

    function insertNoticeForTable(table) {
        if (!table || table.querySelector('.pop-readonly-fields-notice-row')) {
            return;
        }

        var tbody = table.querySelector('tbody');
        if (!tbody) {
            return;
        }

        var tr = document.createElement('tr');
        tr.className = 'pop-readonly-fields-notice-row';

        var th = document.createElement('th');
        var td = document.createElement('td');
        var p = document.createElement('p');
        p.className = 'description';
        p.innerHTML = noticeHtml;

        td.appendChild(p);
        tr.appendChild(th);
        tr.appendChild(td);
        tbody.insertBefore(tr, tbody.firstChild);
    }

    function insertNoticeForPmpro(sectionInside) {
        if (!sectionInside || sectionInside.querySelector('.pop-readonly-fields-notice')) {
            return;
        }

        var p = document.createElement('p');
        p.className = 'description pop-readonly-fields-notice';
        p.innerHTML = noticeHtml;
        sectionInside.insertBefore(p, sectionInside.firstChild);
    }

    fieldNames.forEach(function (name) {
        var elements = document.querySelectorAll('[name="' + name + '"]');
        elements.forEach(function (el) {
            if (globalWrap && globalWrap.contains(el)) {
                return;
            }
            el.disabled = true;
            if (window.jQuery && window.jQuery.fn && window.jQuery(el).data('select2')) {
                window.jQuery(el).trigger('change.select2');
            }

            var pmproInside = el.closest('.pmpro_section_inside');
            if (pmproInside) {
                insertNoticeForPmpro(pmproInside);
                return;
            }

            var table = el.closest('table.form-table');
            insertNoticeForTable(table);
        });
    });
})();
