(() => {
  const managementDialogs = [...document.querySelectorAll('[data-subject-management-dialog]')];
  const returnKey = `subjectManagementReturn:${window.subjectManagementData?.offering_preference_user}`;
  let activeManagement = null;
  let submitting = false;
  let prerequisiteDirty = () => false;
  let pendingReturn = null;
  try { pendingReturn = JSON.parse(sessionStorage.getItem(returnKey) || 'null'); sessionStorage.removeItem(returnKey); } catch (_) { /* Optional return state. */ }
  const offeringValues = (form) => ({...Object.fromEntries(['subject_code', 'subject_title', 'academic_units', 'lecture_hours', 'laboratory_hours', 'subject_status', 'semester_id', 'year_level', 'accepts_petitions', 'is_regular_offered', 'min_petitioners'].filter((key) => form.elements[key]).map((key) => [key, form.elements[key].value])),create_new_identity: Boolean(form.elements.create_new_identity?.checked)});
  const termSettings = (values) => Object.fromEntries(['year_level', 'accepts_petitions', 'is_regular_offered', 'min_petitioners'].filter((key) => key in values).map((key) => [key, values[key]]));
  const restoreValues = (form, values) => { for (const [key, value] of Object.entries(values)) if (form.elements[key]) { if (key === 'create_new_identity') form.elements[key].checked = value; else form.elements[key].value = value; } };
  const offeringDirty = (modal) => {
    const form = modal?.querySelector('[data-offering-form]');
    return Boolean(form && form.dataset.savedValues && JSON.stringify(offeringValues(form)) !== form.dataset.savedValues);
  };
  const rememberView = (modal) => {
    if (!modal) return;
    const location = new URL(window.location.href);
    location.searchParams.set('identity_id', modal.dataset.subjectManagementDialog);
    location.searchParams.set('semester_id', modal.querySelector('[data-offering-form]')?.elements.semester_id.value || '');
    location.searchParams.set('ui_tab', modal.dataset.activeTab || 'details');
    location.searchParams.set('manage', modal.open ? '1' : '0');
    window.history.replaceState(null, '', location);
  };
  const activateTab = (modal, key, focus = false) => {
    if (!['details', 'batches', 'prerequisites'].includes(key)) key = 'details';
    modal.dataset.activeTab = key;
    modal.querySelectorAll('[data-subject-tab]').forEach((tab) => {
      const current = tab.dataset.subjectTab === key;
      tab.setAttribute('aria-selected', String(current)); tab.tabIndex = current ? 0 : -1;
      if (current && focus) tab.focus();
    });
    modal.querySelectorAll('[data-subject-panel]').forEach((panel) => { panel.hidden = panel.dataset.subjectPanel !== key; });
    if (modal.open) rememberView(modal);
  };
  const closeManagement = (modal) => {
    if (offeringDirty(modal) && !window.confirm('Discard unsaved Subject Details changes and close Manage Subject?')) return;
    // Restore the last committed values when discarding, so reopening cannot show a false saved value.
    if (offeringDirty(modal)) {
      const form = modal.querySelector('[data-offering-form]');
      restoreValues(form, JSON.parse(form.dataset.savedValues));
      modal.querySelector('[data-unsaved-indicator]').hidden = true;
    }
    modal.close(); rememberView(modal); activeManagement = null;
    document.querySelector(`[data-manage-subject="${modal.dataset.subjectManagementDialog}"]`)?.focus();
  };
  const openManagement = (id, tab = 'details') => {
    const modal = managementDialogs.find((item) => item.dataset.subjectManagementDialog === String(id));
    if (!modal) return;
    activeManagement = modal; activateTab(modal, tab); modal.showModal(); rememberView(modal);
  };
  managementDialogs.forEach((modal) => {
    modal.querySelectorAll('[data-close-subject]').forEach((button) => button.addEventListener('click', () => closeManagement(modal)));
    modal.addEventListener('cancel', (event) => { event.preventDefault(); closeManagement(modal); });
    modal.addEventListener('click', (event) => {
      const bounds = modal.getBoundingClientRect();
      if (event.target === modal && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeManagement(modal);
    });
    modal.querySelectorAll('[data-subject-tab]').forEach((tab, index, tabs) => {
      tab.addEventListener('click', () => activateTab(modal, tab.dataset.subjectTab));
      tab.addEventListener('keydown', (event) => {
        let next = index;
        if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
        else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = tabs.length - 1;
        else return;
        event.preventDefault(); activateTab(modal, tabs[next].dataset.subjectTab, true);
      });
    });
    modal.querySelector('[data-change-term]')?.addEventListener('click', () => { activateTab(modal, 'details'); modal.querySelector('[name=semester_id]').focus(); });
  });
  document.querySelectorAll('[data-manage-subject]').forEach((button) => button.addEventListener('click', () => openManagement(button.dataset.manageSubject)));
  const activePetitionDialog = document.getElementById('activePetitionDialog');
  if (activePetitionDialog) {
    const activePetitionForm = document.getElementById('activePetitionForm');
    const actionInput = document.getElementById('activePetitionAction');
    const subjectInput = document.getElementById('activePetitionSubject');
    const subjectLabel = document.getElementById('activePetitionSubjectLabel');
    const title = document.getElementById('activePetitionTitle');
    const intro = document.getElementById('activePetitionIntro');
    const effect = document.getElementById('activePetitionEffect');
    const note = document.getElementById('activePetitionNote');
    const confirmButton = document.getElementById('activePetitionConfirm');
    const copy = {
      open: {
        title: 'Open subject for petitions?',
        intro: 'This makes the canonical subject available to eligible students in the selected program.',
        effect: 'Students can find and select this subject once their eligibility and the global petition window allow it.',
        note: 'A current-term petition offering and an authorized open batch will be created or reused. Academic eligibility and prerequisite checks still apply.',
        confirm: 'Open Subject',
      },
      reopen: {
        title: 'Reopen subject for petitions?',
        intro: 'This restores the canonical subject to the student petition picker.',
        effect: 'Students can select the subject again after the existing eligibility and window checks.',
        note: 'The existing current-term offering and batch are reused. Historical petitions and batches are not modified.',
        confirm: 'Reopen Subject',
      },
      close: {
        title: 'Close subject for petitions?',
        intro: 'This removes the canonical subject from new student selections.',
        effect: 'The subject disappears from student search and new direct submissions are rejected.',
        note: 'Existing petitions, batches, evidence, and approvals remain unchanged and continue through their workflow.',
        confirm: 'Close Subject',
      },
    };
    let activePetitionTrigger = null;
    const closeActivePetition = () => {
      activePetitionDialog.close();
      activePetitionTrigger?.focus();
      activePetitionTrigger = null;
    };
    document.querySelectorAll('[data-active-petition-action]').forEach((button) => button.addEventListener('click', () => {
      if (offeringDirty(activeManagement) && !window.confirm('Discard unsaved Subject Details changes and change petition availability?')) return;
      const action = button.dataset.activePetitionAction;
      const content = copy[action] || copy.open;
      activePetitionTrigger = button;
      actionInput.value = action;
      subjectInput.value = button.dataset.subjectId;
      subjectLabel.textContent = button.dataset.subjectLabel || 'Selected subject';
      title.textContent = content.title;
      intro.textContent = content.intro;
      effect.textContent = content.effect;
      note.textContent = content.note;
      confirmButton.textContent = content.confirm;
      confirmButton.classList.toggle('danger-action', action === 'close');
      activePetitionDialog.showModal();
      confirmButton.focus();
    }));
    activePetitionDialog.querySelectorAll('[data-close-active-petition]').forEach((button) => button.addEventListener('click', closeActivePetition));
    activePetitionDialog.addEventListener('cancel', (event) => { event.preventDefault(); closeActivePetition(); });
    activePetitionDialog.addEventListener('click', (event) => {
      const bounds = activePetitionDialog.getBoundingClientRect();
      if (event.target === activePetitionDialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeActivePetition();
    });
    activePetitionForm.addEventListener('submit', () => { submitting = true; });
  }
  window.addEventListener('beforeunload', (event) => {
    if (!submitting && (offeringDirty(activeManagement) || prerequisiteDirty())) { event.preventDefault(); event.returnValue = ''; }
  });
  document.querySelectorAll('[data-offering-form]').forEach((offeringForm) => {
    const identityId = offeringForm.dataset.offeringForm;
    const row = window.subjectManagementData?.rows.find((item) => String(item.modal_key) === identityId);
    if (!row) return;
    const term = offeringForm.elements.semester_id;
    const modal = offeringForm.closest('[data-subject-management-dialog]');
    const batchControls = row.identity_id ? document.querySelector(`[data-batch-controls="${row.identity_id}"]`) : null;
    // Remember only the chosen term ID. Settings always come from this request's database rows.
    const preferenceKey = `petitionOfferingTerm:${window.subjectManagementData.offering_preference_user}:${identityId}`;
    const loadSettings = () => {
      const saved = row.offers.find((item) => Number(item.semester_id) === Number(term.value));
      if (offeringForm.elements.year_level) offeringForm.elements.year_level.value = String(saved?.year_level ?? '');
      if (offeringForm.elements.accepts_petitions) offeringForm.elements.accepts_petitions.value = String(saved?.accepts_petitions ?? 0);
      if (offeringForm.elements.is_regular_offered) offeringForm.elements.is_regular_offered.value = String(saved?.is_regular_offered ?? 1);
      if (offeringForm.elements.min_petitioners) offeringForm.elements.min_petitioners.value = String(saved?.min_petitioners ?? 1);
      const current = offeringValues(offeringForm);
      const baseline = offeringForm.dataset.savedValues ? JSON.parse(offeringForm.dataset.savedValues) : current;
      offeringForm.dataset.savedValues = JSON.stringify({...baseline, semester_id: term.value, ...termSettings(current)});
      if (modal) {
        modal.querySelector('[data-unsaved-indicator]').hidden = !offeringDirty(modal);
        modal.querySelector('[data-selected-term-label]').textContent = term.value ? `· ${term.selectedOptions[0].textContent.replace(' · configured', '')}` : '· Select an academic term';
      }
      if (batchControls) {
        const batches = (row.batches || []).filter((batch) => Number(batch.semester_id) === Number(term.value));
        const hasOpen = batches.some((batch) => ['pending', 'under_review'].includes(batch.status) && !Number(batch.department_head_approved));
        const create = batchControls.querySelector('[data-create-batch]');
        create.elements.semester_id.value = term.value;
        create.querySelector('button').disabled = !saved || hasOpen;
        const empty = batchControls.querySelector('[data-no-batches]');
        empty.hidden = batches.length > 0;
        empty.textContent = term.value ? 'No petition batches exist for this term.' : 'Select an academic term to manage its batches.';
        batchControls.querySelectorAll('[data-batch-term]').forEach((item) => { item.hidden = item.dataset.batchTerm !== term.value; });
      }
    };
    if (offeringForm.dataset.explicitSelection !== '1') {
      try {
        const remembered = localStorage.getItem(preferenceKey);
        if (remembered && Array.from(term.options).some((option) => option.value === remembered)) term.value = remembered;
      } catch (_) { /* Storage restrictions do not prevent explicit term selection. */ }
    }
    loadSettings();
    let previousTerm = term.value;
    term.addEventListener('change', () => {
      const requestedTerm = term.value;
      const previousValues = JSON.parse(offeringForm.dataset.savedValues);
      const editedSettings = termSettings(offeringValues(offeringForm));
      const settingsChanged = JSON.stringify(editedSettings) !== JSON.stringify(termSettings(previousValues));
      if (settingsChanged && !window.confirm('Discard unsaved term settings and switch academic term?')) { term.value = previousTerm; return; }
      if (settingsChanged) restoreValues(offeringForm, {...termSettings(previousValues)});
      term.value = requestedTerm;
      loadSettings();
      previousTerm = term.value;
      modal?.querySelector('.subject-manage-feedback').replaceChildren();
      try { localStorage.setItem(preferenceKey, term.value); } catch (_) { /* Optional preference only. */ }
      const location = new URL(window.location.href);
      location.searchParams.set('identity_id', String(identityId));
      location.searchParams.set('semester_id', term.value);
      window.history.replaceState(null, '', location);
      if (modal?.open) rememberView(modal);
    });
    offeringForm.elements.create_new_identity?.addEventListener('change', (event) => {
      if (event.target.checked) { term.value = ''; term.dispatchEvent(new Event('change')); }
      if (modal) modal.querySelector('[data-unsaved-indicator]').hidden = !offeringDirty(modal);
    });
    offeringForm.addEventListener('input', () => { if (modal) modal.querySelector('[data-unsaved-indicator]').hidden = !offeringDirty(modal); });
    offeringForm.addEventListener('submit', () => {
      try { localStorage.setItem(preferenceKey, term.value); } catch (_) { /* Optional preference only. */ }
    });
  });
  const initialLocation = new URL(window.location.href);
  const initialId = initialLocation.searchParams.get('identity_id') || pendingReturn?.identity;
  if (initialId && (initialLocation.searchParams.get('manage') !== '0' || pendingReturn)) {
    openManagement(initialId, pendingReturn?.tab || initialLocation.searchParams.get('ui_tab') || 'details');
    const notice = document.querySelector('.subject-prereq-page > .notice');
    if (notice && activeManagement) activeManagement.querySelector('.subject-manage-feedback').append(notice);
    if (window.subjectManagementUiResult?.error && pendingReturn?.draft && String(pendingReturn.identity) === String(initialId)) {
      const form = activeManagement.querySelector('[data-offering-form]');
      if (form.elements.semester_id.value === pendingReturn.draft.semester_id) {
        restoreValues(form, pendingReturn.draft);
        activeManagement.querySelector('[data-unsaved-indicator]').hidden = !offeringDirty(activeManagement);
      }
    }
  }
  const dialog = document.getElementById('editDialog');
  const form = document.getElementById('editSubjectForm');
  if (!dialog || !form) return;
  const optionsHost = document.getElementById('subjectOptions');
  const selectedHost = document.getElementById('selectedPrerequisites');
  const search = document.getElementById('prerequisiteSearch');
  const selectionError = document.getElementById('prerequisiteSelectionError');
  const selected = new Map();
  let subject = null;
  let prerequisiteBaseline = '';
  const prerequisiteSnapshot = () => JSON.stringify({
    identity: document.getElementById('editStandaloneIdentityId').value,
    answer: form.querySelector('input[name="has_prerequisites"]:checked')?.value || '',
    source: document.getElementById('sourceReference').value,
    ids: [...selected.keys()].sort((a, b) => a - b)
  });
  prerequisiteDirty = () => dialog.open && prerequisiteSnapshot() !== prerequisiteBaseline;
  const closePrerequisites = () => {
    if (prerequisiteDirty() && !window.confirm('Discard unsaved prerequisite changes?')) return;
    dialog.close();
  };

  const itemId = (item) => Number(item.id ?? item.curriculum_subject_id ?? item.subject_id);
  const subjectOptions = (row = subject) => {
    if (!row) return [];
    const shared = row.identity_kind === 'standalone'
      ? window.subjectManagementData?.standalone_options
      : window.subjectManagementData?.catalog_options;
    const all = Array.isArray(row.options) ? row.options : (shared || []);
    const targetId = Number(row.identity_kind === 'standalone' ? row.identity_id : row.subject_id);
    return all.filter((item) => itemId(item) !== targetId);
  };

  function renderSelected() {
    selectedHost.replaceChildren();
    selectionError.hidden = true;
    selectionError.textContent = '';
    form.querySelectorAll('input[name="prereq_ids[]"]').forEach((input) => input.remove());
    for (const item of selected.values()) {
      const chip = document.createElement('span');
      chip.className = 'selected-chip';
      chip.append(document.createTextNode(`${item.code} — ${item.title}`));
      const remove = document.createElement('button');
      remove.type = 'button'; remove.textContent = '×'; remove.setAttribute('aria-label', `Remove ${item.code}`);
      remove.addEventListener('click', () => { selected.delete(item.id); renderSelected(); renderOptions(); });
      chip.append(remove); selectedHost.append(chip);
      const input = document.createElement('input'); input.type = 'hidden'; input.name = 'prereq_ids[]'; input.value = item.id;
      form.append(input);
    }
  }

  function renderOptions() {
    optionsHost.replaceChildren();
    const term = search.value.trim().toLocaleLowerCase();
    const available = subjectOptions().filter((item) => !selected.has(itemId(item)) && `${item.code} ${item.title}`.toLocaleLowerCase().includes(term));
    if (!available.length) {
      const empty = document.createElement('p'); empty.className = 'option-empty'; empty.textContent = term ? 'No matching subjects.' : 'No other subjects are available in this academic program.'; optionsHost.append(empty); return;
    }
    for (const item of available) {
      const id = itemId(item);
      const button = document.createElement('button'); button.type = 'button'; button.className = 'subject-option';
      const strong = document.createElement('strong'); strong.textContent = item.code;
      const title = document.createElement('span'); title.textContent = item.title;
      button.append(strong, title);
      button.addEventListener('click', () => { selected.set(id, {id,code:item.code,title:item.title}); renderSelected(); renderOptions(); });
      optionsHost.append(button);
    }
  }

  function updateMode() {
    const answer = form.querySelector('input[name="has_prerequisites"]:checked')?.value;
    document.getElementById('prerequisitePicker').hidden = answer !== 'yes';
  }

  function open(subjectData) {
    subject = subjectData;
    selected.clear();
    document.getElementById('editIdentityKind').value = subject.identity_kind;
    document.getElementById('editCurriculumId').value = subject.curriculum_id || '';
    document.getElementById('editTargetId').value = subject.curriculum_subject_id || '';
    document.getElementById('editGlobalTargetId').value = subject.identity_kind === 'global' ? subject.subject_id : '';
    document.getElementById('editStandaloneIdentityId').value = subject.identity_kind === 'standalone' ? subject.identity_id : '';
    document.getElementById('editProgram').textContent = `${subject.program_code} — ${subject.program_name}`;
    document.getElementById('editCode').textContent = subject.subject_code;
    document.getElementById('editName').textContent = subject.subject_name;
    document.getElementById('editUnits').textContent = subject.units ?? 'Not recorded';
    document.getElementById('editIdentitySource').textContent = subject.identity_source_label || 'Existing exact program subject identity';
    for (const item of (subject.prerequisites || [])) {
      const id = itemId(item);
      selected.set(id, {id,code:item.subject_code,title:item.subject_name});
    }
    form.querySelectorAll('input[name="has_prerequisites"]').forEach((radio) => {
      radio.checked = radio.value === (selected.size ? 'yes' : (subject.prerequisite_verification_status === 'VERIFIED_NO_PREREQUISITES' ? 'no' : ''));
    });
    document.getElementById('sourceReference').value = subject.prerequisite_source_reference || '';
    search.value = '';
    renderSelected(); renderOptions(); updateMode();
    prerequisiteBaseline = prerequisiteSnapshot();
    if (activeManagement) activateTab(activeManagement, 'prerequisites');
    dialog.showModal();
  }

  document.querySelectorAll('[data-edit-subject]').forEach((button) => button.addEventListener('click', () => {
    try { open(JSON.parse(button.dataset.editSubject)); } catch (_) { /* malformed row data remains closed */ }
  }));
  document.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', closePrerequisites));
  dialog.addEventListener('cancel', (event) => { event.preventDefault(); closePrerequisites(); });
  document.querySelectorAll('input[name="has_prerequisites"]').forEach((radio) => radio.addEventListener('change', () => {
    if (radio.value === 'no' && radio.checked) { selected.clear(); renderSelected(); renderOptions(); }
    updateMode();
  }));
  search.addEventListener('input', renderOptions);
  dialog.addEventListener('click', (event) => {
    const bounds = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closePrerequisites();
  });
  form.addEventListener('submit', (event) => {
    const answer = form.querySelector('input[name="has_prerequisites"]:checked')?.value;
    if (answer === 'yes' && !selected.size) {
      event.preventDefault();
      selectionError.textContent = 'Select at least one exact prerequisite subject before saving.';
      selectionError.hidden = false;
      search.focus();
    }
  });
  [...managementDialogs.flatMap((modal) => [...modal.querySelectorAll('form')]), form].forEach((actionForm) => {
    actionForm.addEventListener('submit', (event) => {
      if (event.defaultPrevented) return;
      const modal = actionForm.closest('[data-subject-management-dialog]') || activeManagement;
      if (modal && actionForm !== modal.querySelector('[data-offering-form]') && offeringDirty(modal)
          && !window.confirm('Your Subject Details changes have not been saved. Continue this action using the saved settings and discard those edits?')) { event.preventDefault(); return; }
      if (modal) {
        const offering = modal.querySelector('[data-offering-form]');
        const state = {identity: modal.dataset.subjectManagementDialog, term: offering.elements.semester_id.value,
          tab: modal.dataset.activeTab, draft: actionForm === offering ? offeringValues(offering) : null};
        try { sessionStorage.setItem(returnKey, JSON.stringify(state)); } catch (_) { /* The URL still retains explicit subject/term. */ }
      }
      submitting = true;
    });
  });

  if (window.subjectManagementFormState?.target_id) {
    const state = window.subjectManagementFormState;
    const row = (window.subjectManagementData?.rows || []).find((item) => item.identity_kind === state.identity_kind
      && Number(state.identity_kind === 'global' ? item.subject_id : (state.identity_kind === 'standalone' ? item.identity_id : item.curriculum_subject_id)) === Number(state.target_id));
    if (row) {
      open(row);
      form.querySelectorAll('input[name="has_prerequisites"]').forEach((radio) => { radio.checked = radio.value === state.answer; });
      selected.clear();
      for (const id of state.prerequisite_ids || []) {
        const item = subjectOptions(row).find((option) => itemId(option) === Number(id));
        if (item) selected.set(itemId(item), {...item,id:itemId(item)});
      }
      document.getElementById('sourceReference').value = state.source || '';
      renderSelected(); renderOptions(); updateMode();
    }
  }
})();
