(() => {
  const dialog = document.getElementById('mayaConfirm');
  if (!dialog) return;
  const money = value => `₱${Number(value).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
  document.querySelectorAll('.btn_pay[data-assessment]').forEach(button => button.addEventListener('click', () => {
    document.getElementById('mayaAssessment').value = button.dataset.assessment;
    document.getElementById('mayaPetitionReference').textContent = button.dataset.reference;
    document.getElementById('mayaSubject').textContent = `${button.dataset.code} — ${button.dataset.title}`;
    document.getElementById('mayaShare').textContent = money(button.dataset.share);
    document.getElementById('mayaBalance').textContent = money(button.dataset.balance);
    document.getElementById('mayaTotal').textContent = money(button.dataset.balance);
    dialog.showModal();
  }));
  document.getElementById('mayaCancel').addEventListener('click', () => dialog.close());
  document.getElementById('mayaForm').addEventListener('submit', () => {
    const button = document.getElementById('mayaProceed');
    button.disabled = true;
    button.textContent = 'Creating secure Maya checkout…';
    button.setAttribute('aria-busy', 'true');
  });
})();
