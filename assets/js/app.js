/**
 * S-LECTURA - Politeknik Negeri Lampung
 * JavaScript Antarmuka & Utilitas Interaktif
 * File: assets/js/app.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Auto-dismiss flash alerts setelah 5 detik
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            bsAlert.close();
        }, 5000);
    });

    // 2. Dialog konfirmasi untuk aksi hapus (data-confirm)
    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('click', function (e) {
            const message = this.getAttribute('data-confirm') || 'Apakah Anda yakin ingin menghapus data ini?';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });

    // Validate constrained fields inline as users leave them, and again before submit.
    let feedbackId = 0;
    const getFieldFeedback = function (field) {
        const describedIds = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        const feedbackId = field.dataset.feedbackId || describedIds.find(function (id) {
            const element = document.getElementById(id);
            return element && element.hasAttribute('data-inline-feedback');
        });
        if (feedbackId) return document.getElementById(feedbackId);
        return Array.from(field.parentElement.querySelectorAll('[data-inline-feedback]')).find(function (feedback) {
            return feedback.dataset.owner === field.id;
        }) || null;
    };
    const clearFieldError = function (field) {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
        const feedback = getFieldFeedback(field);
        const currentFeedbackId = field.dataset.feedbackId || (feedback && feedback.dataset.owner === field.id ? feedback.id : '');
        if (feedback && feedback.dataset.owner === field.id) feedback.remove();
        if (currentFeedbackId) {
            const describedBy = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) {
                return id && id !== currentFeedbackId;
            });
            if (describedBy.length) field.setAttribute('aria-describedby', describedBy.join(' '));
            else field.removeAttribute('aria-describedby');
            delete field.dataset.feedbackId;
        }
        delete field.dataset.validationMessage;
    };
    const showFieldError = function (field, message) {
        field.classList.add('is-invalid');
        field.setAttribute('aria-invalid', 'true');
        let feedback = getFieldFeedback(field);
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback d-block';
            feedback.dataset.inlineFeedback = '';
            feedback.dataset.owner = field.id;
            feedback.id = field.dataset.feedbackId || 'fieldFeedback' + (++feedbackId);
            field.dataset.feedbackId = feedback.id;
            const describedBy = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (!describedBy.includes(feedback.id)) describedBy.push(feedback.id);
            field.setAttribute('aria-describedby', describedBy.join(' '));
            const anchor = field.closest('.input-group, .form-check') || field;
            anchor.insertAdjacentElement('afterend', feedback);
        }
        feedback.textContent = message;
    };
    const getFieldError = function (field) {
        if (field.dataset.serverInvalid === 'true') return field.dataset.validationMessage || getFieldFeedback(field)?.textContent || 'Periksa kembali isian ini.';
        if (field.name === 'jam_selesai') {
            const startField = field.form.querySelector('[name="jam_mulai"]');
            if (startField && startField.value && field.value && field.value <= startField.value) {
                return 'Jam selesai harus lebih akhir dari jam mulai.';
            }
        }
        if (field.name === 'password_konfirmasi') {
            const newPasswordField = field.form.querySelector('[name="password_baru"]');
            if (newPasswordField && field.value && field.value !== newPasswordField.value) {
                return 'Konfirmasi kata sandi baru tidak cocok.';
            }
        }
        if (field.validity.valid) return '';

        const label = Array.from(field.labels || [])
            .map(function (element) { return element.textContent.replace(/\s+/g, ' ').replace(/\(opsional\)/i, '').replace(/\*/g, '').trim(); })
            .find(Boolean) || 'Kolom ini';
        if (field.validity.valueMissing) {
            return field.tagName === 'SELECT' ? label + ' wajib dipilih.' : label + ' wajib diisi.';
        }
        if (field.validity.typeMismatch && field.type === 'email') {
            return 'Format email tidak valid. Contoh: nama@domain.com.';
        }
        if (field.validity.patternMismatch) {
            if (field.name === 'npm') return 'NPM hanya boleh berisi angka dan maksimal 8 digit.';
            if (field.name === 'nidn_nip') return 'NIDN/NIP hanya boleh berisi angka dan maksimal 18 digit.';
            return 'Format ' + label.toLowerCase() + ' tidak sesuai. Periksa kembali format yang diminta.';
        }
        if (field.validity.tooLong) return label + ' maksimal ' + field.maxLength + ' karakter.';
        if (field.validity.tooShort) return label + ' minimal ' + field.minLength + ' karakter.';
        if (field.validity.rangeUnderflow) return label + ' tidak boleh kurang dari ' + field.min + '.';
        if (field.validity.rangeOverflow) return label + ' tidak boleh lebih dari ' + field.max + '.';
        if (field.validity.stepMismatch || field.validity.badInput) return 'Masukkan ' + label.toLowerCase() + ' dengan format yang benar.';
        return 'Periksa kembali ' + label.toLowerCase() + '.';
    };
    const isSupportedField = function (field) {
        return field.matches('input, select, textarea')
            && !['hidden', 'submit', 'button', 'reset', 'image', 'search'].includes(field.type)
            && !field.readOnly;
    };
    const isEligibleField = function (field) {
        return isSupportedField(field)
            && !field.disabled
            && field.willValidate
            && field.getClientRects().length > 0;
    };
    document.querySelectorAll('form').forEach(function (form) {
        form.noValidate = true;
        const fields = Array.from(form.elements).filter(isSupportedField);
        const validateField = function (field) {
            if (!isEligibleField(field)) return true;
            const message = getFieldError(field);
            if (message) {
                showFieldError(field, message);
                return false;
            }
            if (field.dataset.serverInvalid !== 'true') clearFieldError(field);
            return true;
        };
        fields.forEach(function (field) {
            field.addEventListener('blur', function () {
                validateField(field);
                if (field.name === 'jam_mulai') {
                    const endField = form.querySelector('[name="jam_selesai"]');
                    if (endField && endField.value) validateField(endField);
                }
                if (field.name === 'password_baru') {
                    const confirmationField = form.querySelector('[name="password_konfirmasi"]');
                    if (confirmationField && confirmationField.value) validateField(confirmationField);
                }
            });
            ['input', 'change'].forEach(function (eventName) {
                field.addEventListener(eventName, function () {
                    delete field.dataset.serverInvalid;
                    delete field.dataset.validationMessage;
                    validateField(field);
                });
            });
        });
        form.addEventListener('submit', function (event) {
            const invalidFields = fields.filter(function (field) {
                return !validateField(field);
            });
            if (invalidFields.length) {
                event.preventDefault();
                invalidFields[0].focus();
            }
        });
        form.addEventListener('reset', function () {
            window.setTimeout(function () {
                fields.forEach(clearFieldError);
            }, 0);
        });
    });

    // 4. Filter instan kartu dosen di sisi klien (jika elemen tersedia)
    const searchInput = document.getElementById('searchLecturerInput');
    const prodiFilter = document.getElementById('filterProdiSelect');
    const statusFilter = document.getElementById('filterStatusSelect');
    const lecturerCards = document.querySelectorAll('.lecturer-card-item');

    function applyFilters() {
        if (!lecturerCards.length) return;

        const searchVal = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const prodiVal = prodiFilter ? prodiFilter.value : '';
        const statusVal = statusFilter ? statusFilter.value : '';

        let visibleCount = 0;

        lecturerCards.forEach(function (card) {
            const name = (card.getAttribute('data-name') || '').toLowerCase();
            const prodi = card.getAttribute('data-prodi') || '';
            const status = card.getAttribute('data-status') || '';
            const keahlian = (card.getAttribute('data-keahlian') || '').toLowerCase();

            const matchSearch = !searchVal || name.includes(searchVal) || keahlian.includes(searchVal);
            const matchProdi = !prodiVal || prodi === prodiVal;
            const matchStatus = !statusVal || status === statusVal;

            if (matchSearch && matchProdi && matchStatus) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        const emptyMessage = document.getElementById('noResultsMessage');
        if (emptyMessage) {
            emptyMessage.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (searchInput) searchInput.addEventListener('input', applyFilters);
    if (prodiFilter) prodiFilter.addEventListener('change', applyFilters);
    if (statusFilter) statusFilter.addEventListener('change', applyFilters);
});

