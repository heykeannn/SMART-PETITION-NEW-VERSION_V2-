(() => {
  const dialog = document.getElementById('hitpayConfirm');
  if (!dialog) return;
  const money = value => `₱${Number(value).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
  document.querySelectorAll('.btn_pay[data-assessment]').forEach(button => button.addEventListener('click', () => {
    document.getElementById('hitpayAssessment').value = button.dataset.assessment;
    document.getElementById('hpReference').textContent = button.dataset.reference;
    document.getElementById('hpSubject').textContent = `${button.dataset.code} — ${button.dataset.title}`;
    document.getElementById('hpShare').textContent = money(button.dataset.share);
    document.getElementById('hpBalance').textContent = money(button.dataset.balance);
    document.getElementById('hpTotal').textContent = money(button.dataset.balance);
    dialog.showModal();
  }));
  document.getElementById('hitpayCancel').addEventListener('click', () => dialog.close());
  document.getElementById('hitpayForm').addEventListener('submit', event => {
    const button = document.getElementById('hitpayProceed');
    button.disabled = true;
    button.textContent = 'Creating secure checkout…';
    button.setAttribute('aria-busy', 'true');
  });
})();
