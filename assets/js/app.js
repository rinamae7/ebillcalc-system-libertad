var SA = {
    toast: function (icon, title) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: icon,
            title: title,
            showConfirmButton: false,
            timer: 2500,
            timerProgressBar: true,
            background: '#ffffff',
            color: '#10283f',
        });
    },
    confirm: function (text, cb) {
        Swal.fire({
            title: 'Are you sure?',
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d65d61',
            cancelButtonColor: '#70839a',
            confirmButtonText: 'Yes, proceed!',
            background: '#ffffff',
            color: '#10283f',
        }).then(function (result) {
            if (result.isConfirmed) cb();
        });
    },
};

function ajax(url, data, cb) {
    $.ajax({
        url: portalUrl(url),
        method: 'POST',
        data: data,
        success: function (r) {
            try {
                var res = typeof r === 'string' ? JSON.parse(r) : r;
                cb(res);
            } catch (e) {
                console.error('Parse error', e, r);
                SA.toast('error', 'Unexpected response');
            }
        },
        error: function () {
            SA.toast('error', 'Request failed. Check your connection.');
        },
    });
}

function portalUrl(url) {
    var portal = /\/user\/[^/]*$/.test(location.pathname) ? 'user' : 'admin';
    return url + (url.indexOf('?') === -1 ? '?' : '&') + 'portal=' + portal;
}
function ajaxGet(url, cb) {
    $.getJSON(portalUrl(url))
        .done(function (r) { cb(r); })
        .fail(function () { SA.toast('error', 'Failed to load data.'); });
}

function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
// Safe JS string argument for an inline onclick="..." attribute (names like D'Cruz or O"Brien no longer break the handler)
function jsArg(s) {
    return esc(JSON.stringify(String(s == null ? '' : s)));
}
function cap(s) {
    return s ? s.charAt(0).toUpperCase() + s.slice(1) : '';
}
function num(n) {
    return parseFloat(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

var Customers = {
    init: function () {
        if (!$('#customerTable').length) return;
        this.load();
        $('#customerSearch').on('keyup', function () { Customers.load(); });
        $('#statusFilter').on('change', function () { Customers.load(); });
        $('#saveCustomerBtn').on('click', function () { Customers.save(); });
        $('#addCustomerBtn').on('click', function () { Customers.openAdd(); });
        $('#importCsvBtn').on('click', function () { document.getElementById('customerCsv').click(); });
        $('#customerCsv').on('change', function () { if (this.files.length) Customers.importCsv(this.files[0]); });
    },

    load: function () {
        var q = $('#customerSearch').val();
        var s = $('#statusFilter').val();
        ajaxGet('../ajax/customers.php?action=list&search=' + encodeURIComponent(q) + '&status=' + s, function (data) {
            var html = '';
            if (!data.length) {
                html = '<tr><td colspan="8" class="text-center text-muted py-4">No records found.</td></tr>';
            } else {
                $.each(data, function (i, c) {
                    var typeBadge = c.service_type === 'Residential' ? 'badge-res' : 'badge-com';
                    var dotClass  = c.status === 'active' ? 'dot-active' : 'dot-inactive';
                    var delBtn    = '<button class="btn-icon btn-delete" onclick="Customers.del(' + c.id + ',' + jsArg(c.full_name) + ')">Delete</button>';
                    html += '<tr>' +
                        '<td style="color:var(--primary);font-family:monospace">' + esc(c.account_no) + '</td>' +
                        '<td><strong>' + esc(c.full_name) + '</strong></td>' +
                        '<td>' + esc(c.address) + '</td>' +
                        '<td class="tc-amount-sm">' + esc(c.meter_no) + '</td>' +
                        '<td><span class="badge-pill ' + typeBadge + '">' + esc(c.service_type) + '</span></td>' +
                        '<td><span class="' + dotClass + '"></span>' + cap(c.status) + '</td>' +
                        '<td>' + (c.username ? '@' + esc(c.username) : '<span class="text-muted">—</span>') + '</td>' +
                        '<td>' +
                        '<button class="btn-icon btn-edit me-1" onclick="Customers.edit(' + c.id + ')">Edit</button>' +
                        delBtn +
                        '</td></tr>';
                });
            }
            $('#customerTable tbody').html(html);
        });
    },

    openAdd: function () {
        $('#customerForm')[0].reset();
        $('#customerId').val('');
        $('#customerModalLabel').text('Add Customer');
        // Auto-generate next Account No. and Meter No.
        ajaxGet('../ajax/customers.php?action=next_numbers', function (data) {
            $('#cAccountNo').val(data.account_no);
            $('#cMeterNo').val(data.meter_no);
        });
        $('#cLinked').val('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('customerModal')).show();
    },

    importCsv: function (file) {
        var btn = $('#importCsvBtn');
        if (!file || btn.prop('disabled')) return;
        var input = $('#customerCsv');
        var result = $('#importResult');
        function show(kind, message) {
            result.removeClass('d-none alert-info alert-success alert-danger')
                .addClass('alert-' + kind).text(message);
        }
        // Reset even after an error so the same corrected file can be selected again.
        input.val('');
        if (!/\.csv$/i.test(file.name) || file.size > 5 * 1024 * 1024) {
            show('danger', 'Select a CSV file up to 5 MB.');
            return;
        }
        var fd = new FormData(); fd.append('action', 'import'); fd.append('csv', file);
        btn.prop('disabled', true).text('Importing...');
        show('info', 'Importing ' + file.name + '...');
        fetch(portalUrl('../ajax/customers.php'), {method: 'POST', body: fd})
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r || typeof r.message !== 'string') throw new Error('Invalid response');
                var message = r.message + (Array.isArray(r.errors) && r.errors.length ? '\n' + r.errors.join('\n') : '');
                show(r.status === 'success' ? 'success' : 'danger', message);
                if (r.status === 'success') Customers.load();
            })
            .catch(function () { show('danger', 'Import response unavailable. Check the customer and bill records before retrying.'); })
            .finally(function () { btn.prop('disabled', false).text('Import CSV'); });
    },

    edit: function (id) {
        Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        ajaxGet('../ajax/customers.php?action=get&id=' + id, function (c) {
            $('#customerId').val(c.id);
            $('#cFullName').val(c.full_name);
            $('#cAccountNo').val(c.account_no);
            $('#cMeterNo').val(c.meter_no);
            $('#cEmail').val(c.email || ''); $('#cContact').val(c.contact || '');
            var area = /^Purok ([1-5]), Libertad, Hilongos, Leyte$/i.exec(c.address || '');
            $('#cPurok').val(area ? area[1] : '');
            $('#cLinked').val(c.user_id ? 'Account linked' : 'No account yet');
            $('#cServiceType').val(c.service_type);
            $('#cStatus').val(c.status);
            $('#customerModalLabel').text('Edit Customer');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('customerModal')).show();
        });
    },

    save: function () {
        var data = {
            action:       $('#customerId').val() ? 'edit' : 'add',
            id:           $('#customerId').val(),
            full_name:    $('#cFullName').val(),
            account_no:   $('#cAccountNo').val(),
            meter_no:     $('#cMeterNo').val(),
            purok: $('#cPurok').val(), email: $('#cEmail').val(), contact: $('#cContact').val(),
            service_type: $('#cServiceType').val(),
            status:       $('#cStatus').val(),
        };
        if (!$.trim(data.full_name))  { SA.toast('error', 'Full name is required.'); return; }
        if (!$.trim(data.account_no)) { SA.toast('error', 'Account number is required.'); return; }
        if (!$.trim(data.meter_no))   { SA.toast('error', 'Meter number is required.'); return; }
        ajax('../ajax/customers.php', data, function (r) {
            if (r.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('customerModal')).hide();
                SA.toast('success', r.message);
                Customers.load();
            } else {
                SA.toast('error', r.message);
            }
        });
    },

    del: function (id, name) {
        SA.confirm('Delete customer "' + name + '"? This cannot be undone.', function () {
            ajax('../ajax/customers.php', { action: 'delete', id: id }, function (r) {
                SA.toast(r.status, r.message);
                if (r.status === 'success') Customers.load();
            });
        });
    },
};

var Bills = {
    init: function () {
        if (!$('#billTable').length) return;
        this.load();
        $('#billSearch').on('keyup', function () { Bills.load(); });
        $('#billStatusFilter').on('change', function () { Bills.load(); });
        $('#saveBillBtn').on('click', function () { Bills.save(); });
        $('#addBillBtn').on('click', function () { Bills.openAdd(); });
        $('#bPrevReading, #bCurrReading, #bRate').on('input', function () { Bills.compute(); });
        // Auto-fill prev reading when customer changes
        $('#bCustomerId').on('change', function () { Bills.customerChanged(); });
        // Init custom month picker
        Bills.initMonthPicker();
        $('#billModal').on('hide.bs.modal', function () { Bills._lookupSeq=(Bills._lookupSeq||0)+1; });
    },

    initMonthPicker: function () {
        var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];

        function syncHidden() {
            var m = parseInt($('#monthSpinner').val());
            var y = $('#yearSpinner').val();
            if (m && y) {
                $('#bBillingMonth').val(monthNames[m - 1] + ' ' + y);
            } else {
                $('#bBillingMonth').val('');
            }
        }

        $('#monthSpinner, #yearSpinner').on('change', function () {
            syncHidden();
            Bills.autoFillPrev();
        });

        // Expose setter for edit mode
        Bills._mpSetMonth = function (year, month) {
            $('#yearSpinner').val(year);
            $('#monthSpinner').val(month);
            syncHidden();
        };

        // Expose clear for openAdd
        Bills._mpClear = function () {
            $('#monthSpinner').val('');
            var now = new Date();
            $('#yearSpinner').val(now.getFullYear());
            syncHidden();
        };
    },
    syncBillingMonth: function () {
        // kept for compatibility; now handled by initMonthPicker
    },

    defaultRate: function () { return $('#bRate').attr('data-default-rate') || ''; },
    editSnapshot: function () {
        return JSON.stringify(['#bBillingMonth','#bPrevReading','#bCurrReading','#bRate','#bDueDate','#bReason'].map(function(k){return $(k).val();}));
    },
    customerChanged: function () {
        var cid=$('#bCustomerId').val();
        if (!$('#billId').val()) { Bills.autoFillPrev(true); return; }
        var original=$('#bOriginalCustomer').val(), month=$('#bBillingMonth').val();
        if (!cid || !month) { $('#bCustomerId').val(original); return; }
        if (cid===original) return;
        // Selecting another customer opens THAT customer's bill, never transfers a bill.
        if (Bills._editSnapshot!==Bills.editSnapshot() && !window.confirm('Discard unsaved changes and open the selected customer’s bill?')) { $('#bCustomerId').val(original); return; }
        $('#saveBillBtn,#bCustomerId').prop('disabled',true);
        var seq= Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        $.getJSON(portalUrl('../ajax/bills.php?action=edit_target&customer_id='+encodeURIComponent(cid)+'&billing_month='+encodeURIComponent(month))).done(function(r){
            if (seq!==Bills._lookupSeq || $('#bCustomerId').val()!==cid) return;
            if (r.id) { Bills.edit(r.id); }
            else { $('#bCustomerId').val(original); $('#saveBillBtn,#bCustomerId').prop('disabled',false); SA.toast('error','No editable bill for that customer. Use Generate Bill for new readings.'); }
        }).fail(function(){ if(seq===Bills._lookupSeq) { $('#bCustomerId').val(original); $('#saveBillBtn,#bCustomerId').prop('disabled',false); SA.toast('error','Unable to load selected bill.'); } });
    },
    autoFillPrev: function (latest) {
        if ($('#billId').val()) return;
        var cid=$('#bCustomerId').val(), month=$('#bBillingMonth').val();
        var seq= Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        $('#bPrevReading,#bCurrReading,#bDueDate').val('');
        if (latest || !(Number($('#bRate').val())>0)) $('#bRate').val(Bills.defaultRate());
        Bills.compute();
        $('#bPrevReadingHint').remove();
        if (!cid || (!latest && !month)) { $('#saveBillBtn').prop('disabled',false); return; }
        $('#saveBillBtn').prop('disabled',true);
        var url='../ajax/bills.php?action=reading_inputs&customer_id='+encodeURIComponent(cid)+'&billing_month='+encodeURIComponent(month)+(latest?'&latest=1':'');
        // Use a failure handler so an unavailable database never leaves Save disabled.
        $.getJSON(portalUrl(url)).done(function(r){
            if (seq!==Bills._lookupSeq || $('#billId').val() || $('#bCustomerId').val()!==cid) return;
            $('#bPrevReading').after('<small id="bPrevReadingHint" style="display:block;margin-top:3px"></small>');
            var hint=$('#bPrevReadingHint');
            if (r.status==='imported') {
                var x=r.reading, parts=x.billing_month.split(' ');
                var names=['January','February','March','April','May','June','July','August','September','October','November','December'];
                var y=parts[1]; if (!$('#yearSpinner option').filter(function(){return this.value===y;}).length) $('#yearSpinner').append($('<option>').val(y).text(y));
                Bills._mpSetMonth(y,names.indexOf(parts[0])+1);
                $('#bPrevReading').val(x.prev_reading); $('#bCurrReading').val(x.curr_reading); $('#bDueDate').val(x.due_date);
                hint.text('Meter readings loaded from CSV. Verify the system rate before saving.');
            } else if (r.status==='previous') {
                $('#bPrevReading').val(r.reading.curr_reading); hint.text('Previous reading from '+r.reading.billing_month+'. Enter the new current reading.');
            } else hint.text(r.status==='error'?r.message:'No imported readings for this period. Enter both readings manually.');
            Bills.compute();
        }).fail(function(){ if(seq===Bills._lookupSeq) SA.toast('error','Unable to load readings.'); }).always(function(){if(seq===Bills._lookupSeq) $('#saveBillBtn').prop('disabled',false);});
    },

    load: function () {
        var q = $('#billSearch').val();
        var s = $('#billStatusFilter').val();
        ajaxGet('../ajax/bills.php?action=list&search=' + encodeURIComponent(q) + '&status=' + s, function (data) {
            var html = '';
            if (!data.length) {
                html = '<tr><td colspan="8" class="text-center text-muted py-4">No bills found.</td></tr>';
            } else {
                $.each(data, function (i, b) {
                    var rawStatus = b.status || 'unpaid'; // fallback if DB returns null/empty
                    var sc = { paid: 'badge-paid', unpaid: 'badge-unpaid', overdue: 'badge-overdue', pending: 'badge-pending' }[rawStatus] || 'badge-unpaid';
                    html += '<tr>' +
                        '<td class="tc-bill-no">' + esc(b.bill_no) + '</td>' +
                        '<td>' + esc(b.customer_name) + '<br><small class="text-muted tc-amount-sm">' + esc(b.account_no) + '</small></td>' +
                        '<td>' + esc(b.billing_month) + (b.bill_source === 'csv' ? '<br><small class="text-muted">CSV imported</small>' : '') + '</td>' +
                        '<td class="tc-kwh">' + (b.consumption == null ? 'Not provided' : num(b.consumption) + ' kWh') + '</td>' +
                        '<td class="tc-amount">₱' + num(b.total_amount) + '</td>' +
                        '<td>' + esc(b.due_date) + '</td>' +
                        '<td><span class="badge-pill ' + sc + '">' + cap(rawStatus) + '</span></td>' +
                        '<td>' +
                        '<a class="btn-icon btn-view text-decoration-none me-1" href="bill_view.php?id=' + encodeURIComponent(b.id) + '">View</a>' +
                        (['unpaid','overdue'].includes(rawStatus) ? '<button class="btn-icon btn-edit me-1" onclick="Bills.edit(' + b.id + ')">Edit</button>' : '<span class="text-muted small me-1">Locked</span>') +
                        (['unpaid','overdue'].includes(rawStatus) ? '<button class="btn-icon btn-delete" onclick="Bills.del(' + b.id + ',' + jsArg(b.bill_no) + ')">Delete</button>' : '') +
                        '</td></tr>';
                });
            }
            $('#billTable tbody').html(html);
        });
    },

    setMode: function (source, editing) {
        $('#bBillSource').val(source);
        $('#bCustomerId').prop('disabled',false);
        $('#bRateGroup,#bBaseGroup,#bVatGroup').removeClass('d-none');
        $('#bTotal').prop('readonly',true);
        $('#bPrevLabel').text('Previous Reading (kWh) *');
        $('#bCurrLabel').text('Current Reading (kWh) *');
        $('#bTotalLabel').text('Total Amount (₱)');
        $('#bComputeLabel').text('Calculated from meter readings and the entered rate (12% VAT).');
        $('#bReasonGroup,#bEditInfo').toggleClass('d-none',!editing);
        $('#bReason').val('');
        $('#saveBillBtn').prop('disabled',false);
    },

    openAdd: function () {
        Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        $('#billId').val('');
        $('#billForm')[0].reset();
        Bills.setMode('calculated', false);
        $('#bCustomerId option[data-edit-only]').remove();
        $('#bBase, #bVat, #bTotal, #bConsumption').val('');
        if (Bills._mpClear) Bills._mpClear();
        $('#bBillingMonth').val('');
        $('#bPrevReadingHint').remove();
        $('#bRate').val(Bills.defaultRate());
        $('#billModalLabel').text('Generate Bill');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('billModal')).show();
    },

    edit: function (id) {
        var seq= Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        $('#saveBillBtn,#bCustomerId').prop('disabled',true);
        $.getJSON(portalUrl('../ajax/bills.php?action=get&id=' + encodeURIComponent(id))).done(function (b) {
            if(seq!==Bills._lookupSeq) return;
            if (!b.id || !['unpaid','overdue'].includes(b.status)) { $('#bCustomerId').val($('#bOriginalCustomer').val()); $('#saveBillBtn,#bCustomerId').prop('disabled',false); SA.toast('error','Only unpaid or overdue bills can be edited.'); return; }
            $('#billId').val(b.id);
            $('#bEditVersion').val(b.edit_version || '');
            Bills.setMode(b.bill_source === 'csv' ? 'csv' : 'calculated', true);
            $('#bEditInfo').text('Bill ' + b.bill_no + '. Select another customer to open their existing editable bill. ' + (b.bill_source==='csv'?'Legacy imported total: ₱'+num(b.total_amount)+'. The system rate is prefilled; verify the calculated charges before saving.':''));
            $('#bPrevReadingHint').remove();
            $('#bCustomerId option[data-edit-only]').remove();
            if (!$('#bCustomerId option').filter(function(){return this.value === String(b.customer_id);}).length) {
                $('#bCustomerId').append($('<option>').val(b.customer_id).text(b.customer_name + ' (' + b.account_no + ')').attr('data-edit-only','1'));
            }
            $('#bCustomerId').val(b.customer_id); $('#bOriginalCustomer').val(b.customer_id);
            // Set custom month picker from "June 2025"
            if (Bills._mpClear) Bills._mpClear();
            var bm = b.billing_month || '';
            var bmParts = bm.split(' ');
            if (bmParts.length === 2) {
                var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                var mIdx = monthNames.indexOf(bmParts[0]);
                if (mIdx >= 0 && Bills._mpSetMonth) {
                    var editYear = parseInt(bmParts[1], 10);
                    if (!$('#yearSpinner option').filter(function(){return this.value===String(editYear);}).length) $('#yearSpinner').append($('<option>').val(editYear).text(editYear));
                    Bills._mpSetMonth(parseInt(bmParts[1], 10), mIdx + 1);
                }
            } else {
                if (Bills._mpClear) Bills._mpClear();
            }
            Bills.syncBillingMonth();
            $('#bPrevReading').val(b.prev_reading ?? '');
            $('#bCurrReading').val(b.curr_reading ?? '');
            $('#bRate').val(b.bill_source==='calculated' && Number(b.rate)>0 ? b.rate : Bills.defaultRate());
            $('#bTotal').val(b.total_amount);
            // Ensure date is YYYY-MM-DD for <input type="date">
            var d = b.due_date ? b.due_date.substring(0, 10) : '';
            $('#bDueDate').val(d);
            Bills.compute();
            Bills._editSnapshot=Bills.editSnapshot();
            $('#billModalLabel').text('Edit Bill');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('billModal')).show();
        }).fail(function(){ if(seq===Bills._lookupSeq) { $('#bCustomerId').val($('#bOriginalCustomer').val()); $('#saveBillBtn,#bCustomerId').prop('disabled',false); SA.toast('error','Unable to load bill.'); } });
    },

    compute: function () {
        var prevRaw = $('#bPrevReading').val(), currRaw = $('#bCurrReading').val();
        var prev = Number(prevRaw), curr = Number(currRaw), rate = Number($('#bRate').val());
        $('#bBase,#bVat,#bTotal').val('');
        if (prevRaw === '' || currRaw === '') { $('#bConsumption').val(''); return; }
        if (!Number.isFinite(prev) || !Number.isFinite(curr) || prev < 0 || curr < prev) { $('#bConsumption').val('Invalid readings'); return; }
        var cons = curr - prev;
        $('#bConsumption').val(cons.toFixed(2) + ' kWh');
        if (!Number.isFinite(rate) || rate <= 0) return;
        var base = Math.round((Math.round(curr*100)-Math.round(prev*100))*Math.round(rate*100)/100)/100;
        var vat = Math.round(Math.round(base*100)*12/100)/100;
        $('#bBase').val(base.toFixed(2));
        $('#bVat').val(vat.toFixed(2));
        $('#bTotal').val((base+vat).toFixed(2));
    },

    save: function () {
        var data = {
            action:        $('#billId').val() ? 'edit' : 'add',
            id:            $('#billId').val(),
            customer_id:   $('#bCustomerId').val(),
            billing_month: $('#bBillingMonth').val(),
            prev_reading:  $('#bPrevReading').val(),
            curr_reading:  $('#bCurrReading').val(),
            rate:          $('#bRate').val(),
            due_date:      $('#bDueDate').val(),
            total_amount:  $('#bTotal').val(),
            reason:        $('#bReason').val().trim(),
            edit_token:    $('#bEditToken').val(),
            edit_version:  $('#bEditVersion').val(),
        };
        if (!data.customer_id)   { SA.toast('error', 'Please select a customer.'); return; }
        if (!data.billing_month) { SA.toast('error', 'Please select the billing month and year.'); return; }
        if (data.prev_reading === '' || data.curr_reading === '') { SA.toast('error', 'Enter both meter readings.'); return; }
        if (parseFloat(data.curr_reading) < parseFloat(data.prev_reading)) { SA.toast('error', 'Current reading cannot be lower than the previous reading.'); return; }
        if (!(parseFloat(data.rate) > 0)) { SA.toast('error', 'Rate per kWh must be greater than zero.'); return; }
        if (data.action === 'edit' && !data.reason) { SA.toast('error','Enter the correction reason.'); return; }
        if (!data.due_date)      { SA.toast('error', 'Please choose a due date.'); return; }
        ajax('../ajax/bills.php', data, function (r) {
            if (r.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('billModal')).hide();
                SA.toast('success', r.message);
                Bills.load();
            } else {
                SA.toast('error', r.message);
            }
        });
    },

    del: function (id, no) {
        SA.confirm('Delete bill "' + no + '"? This cannot be undone.', function () {
            ajax('../ajax/bills.php', { action: 'delete', id: id }, function (r) {
                SA.toast(r.status, r.message);
                if (r.status === 'success') Bills.load();
            });
        });
    },
};

var Payments = {
    init: function () {
        if (!$('#paymentTable').length) return;
        this.load();
        $('#paymentSearch').on('keyup', function () { Payments.load(); });
        $('#paymentMethodFilter').on('change', function () { Payments.load(); });
        $('#savePaymentBtn').on('click', function () { Payments.save(); });
        $('#addPaymentBtn').on('click', function () { Payments.openAdd(); });
        $('#pBillId').on('change', function () { Payments.loadBill(); });
    },

    load: function () {
        var q = $('#paymentSearch').val();
        var m = $('#paymentMethodFilter').val() || '';
        ajaxGet('../ajax/payments.php?action=list&search=' + encodeURIComponent(q) + '&method=' + encodeURIComponent(m), function (data) {
            var html = '';
            if (!data.length) {
                html = '<tr><td colspan="8" class="text-center text-muted py-4">No payments found.</td></tr>';
            } else {
                $.each(data, function (i, p) {
                    html += '<tr>' +
                        '<td class="tc-account">' + esc(p.or_no) + '</td>' +
                        '<td class="tc-bill-no">' + esc(p.bill_no) + '</td>' +
                        '<td>' + esc(p.customer_name) + '</td>' +
                        '<td class="tc-amount">₱' + num(p.amount_paid) + '</td>' +
                        '<td>' + esc(p.payment_date) + '</td>' +
                        '<td><span class="badge-pill badge-res">' + esc(p.payment_method) + '</span></td>' +
                        '<td class="tc-dim">' + esc(p.recorded_by || 'System') + '</td>' +
                        '<td><button class="btn-icon btn-delete" onclick="Payments.del(' + p.id + ',' + jsArg(p.or_no) + ')">Void</button></td>' +
                        '</tr>';
                });
            }
            $('#paymentTable tbody').html(html);
        });
    },

    openAdd: function () {
        $('#paymentForm')[0].reset();
        $('#pAmountDue, #pCustomerName').val('');
        // Use Philippines timezone (Asia/Manila) to avoid UTC off-by-one date issue
        var today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
        $('#pPaymentDate').val(today);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentModal')).show();
    },

    loadBill: function () {
        var id = $('#pBillId').val();
        if (!id) return;
        ajaxGet('../ajax/payments.php?action=get_bill&bill_id=' + id, function (b) {
            if (b.error) { SA.toast('error', b.error); return; }
            $('#pAmountDue').val(b.total_amount);
            $('#pAmountPaid').val(b.total_amount);
            $('#pCustomerName').val(b.customer_name);
            $('#pCustomerId').val(b.customer_id);
        });
    },

    save: function () {
        var data = {
            action:         'add',
            bill_id:        $('#pBillId').val(),
            customer_id:    $('#pCustomerId').val(),
            amount_paid:    $('#pAmountPaid').val(),
            payment_date:   $('#pPaymentDate').val(),
            payment_method: $('#pPaymentMethod').val(),
        };
        if (!data.bill_id) { SA.toast('error', 'Please select a bill.'); return; }
        if (!(parseFloat(data.amount_paid) > 0)) { SA.toast('error', 'Enter the amount paid.'); return; }
        if (!data.payment_date) { SA.toast('error', 'Please choose the payment date.'); return; }
        ajax('../ajax/payments.php', data, function (r) {
            if (r.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('paymentModal')).hide();
                SA.toast('success', r.message);
                Payments.load();
            } else {
                SA.toast('error', r.message);
            }
        });
    },

    del: function (id, or_no) {
        SA.confirm('Void payment "' + or_no + '"? The bill will revert to unpaid.', function () {
            ajax('../ajax/payments.php', { action: 'delete', id: id }, function (r) {
                SA.toast(r.status, r.message);
                if (r.status === 'success') Payments.load();
            });
        });
    },
};

/* ── Password strength helpers ── */
var PW_RULES = [
    { id: 'r-len',     label: 'At least 8 characters',                  test: function(p){ return p.length >= 8; } },
    { id: 'r-upper',   label: 'At least one uppercase letter (A-Z)',     test: function(p){ return /[A-Z]/.test(p); } },
    { id: 'r-lower',   label: 'At least one lowercase letter (a-z)',     test: function(p){ return /[a-z]/.test(p); } },
    { id: 'r-num',     label: 'At least one number (0-9)',               test: function(p){ return /[0-9]/.test(p); } },
    { id: 'r-special', label: 'At least one special character (!@#$...)',test: function(p){ return /[!@#$%^&*()\-_=+\[\]{};':"\\|,.<>\/?`~]/.test(p); } },
];
var PW_LEVELS = [
    { label: '',            color: 'transparent',  width: '0%'   },
    { label: 'Very Weak',   color: '#d65d61',      width: '20%'  },
    { label: 'Weak',        color: '#cf8a3c',      width: '40%'  },
    { label: 'Fair',        color: '#b9770e',      width: '60%'  },
    { label: 'Strong',      color: '#168d70',      width: '80%'  },
    { label: 'Very Strong', color: '#168d70',      width: '100%' },
];

function buildPwIndicator(inputId) {
    var input = document.getElementById(inputId);
    if (!input) return;
    var wrap = document.createElement('div');
    wrap.className = 'pw-strength-wrap';
    wrap.id = inputId + '-strength';
    wrap.innerHTML =
        '<div class="pw-strength-bar-bg"><div class="pw-strength-bar" id="' + inputId + '-bar"></div></div>' +
        '<div class="pw-strength-label" id="' + inputId + '-label"></div>' +
        '<ul class="pw-rules">' +
        PW_RULES.map(function(r){
            return '<li id="' + inputId + '-' + r.id + '">' + r.label + '</li>';
        }).join('') +
        '</ul>';
    input.parentNode.insertBefore(wrap, input.nextSibling);

    input.addEventListener('input', function() {
        var pw = input.value;
        var passed = PW_RULES.filter(function(r){ return r.test(pw); }).length;
        var level = pw.length === 0 ? 0 : Math.max(1, passed);
        var lvl = PW_LEVELS[level];
        document.getElementById(inputId + '-bar').style.width      = lvl.width;
        document.getElementById(inputId + '-bar').style.background = lvl.color;
        var lbl = document.getElementById(inputId + '-label');
        lbl.textContent  = lvl.label;
        lbl.style.color  = lvl.color;
        PW_RULES.forEach(function(r){
            var li = document.getElementById(inputId + '-' + r.id);
            if (li) li.classList.toggle('pass', r.test(pw));
        });
    });
}

function validatePasswordStrength(pw) {
    if (pw.length < 8)                    return 'Password must be at least 8 characters.';
    if (!/[A-Z]/.test(pw))                return 'Password must contain at least one uppercase letter (A-Z).';
    if (!/[a-z]/.test(pw))                return 'Password must contain at least one lowercase letter (a-z).';
    if (!/[0-9]/.test(pw))                return 'Password must contain at least one number (0-9).';
    if (!/[!@#$%^&*()\-_=+\[\]{};':"\\|,.<>\/?`~]/.test(pw))
                                           return 'Password must contain at least one special character (!@#$...).';
    return null;
}

var Users = {
    init: function () {
        if (!$('#userTable').length) return;
        this.load();
        $('#userSearch').on('keyup', function () { Users.load(); });
        $('#roleFilter').on('change', function () { Users.load(); });
        $('#userStatusFilter').on('change', function () { Users.load(); });
        $('#saveUserBtn').on('click', function () { Users.save(); });
        $('#addUserBtn').on('click', function () { Users.openAdd(); });
        $('#saveResetPwBtn').on('click', function () { Users.saveResetPw(); });
        $('#uRole').on('change', Users.setupRole); $('#uCustomerId').on('change', Users.pickCustomer);
    },

    load: function () {
        var q = $('#userSearch').val();
        var r = $('#roleFilter').val();
        var s = $('#userStatusFilter').val() || '';
        ajaxGet('../ajax/users.php?action=list&search=' + encodeURIComponent(q) + '&role=' + r + '&status=' + encodeURIComponent(s), function (data) {
            var html = '';
            if (!data.length) {
                html = '<tr><td colspan="8" class="text-center text-muted py-4">No users found.</td></tr>';
            } else {
                $.each(data, function (i, u) {
                    var delBtn = u.role !== 'admin'
                        ? '<button class="btn-icon btn-delete me-1" onclick="Users.del(' + u.id + ',' + jsArg(u.full_name) + ')">Delete</button>'
                        : '';
                    html += '<tr>' +
                        '<td class="text-muted tc-amount-sm">' + u.id + '</td>' +
                        '<td><strong>' + esc(u.full_name) + '</strong></td>' +
                        '<td class="tc-amount-sm">' + esc(u.username) + '</td>' +
                        '<td>' + esc(u.email || '—') + '</td>' +
                        '<td><span class="badge-pill badge-' + u.role + '">' + cap(u.role) + '</span></td>' +
                        '<td><span class="dot-' + u.status + '"></span>' + cap(u.status) + '</td>' +
                        '<td>' + esc(u.created_at) + '</td>' +
                        '<td>' +
                        '<button class="btn-icon btn-edit me-1" onclick="Users.edit(' + u.id + ')">Edit</button>' +
                        delBtn +
                        '<button class="btn-icon btn-view" onclick="Users.resetPw(' + u.id + ',' + jsArg(u.full_name) + ')">Reset PW</button>' +
                        '</td></tr>';
                });
            }
            $('#userTable tbody').html(html);
        });
    },

    available: [],
    setupRole: function () {
        var linked = !$('#userId').val() && $('#uRole').val() === 'user';
        $('#uCustomerRow').toggle(linked);
        $('#uFullName,#uEmail,#uContact').prop('readonly',linked);
        $('#uStatus').prop('disabled',linked);
        if (!linked && !$('#userId').val()) {
            $('#uCustomerId').val(''); $('#uCustomerDetails').text('');
            $('#uFullName,#uEmail,#uContact,#uUsername').val(''); $('#uStatus').val('active');
        }
    },
    pickCustomer: function () {
        var id=$('#uCustomerId').val(); var c=Users.available.find(x=>String(x.id)===id);
        $('#uFullName').val(c ? c.full_name : ''); $('#uEmail').val(c ? c.email : ''); $('#uContact').val(c ? c.contact : '');
        $('#uUsername').val(c ? c.account_no.toLowerCase() : ''); $('#uStatus').val(c ? c.status : 'active');
        $('#uCustomerDetails').text(c ? c.account_no+' | '+c.meter_no+' | '+c.address : '');
    },
    openAdd: function () {
        $('#userForm')[0].reset(); $('#userId').val(''); $('#uRole').prop('disabled',false).val('user');
        $('#uCustomerId').empty().append(new Option('Loading customers...','')); $('#uCustomerDetails').text('');
        Users.available=[]; Users.setupRole();
        $('#uPasswordRow,#uConfirmPasswordRow').show(); $('#userModalLabel').text('Add User');
        $('#uPassword-strength').remove();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('userModal')).show();
        setTimeout(function(){ buildPwIndicator('uPassword'); }, 50);
        ajaxGet('../ajax/users.php?action=available_customers',function(data){
            var select=$('#uCustomerId').empty().append(new Option('Select customer',''));
            if (!Array.isArray(data)) { SA.toast('error',data.message || 'Unable to load customers'); return; }
            Users.available=data;
            data.forEach(c=>select.append(new Option(c.full_name+' ('+c.account_no+')',String(c.id))));
            if (!data.length) $('#uCustomerDetails').text('No eligible unlinked customers. Import or add customers first.');
        });
    },
    edit: function (id) {
        Bills._lookupSeq=(Bills._lookupSeq||0)+1;
        ajaxGet('../ajax/users.php?action=get&id=' + id, function (u) {
            $('#userForm')[0].reset(); $('#userId').val(u.id); $('#uFullName').val(u.full_name);
            $('#uUsername').val(u.username); $('#uEmail').val(u.email); $('#uContact').val(u.contact);
            $('#uRole').val(u.role).prop('disabled',true); $('#uStatus').val(u.status);
            Users.setupRole(); $('#uPasswordRow,#uConfirmPasswordRow').hide();
            $('#userModalLabel').text('Edit User'); bootstrap.Modal.getOrCreateInstance(document.getElementById('userModal')).show();
        });
    },

    save: function () {
        var isAdd = !$('#userId').val();
        var pw = $('#uPassword').val();
        var cpw = $('#uConfirmPassword').val();
        // Validate password on add
        if (isAdd) {
            if (!pw) {
                SA.toast('error', 'Password is required.');
                return;
            }
            var pwErr = validatePasswordStrength(pw);
            if (pwErr) {
                SA.toast('error', pwErr);
                return;
            }
            if (pw !== cpw) {
                SA.toast('error', 'Passwords do not match.');
                return;
            }
        }
        var contact = $('#uContact').val().trim();
        if (isAdd && $('#uRole').val() === 'user' && !$('#uCustomerId').val()) { SA.toast('error','Select a customer first.'); return; }
        if (!$('#uFullName').val().trim()) {
            SA.toast('error', 'Full name is required.');
            return;
        }
        if (contact && !/^09\d{9}$/.test(contact)) {
            SA.toast('error', 'Contact number must start with \'09\' and be exactly 11 digits.');
            return;
        }
        var data = {
            action:    isAdd ? 'add' : 'edit',
            id:        $('#userId').val(),
            full_name: $('#uFullName').val().trim(),
            customer_id: $('#uCustomerId').val(),
            username:  $('#uUsername').val(),
            email:     $('#uEmail').val(),
            contact:   contact,
            role:      $('#uRole').val(),
            status:    $('#uStatus').val(),
            password:  pw,
        };
        ajax('../ajax/users.php', data, function (r) {
            if (r.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('userModal')).hide();
                SA.toast('success', r.message);
                Users.load();
            } else {
                SA.toast('error', r.message);
            }
        });
    },

    del: function (id, name) {
        SA.confirm('Delete user "' + name + '"?', function () {
            ajax('../ajax/users.php', { action: 'delete', id: id }, function (r) {
                SA.toast(r.status, r.message);
                if (r.status === 'success') Users.load();
            });
        });
    },

    resetPw: function (id, name) {
        $('#resetPwForm')[0].reset();
        $('#resetUserId').val(id);
        $('#resetPwModalLabel').text('Reset Password — ' + name);
        $('#resetPassword-strength').remove();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('resetPwModal')).show();
        setTimeout(function () { buildPwIndicator('resetPassword'); }, 50);
    },

    saveResetPw: function () {
        var pw  = $('#resetPassword').val();
        var cpw = $('#resetConfirmPassword').val();
        if (!pw) { SA.toast('error', 'New password is required.'); return; }
        var pwErr = validatePasswordStrength(pw);
        if (pwErr) { SA.toast('error', pwErr); return; }
        if (pw !== cpw) { SA.toast('error', 'Passwords do not match.'); return; }
        ajax('../ajax/users.php', { action: 'reset_password', id: $('#resetUserId').val(), new_password: pw }, function (r) {
            SA.toast(r.status, r.message);
            if (r.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('resetPwModal')).hide();
            }
        });
    },
};

var Profile = {
    init: function () {
        if (!$('#profileInfoForm').length) return;
        $('#saveInfoBtn').on('click', function () { Profile.saveInfo(); });
        $('#savePwBtn').on('click', function () { Profile.savePw(); });
        buildPwIndicator('newPw');
    },

    saveInfo: function () {
        var pContact = $('#pContact').val().trim();
        if (pContact && !/^09\d{9}$/.test(pContact)) {
            SA.toast('error', 'Contact number must start with \'09\' and be exactly 11 digits.');
            return;
        }
        ajax('../ajax/profile.php', {
            action:    'update_info',
            full_name: [
                $('#pFirstName').val().trim(),
                ($('#pMiddleName').val() || '').trim(),
                ($('#pLastName').val() || '').trim(),
                ($('#pSuffix').val() || '').trim()
            ].filter(Boolean).join(' '),
            email:     $('#pEmail').val(),
            contact:   pContact,
        }, function (r) {
            SA.toast(r.status, r.message);
        });
    },

    savePw: function () {
        if ($('#newPw').val() !== $('#confirmPw').val()) {
            SA.toast('error', 'Passwords do not match.');
            return;
        }
        var pwErr = validatePasswordStrength($('#newPw').val());
        if (pwErr) {
            SA.toast('error', pwErr);
            return;
        }
        ajax('../ajax/profile.php', {
            action:     'change_password',
            current_pw: $('#currentPw').val(),
            new_pw:     $('#newPw').val(),
        }, function (r) {
            SA.toast(r.status, r.message);
            if (r.status === 'success') $('#pwForm')[0].reset();
        });
    },
};

$(document).ready(function () {
    Customers.init();
    Bills.init();
    Payments.init();
    Users.init();
    Profile.init();
});

/* ─── MOBILE SIDEBAR TOGGLE ─────────────────────────── */
$(document).ready(function () {
    var $sidebar  = $('.sidebar');
    var $overlay  = $('#sidebarOverlay');
    var $toggle   = $('#sidebarToggle');

    function openSidebar() {
        $sidebar.addClass('open');
        $overlay.addClass('active');
        $('body').css('overflow', 'hidden');
    }
    function closeSidebar() {
        $sidebar.removeClass('open');
        $overlay.removeClass('active');
        $('body').css('overflow', '');
    }

    $toggle.on('click', function () {
        if ($sidebar.hasClass('open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    $overlay.on('click', closeSidebar);

    // Close sidebar when a nav link is tapped on mobile
    $sidebar.on('click', '.nav-link', function () {
        if (window.innerWidth <= 768) closeSidebar();
    });

    // Close on resize back to desktop
    $(window).on('resize', function () {
        if (window.innerWidth > 768) closeSidebar();
    });
});

// ── Logout Confirmation ──────────────────────────────────────────────────────
$(document).on('click', '#logoutBtn', function (e) {
    e.preventDefault();
    Swal.fire({
        title: 'Logging out?',
        text: 'Are you sure you want to log out?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d65d61',
        cancelButtonColor: '#70839a',
        confirmButtonText: 'Yes, log me out',
        cancelButtonText: 'Cancel',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = portalUrl('../logout.php');   // admin/ and user/ pages are both one level deep
        }
    });
});
