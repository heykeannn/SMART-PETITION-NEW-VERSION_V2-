(() => {
  const toggle = document.getElementById('toggleReturnReason');
  const form = document.getElementById('returnReasonPanel');
  const cancel = document.getElementById('cancelReturnReason');
  const reason = document.getElementById('returnReason');
  if (!toggle || !form || !cancel || !reason) return;

  const closeForm = () => {
    form.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    toggle.focus();
  };

  toggle.addEventListener('click', () => {
    const opening = form.hidden;
    form.hidden = !opening;
    toggle.setAttribute('aria-expanded', String(opening));
    if (opening) reason.focus();
  });
  cancel.addEventListener('click', closeForm);
})();
