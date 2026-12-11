(function () {
    'use strict';

    var form = document.getElementById('curriculumDocumentUploadForm');
    var input = document.getElementById('curriculumDocumentFile');
    var dropzone = document.getElementById('curriculumDocumentDropzone');
    var selected = document.querySelector('[data-document-selected]');
    var fileName = document.querySelector('[data-document-file-name]');
    var fileSize = document.querySelector('[data-document-file-size]');
    var remove = document.querySelector('[data-document-remove]');
    var loading = document.querySelector('[data-document-loading]');
    var submit = document.querySelector('[data-document-submit]');
    var confirmModal = document.querySelector('[data-import-confirm-modal]');
    var openConfirm = document.querySelector('[data-open-import-confirm]');
    var closeConfirmButtons = Array.prototype.slice.call(document.querySelectorAll('[data-close-import-confirm]'));
    var importForm = document.querySelector('.curriculum-document-import-confirm-form');
    var importSubmit = document.querySelector('[data-import-submit]');
    var bulkReview = document.querySelector('[data-document-bulk-review]');
    var bulkPrerequisites = document.querySelector('[data-document-bulk-prerequisites]');
    var bulkBlankReview = document.querySelector('[data-document-bulk-blanks]');
    var bulkSafeMappings = document.querySelector('[data-document-bulk-safe-mappings]');
    var showAttention = document.querySelector('[data-document-show-attention]');

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function showFile(file) {
        if (!selected || !fileName || !fileSize) return;
        fileName.textContent = file.name;
        fileSize.textContent = ' · ' + formatBytes(file.size);
        selected.hidden = false;
        if (dropzone) dropzone.classList.add('has-file');
    }

    function clearFile() {
        if (input) input.value = '';
        if (selected) selected.hidden = true;
        if (fileName) fileName.textContent = '';
        if (fileSize) fileSize.textContent = '';
        if (dropzone) dropzone.classList.remove('has-file');
    }

    if (form && input && !form.dataset.documentImportBound) {
        form.dataset.documentImportBound = 'true';
        input.addEventListener('change', function () {
            if (input.files && input.files[0]) showFile(input.files[0]);
        });
        if (dropzone) {
            dropzone.addEventListener('click', function (event) {
                if (event.target !== input) input.click();
            });
            dropzone.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    input.click();
                }
            });
            ['dragenter', 'dragover'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    dropzone.classList.add('is-dragging');
                });
            });
            ['dragleave', 'drop'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    dropzone.classList.remove('is-dragging');
                });
            });
            dropzone.addEventListener('drop', function (event) {
                var files = event.dataTransfer && event.dataTransfer.files;
                if (!files || !files.length) return;
                try { input.files = files; } catch (ignore) { return; }
                showFile(files[0]);
            });
        }
        if (remove) remove.addEventListener('click', clearFile);
        form.addEventListener('submit', function (event) {
            // The program autocomplete validates in an earlier submit handler.
            // Do not lock the upload button or show a spinner when that handler
            // rejected the form and the user still needs to select a program.
            if (event.defaultPrevented) return;
            var file = input.files && input.files[0];
            if (!file) {
                event.preventDefault();
                input.focus();
                return;
            }
            if (loading) loading.hidden = false;
            if (submit) submit.disabled = true;
        });
    }

    var filter = document.querySelector('[data-document-review-filter]');
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-document-record]'));
    var empty = document.querySelector('[data-document-filter-empty]');
    if (filter && rows.length && !filter.dataset.documentFilterBound) {
        filter.dataset.documentFilterBound = 'true';
        filter.addEventListener('change', function () {
            var shown = 0;
            rows.forEach(function (row) {
                var visible = filter.value === 'all' || row.getAttribute('data-review') === filter.value;
                row.hidden = !visible;
                if (visible) shown += 1;
            });
            if (empty) empty.hidden = shown !== 0;
        });
    }
    if (showAttention && filter) {
        showAttention.addEventListener('click', function () {
            filter.value = 'review';
            filter.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    if (bulkReview && rows.length) {
        bulkReview.addEventListener('click', function () {
            rows.forEach(function (row) {
                if (row.getAttribute('data-bulk-review-eligible') !== '1') return;
                var checkbox = row.querySelector('[data-review-record]');
                if (checkbox) checkbox.checked = true;
            });
        });
    }
    if (bulkPrerequisites) {
        bulkPrerequisites.addEventListener('click', function () {
            rows.forEach(function (row) {
                if (row.getAttribute('data-direct-prerequisite-eligible') !== '1') return;
                var selection = row.querySelector('[data-select-direct-prerequisite]');
                var confirmation = row.querySelector('input[name$="[confirm_prerequisites]"]');
                if (selection && selection.checked && confirmation) {
                    confirmation.checked = true;
                    selection.checked = false;
                }
            });
        });
    }
    if (bulkBlankReview) {
        bulkBlankReview.addEventListener('click', function () {
            rows.forEach(function (row) {
                if (row.getAttribute('data-requirement-type') !== 'blank_review') return;
                var reviewed = row.querySelector('[data-review-record]');
                var confirmation = row.querySelector('input[name$="[blank_requisite_reviewed]"]');
                if (reviewed && reviewed.checked && confirmation) confirmation.checked = true;
            });
        });
    }
    if (bulkSafeMappings) {
        bulkSafeMappings.addEventListener('click', function () {
            rows.forEach(function (row) {
                if (row.getAttribute('data-safe-mapping') !== '1') return;
                var reviewed = row.querySelector('[data-review-record]');
                if (reviewed) reviewed.checked = true;
            });
        });
    }

    if (confirmModal && openConfirm) {
        openConfirm.addEventListener('click', function () {
            if (typeof confirmModal.showModal === 'function') confirmModal.showModal();
            else confirmModal.setAttribute('open', 'open');
        });
        closeConfirmButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                if (typeof confirmModal.close === 'function') confirmModal.close();
                else confirmModal.removeAttribute('open');
            });
        });
    }
    if (importForm) importForm.addEventListener('submit', function () {
        if (importSubmit) {
            importSubmit.disabled = true;
            importSubmit.textContent = importSubmit.getAttribute('data-correction') === '1'
                ? 'Saving curriculum corrections…'
                : 'Importing curriculum…';
        }
    });
}());
