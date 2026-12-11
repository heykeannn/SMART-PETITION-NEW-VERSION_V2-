document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('gcashPaymentModal');
    if (!modal) return;
    const status = document.getElementById('gcashModalStatus');
    const image = document.getElementById('gcashQrImage');
    const download = document.getElementById('gcashDownloadQr');
    const referenceInput = document.getElementById('gcashTransactionReference');
    const receiptInput = document.getElementById('gcashPaymentReceipt');
    const validateButton = document.getElementById('gcashValidatePayment');
    const validationResult = document.getElementById('gcashValidationResult');
    const submitButton = document.getElementById('gcashSubmitPayment');
    const paymentForm = document.getElementById('gcashPaymentForm');
    const successPanel = document.getElementById('gcashSuccess');
    const successMessage = document.getElementById('gcashSuccessMessage');
    const successReference = document.getElementById('gcashSuccessReference');
    const successView = document.getElementById('gcashSuccessView');
    const validationNote = document.getElementById('gcashValidationNote');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const setText = (id, value) => { document.getElementById(id).textContent = value; };
    let requestNumber = 0;
    let activeRequest = null;
    let assessmentId = null;
    let validationNumber = 0;
    let validationRequest = null;
    let validationToken = null;
    let validating = false;
    let submitting = false;
    let submissionSaved = false;

    const setValidation = (message = '', state = '') => {
        validationResult.textContent = message;
        validationResult.className = 'gcash_validation' + (state ? ' ' + state : '');
        validationResult.hidden = message === '';
    };
    const canValidate = () => Boolean(assessmentId && !referenceInput.disabled && !receiptInput.disabled
        && referenceInput.value.trim() !== '' && receiptInput.files.length > 0);
    const refreshValidateButton = () => {
        validateButton.disabled = validating || !canValidate();
        if (!validating) validateButton.textContent = 'Validate Receipt';
    };
    const invalidateValidation = (message = '') => {
        validationNumber++;
        validationRequest?.abort();
        validationRequest = null;
        validating = false;
        validateButton.textContent = 'Validate Receipt';
        validationToken = null;
        submitButton.disabled = true;
        submitButton.textContent = 'Submit Payment';
        if (message) setValidation(message);
        refreshValidateButton();
    };
    const resetModal = () => {
        setText('gcashPetitionReference', '—');
        setText('gcashSubject', '—');
        setText('gcashAmount', '—');
        setText('gcashAccountNumber', '—');
        image.hidden = true;
        image.removeAttribute('src');
        download.hidden = true;
        download.removeAttribute('href');
        referenceInput.value = '';
        receiptInput.value = '';
        referenceInput.disabled = true;
        receiptInput.disabled = true;
        validating = false;
        submitting = false;
        submissionSaved = false;
        paymentForm.hidden = false;
        successPanel.hidden = true;
        successView.removeAttribute('href');
        submitButton.hidden = false;
        validationNote.hidden = false;
        invalidateValidation();
        setValidation();
        validateButton.disabled = true;
    };

    document.querySelectorAll('[data-gcash-assessment-id]').forEach(button => {
        button.addEventListener('click', async () => {
            const currentRequest = ++requestNumber;
            activeRequest?.abort();
            activeRequest = new AbortController();
            assessmentId = button.dataset.gcashAssessmentId;
            resetModal();
            status.textContent = 'Loading payment details…';
            status.className = 'gcash_modal_status';
            modal.showModal();
            try {
                const response = await fetch(appPath('/student/gcash_payment_details.php') + '?assessment_id=' + encodeURIComponent(assessmentId), {
                    credentials: 'same-origin', headers: {'Accept': 'application/json'}, cache: 'no-store', signal: activeRequest.signal
                });
                const details = await response.json();
                if (currentRequest !== requestNumber) return;
                if (!response.ok) throw new Error(details.error || 'Payment details could not be loaded.');
                setText('gcashPetitionReference', details.reference);
                setText('gcashSubject', details.subject);
                setText('gcashAmount', '₱' + Number(details.amount_to_pay).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                if (!details.gcash_available || !details.qr_url || !details.gcash_account_number) {
                    status.textContent = 'GCash payment is currently unavailable. The QR image and account number have not been configured.';
                    status.className = 'gcash_modal_status is_error';
                    return;
                }
                setText('gcashAccountNumber', details.gcash_account_number);
                image.src = details.qr_url + '?v=' + Date.now();
                image.hidden = false;
                download.href = details.qr_url + '?download=1';
                download.hidden = false;
                referenceInput.disabled = false;
                receiptInput.disabled = false;
                status.textContent = 'Confirm the petition and exact amount before paying through GCash.';
                refreshValidateButton();
            } catch (error) {
                if (currentRequest !== requestNumber) return;
                status.textContent = error.message || 'Payment details could not be loaded.';
                status.className = 'gcash_modal_status is_error';
            }
        });
    });

    referenceInput.addEventListener('input', () => {
        invalidateValidation(validationToken || !validationResult.hidden ? 'Receipt or reference changed. Validate again.' : '');
    });
    receiptInput.addEventListener('change', () => {
        invalidateValidation(validationToken || !validationResult.hidden ? 'Receipt or reference changed. Validate again.' : '');
    });

    validateButton.addEventListener('click', async () => {
        if (validating || !canValidate()) return;
        const reference = referenceInput.value.trim();
        if (!/^[0-9]{13}$/.test(reference.replace(/[\s-]+/g, ''))) {
            invalidateValidation('Enter the complete 13-digit GCash transaction reference number.');
            setValidation('Enter the complete 13-digit GCash transaction reference number.', 'is_error');
            referenceInput.focus();
            return;
        }
        validating = true;
        validationToken = null;
        submitButton.disabled = true;
        const currentValidation = ++validationNumber;
        validationRequest?.abort();
        validationRequest = new AbortController();
        validateButton.disabled = true;
        validateButton.textContent = 'Validating…';
        setValidation('Checking the receipt with the local OCR service…');
        const data = new FormData();
        data.append('csrf', csrf);
        data.append('action', 'validate');
        data.append('assessment_id', assessmentId);
        data.append('reference', reference);
        data.append('receipt', receiptInput.files[0]);
        try {
            const response = await fetch(appPath('/student/gcash_validate_payment.php'), {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: {'Accept': 'application/json'}, signal: validationRequest.signal
            });
            const details = await response.json().catch(() => ({}));
            if (currentValidation !== validationNumber) return;
            if (!response.ok || !details.ok) {
                setValidation(details.message || 'The receipt could not be validated.', 'is_error');
                return;
            }
            validationToken = details.token;
            submitButton.disabled = false;
            setValidation('Reference matched. Receipt details are validated; this does not confirm that money was received.', 'is_valid');
        } catch (error) {
            if (currentValidation !== validationNumber) return;
            setValidation(error.message || 'The receipt could not be validated.', 'is_error');
        } finally {
            if (currentValidation === validationNumber) {
                validating = false;
                validateButton.textContent = 'Validate Receipt';
                refreshValidateButton();
            }
        }
    });

    submitButton.addEventListener('click', async () => {
        if (!validationToken || validating || submitting || !receiptInput.files.length) return;
        submitting = true;
        submitButton.disabled = true;
        submitButton.textContent = 'Submitting…';
        validateButton.disabled = true;
        setValidation('Recording your payment for verification…');
        const data = new FormData();
        data.append('csrf', csrf);
        data.append('action', 'submit');
        data.append('assessment_id', assessmentId);
        data.append('reference', referenceInput.value.trim());
        data.append('token', validationToken);
        data.append('receipt', receiptInput.files[0]);
        try {
            const response = await fetch(appPath('/student/gcash_validate_payment.php'), {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: {'Accept': 'application/json'}
            });
            const details = await response.json().catch(() => ({}));
            if (!response.ok || !details.ok) {
                submitting = false;
                invalidateValidation(details.message || 'The payment could not be submitted. Validate the receipt and try again.');
                return;
            }
            submissionSaved = true;
            validationToken = null;
            paymentForm.hidden = true;
            submitButton.hidden = true;
            validationNote.hidden = true;
            setValidation();
            successMessage.textContent = details.already_submitted
                ? 'This payment was already on file. No duplicate payment was recorded.'
                : 'Your GCash reference and receipt were saved. The Cashier will verify this payment.';
            successReference.textContent = 'Reference ' + details.reference
                + ' · ₱' + Number(details.amount).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            successView.href = details.status_url;
            successPanel.hidden = false;
            status.textContent = 'Payment submitted. Status: Pending Verification.';
            status.className = 'gcash_modal_status';
            if (!modal.open) window.location.reload();
        } catch (error) {
            submitting = false;
            invalidateValidation(error.message || 'The payment could not be submitted. Validate the receipt and try again.');
        } finally {
            submitting = false;
            submitButton.textContent = 'Submit Payment';
        }
    });

    image.addEventListener('error', () => {
        image.hidden = true;
        download.hidden = true;
        status.textContent = 'GCash payment is currently unavailable. The QR image could not be loaded.';
        status.className = 'gcash_modal_status is_error';
        referenceInput.disabled = true;
        receiptInput.disabled = true;
        invalidateValidation();
        setValidation();
        refreshValidateButton();
    });
    modal.addEventListener('close', () => {
        requestNumber++;
        activeRequest?.abort();
        invalidateValidation();
        setValidation();
        validating = false;
        submitting = false;
        if (submissionSaved) window.location.reload();
    });
    document.getElementById('gcashSuccessDone').addEventListener('click', () => modal.close());
    document.getElementById('gcashClose').addEventListener('click', () => modal.close());
    modal.addEventListener('click', event => { if (event.target === modal) modal.close(); });
});
