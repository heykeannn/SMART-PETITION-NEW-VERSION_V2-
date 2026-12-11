(() => {
  const dialog = document.getElementById('rateEditDialog');
  const form = document.getElementById('rateEditForm');
  if (!dialog || !form) return;

  const triggers = [...document.querySelectorAll('[data-edit-rate]')];
  const rateInput = document.getElementById('rateNewHourly');
  const reasonInput = document.getElementById('rateReason');
  const error = document.getElementById('rateModalError');
  let trigger = null;

  const openEditor = (button, draft = null) => {
    trigger = button;
    document.getElementById('rateFacultyId').value = button.dataset.facultyId;
    document.getElementById('rateInstructorName').textContent = button.dataset.name;
    document.getElementById('rateEmployeeNumber').textContent = `Employee No. ${button.dataset.employeeNumber}`;
    document.getElementById('rateDepartment').textContent = button.dataset.department;
    document.getElementById('rateRank').textContent = button.dataset.rank;
    document.getElementById('rateCurrent').textContent = button.dataset.rate === ''
      ? 'Not Set' : `₱${Number(button.dataset.rate).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    rateInput.value = draft?.rate ?? button.dataset.rate;
    reasonInput.value = draft?.reason ?? '';
    error.hidden = !draft;
    if (!draft) error.textContent = '';
    dialog.showModal();
    rateInput.focus();
  };

  triggers.forEach((button) => button.addEventListener('click', () => openEditor(button)));
  dialog.querySelectorAll('[data-close-rate]').forEach((button) => button.addEventListener('click', () => dialog.close()));
  dialog.addEventListener('close', () => trigger?.focus());
  form.addEventListener('submit', () => { document.getElementById('rateSaveButton').disabled = true; });

  const reopen = triggers.find((button) => button.dataset.facultyId === dialog.dataset.reopenFaculty);
  if (reopen) openEditor(reopen, {rate: dialog.dataset.reopenRate, reason: dialog.dataset.reopenReason});
})();
