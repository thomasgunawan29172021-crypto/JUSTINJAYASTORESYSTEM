(function () {
    'use strict';

    var forms = Array.prototype.slice.call(document.querySelectorAll('[data-payroll-entry-form]'));
    if (!forms.length) return;

    var isFinishing = false;

    function digits(value) {
        return String(value || '').replace(/[^0-9]/g, '').replace(/^0+(?=\d)/, '');
    }

    function numberField(form, name) {
        var input = form.elements.namedItem(name);
        return input ? Number(digits(input.value)) || 0 : 0;
    }

    function rupiah(value) {
        var number = Math.trunc(Number(value) || 0);
        var sign = number < 0 ? '-' : '';
        return 'Rp ' + sign + String(Math.abs(number)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function signedRupiah(value, sign) {
        return sign + ' ' + rupiah(Math.abs(Number(value) || 0));
    }

    function setText(form, selector, value) {
        var element = form.querySelector(selector);
        if (element) element.textContent = value;
    }

    function renderOtherDeductions(form) {
        var container = form.querySelector('[data-payroll-other-breakdown]');
        if (!container) return;

        var fragment = document.createDocumentFragment();
        form.querySelectorAll('[data-deduction-row]').forEach(function (row) {
            var labelInput = row.querySelector('[name="deduction_labels[]"]');
            var amountInput = row.querySelector('[name="deduction_amounts[]"]');
            var item = document.createElement('div');
            var label = document.createElement('span');
            var amount = document.createElement('b');

            item.className = 'payroll-breakdown-row text-sm';
            item.setAttribute('data-payroll-other-row', '');
            label.className = 'payroll-breakdown-label';
            label.textContent = String(labelInput ? labelInput.value : '').trim() || 'Potongan lain';
            amount.className = 'payroll-breakdown-value payroll-breakdown-negative';
            amount.textContent = signedRupiah(amountInput ? Number(digits(amountInput.value)) : 0, '−');
            item.appendChild(label);
            item.appendChild(amount);
            fragment.appendChild(item);
        });

        container.replaceChildren(fragment);
    }

    function calculate(form, updateGrandTotal) {
        var baseSalary = numberField(form, 'base_salary');
        var diligence = numberField(form, 'diligence_pay');
        var overtime = numberField(form, 'overtime_pay');
        var incentive = numberField(form, 'incentive_pay');
        var offDays = numberField(form, 'off_days');
        var specialOffRate = numberField(form, 'off_deduction_rate');
        var offRate = specialOffRate > 0 ? specialOffRate : Number(form.dataset.defaultOffDeduction || 0);
        var excessOff = Math.max(0, offDays - Number(form.dataset.freeOffDays || 0));
        var offDeduction = excessOff * offRate;
        var diligenceForfeited = form.dataset.forfeitDiligence === '1' && excessOff > 0;
        var diligenceReceived = diligenceForfeited ? 0 : diligence;
        var otherDeductions = 0;

        form.querySelectorAll('[name="deduction_amounts[]"]').forEach(function (input) {
            otherDeductions += Number(digits(input.value)) || 0;
        });

        var debtDeduction = Math.min(numberField(form, 'debt_deduction'), Number(form.dataset.debtBefore || 0));
        var debtAfter = Math.max(0, Number(form.dataset.debtBefore || 0) - debtDeduction);
        var payable = baseSalary + diligenceReceived + overtime + incentive - offDeduction;
        var net = payable - otherDeductions - debtDeduction;
        form._payrollCalculation = { payable: payable, net: net };

        setText(form, '[data-payroll-base]', rupiah(baseSalary));
        setText(form, '[data-payroll-diligence]', signedRupiah(diligenceReceived, '+'));
        setText(form, '[data-payroll-overtime]', signedRupiah(overtime, '+'));
        setText(form, '[data-payroll-incentive]', signedRupiah(incentive, '+'));
        setText(form, '[data-payroll-off-formula]', '(' + excessOff + ' × ' + rupiah(offRate) + ')');
        setText(form, '[data-payroll-off-deduction]', signedRupiah(offDeduction, '−'));
        setText(form, '[data-payroll-payable]', rupiah(payable));
        setText(form, '[data-payroll-debt-deduction]', signedRupiah(debtDeduction, '−'));
        setText(form, '[data-payroll-debt-after]', rupiah(debtAfter));
        setText(form, '[data-payroll-diligence-note]', diligenceForfeited ? '(hangus, off melebihi jatah)' : '');
        renderOtherDeductions(form);

        var netElement = form.querySelector('[data-payroll-net]');
        netElement.textContent = rupiah(net);
        netElement.classList.toggle('payroll-breakdown-negative', net < 0);
        netElement.classList.toggle('payroll-breakdown-positive', net >= 0);
        form.querySelector('[data-payroll-negative]').classList.toggle('hidden', net >= 0);

        var target = form.dataset.target;
        var nameInput = form.elements.namedItem('payroll_name');
        var name = String(nameInput ? nameInput.value : '').trim() || 'Tanpa nama';
        var cardName = form.closest('[data-payroll-employee-card]').querySelector('[data-payroll-card-name]');
        if (cardName) cardName.textContent = name;

        document.querySelectorAll('[data-payroll-nav-name="' + target + '"]').forEach(function (element) {
            element.textContent = name;
        });
        document.querySelectorAll('[data-payroll-nav-net="' + target + '"]').forEach(function (element) {
            element.textContent = rupiah(net);
            element.classList.toggle('text-rose-600', net < 0);
            element.classList.toggle('text-slate-500', net >= 0);
        });

        if (updateGrandTotal !== false) updateTotals();
    }

    function updateTotals() {
        var totalPayable = 0;
        var totalNet = 0;

        forms.forEach(function (form) {
            if (!form._payrollCalculation) calculate(form, false);
            totalPayable += form._payrollCalculation.payable;
            totalNet += form._payrollCalculation.net;
        });

        document.querySelectorAll('[data-payroll-total-payable]').forEach(function (element) {
            element.textContent = rupiah(totalPayable);
        });
        document.querySelectorAll('[data-payroll-total-net]').forEach(function (element) {
            element.textContent = rupiah(totalNet);
        });
    }

    function setStatus(form, state, copy) {
        var status = form.querySelector('[data-payroll-save-status]');
        if (!status) return;

        var dot = status.firstElementChild;
        var text = status.querySelector('[data-payroll-save-copy]');
        var styles = {
            saved: ['text-emerald-700', 'bg-emerald-500'],
            dirty: ['text-amber-700', 'bg-amber-500'],
            saving: ['text-sky-700', 'bg-sky-500'],
            error: ['text-rose-700', 'bg-rose-500']
        };
        var selected = styles[state] || styles.saved;

        status.classList.remove('text-emerald-700', 'text-amber-700', 'text-sky-700', 'text-rose-700');
        dot.classList.remove('bg-emerald-500', 'bg-amber-500', 'bg-sky-500', 'bg-rose-500', 'animate-pulse');
        status.classList.add(selected[0]);
        dot.classList.add(selected[1]);
        if (state === 'saving') dot.classList.add('animate-pulse');
        text.textContent = copy;
    }

    function payload(form) {
        var moneyNames = {};
        var normalized = new FormData();

        form.querySelectorAll('[data-money][name]').forEach(function (input) {
            moneyNames[input.name] = true;
        });
        new FormData(form).forEach(function (value, key) {
            normalized.append(key, moneyNames[key] ? digits(value) : value);
        });

        return normalized;
    }

    function signature(formData) {
        var values = [];
        formData.forEach(function (value, key) { values.push([key, String(value)]); });
        return JSON.stringify(values);
    }

    function errorMessage(response, body) {
        if (body && body.errors) {
            var first = Object.keys(body.errors)[0];
            if (first && body.errors[first][0]) return body.errors[first][0];
        }
        return body && body.message ? body.message : 'Data gagal disimpan (HTTP ' + response.status + ').';
    }

    function save(form) {
        window.clearTimeout(form._payrollSaveTimer);
        form._payrollSaveTimer = null;

        if (form._payrollSaving) {
            return form._payrollSaving.then(function () {
                return form.dataset.dirty === '1' ? save(form) : true;
            });
        }
        if (form.dataset.dirty !== '1') return Promise.resolve(true);

        var requestPayload = payload(form);
        var requestSignature = signature(requestPayload);
        setStatus(form, 'saving', 'Menyimpan…');

        form._payrollSaving = fetch(form.action, {
            method: 'POST',
            body: requestPayload,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (body) {
                if (!response.ok) throw new Error(errorMessage(response, body));
                return body;
            });
        }).then(function (body) {
            if (signature(payload(form)) === requestSignature) {
                form.dataset.dirty = '0';
                setStatus(form, 'saved', 'Tersimpan otomatis · ' + (body.saved_at || 'sekarang'));
            } else {
                form.dataset.dirty = '1';
                setStatus(form, 'dirty', 'Ada perubahan baru…');
                scheduleSave(form);
            }
            return body;
        }).catch(function (error) {
            form.dataset.dirty = '1';
            setStatus(form, 'error', 'Gagal: ' + error.message);
            throw error;
        }).finally(function () {
            form._payrollSaving = null;
        });

        return form._payrollSaving;
    }

    function scheduleSave(form) {
        window.clearTimeout(form._payrollSaveTimer);
        form._payrollSaveTimer = window.setTimeout(function () {
            save(form).catch(function () {});
        }, 800);
    }

    function changed(form) {
        if (!form) return;
        calculate(form);
        form.dataset.dirty = '1';
        setStatus(form, 'dirty', 'Belum disimpan…');
        scheduleSave(form);
    }

    forms.forEach(function (form) {
        form.dataset.dirty = '0';
        calculate(form, false);
    });
    updateTotals();

    document.addEventListener('input', function (event) {
        var form = event.target.closest('[data-payroll-entry-form]');
        if (form) changed(form);
    });

    document.addEventListener('click', function (event) {
        var control = event.target.closest('[data-add-deduction], [data-remove-deduction]');
        if (!control) return;
        var form = control.closest('[data-payroll-entry-form]');
        window.setTimeout(function () { changed(form); }, 0);
    }, true);

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (form.matches('[data-payroll-entry-form]')) {
            event.preventDefault();
            form.dataset.dirty = '1';
            save(form).catch(function (error) { window.alert(error.message); });
            return;
        }

        if (form.matches('[data-payroll-publish-form]')) {
            event.preventDefault();
            if (!window.confirm(form.dataset.confirm)) return;

            var entryForm = document.getElementById(form.dataset.entryForm);
            var publishButton = form.querySelector('[data-payroll-publish-button]');
            publishButton.disabled = true;
            publishButton.textContent = 'Menyimpan…';
            window.clearTimeout(entryForm._payrollSaveTimer);

            save(entryForm).then(function () {
                publishButton.textContent = 'Menerbitkan…';
                HTMLFormElement.prototype.submit.call(form);
            }).catch(function (error) {
                publishButton.disabled = false;
                publishButton.textContent = 'Terbitkan revisi';
                window.alert('Revisi belum diterbitkan karena data gagal disimpan.\n\n' + error.message);
            });
            return;
        }

        if (!form.matches('[data-payroll-finish-form]')) return;
        event.preventDefault();
        if (!window.confirm(form.dataset.confirm)) return;

        var button = form.querySelector('[data-payroll-finish-button]');
        button.disabled = true;
        button.textContent = 'Menyimpan semua…';

        Promise.all(forms.map(function (entryForm) {
            window.clearTimeout(entryForm._payrollSaveTimer);
            return save(entryForm);
        })).then(function () {
            isFinishing = true;
            button.textContent = 'Membuat backup…';
            form.submit();
        }).catch(function (error) {
            button.disabled = false;
            button.textContent = '✓ Selesai Gajian';
            window.alert('Gajian belum ditutup karena ada data yang gagal disimpan.\n\n' + error.message);
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (isFinishing) return;
        var pending = forms.some(function (form) {
            return form.dataset.dirty === '1' || Boolean(form._payrollSaving);
        });
        if (!pending) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();
