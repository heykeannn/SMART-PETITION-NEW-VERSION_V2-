(() => {
    'use strict';
    const form = document.getElementById('petitionApplicationForm');
    if (!form || !window.UploadProgress) return;
    const byId = id => document.getElementById(id);
    const catalog = byId('subject_catalog');
    const options = [...catalog.options].filter(option => option.value);
    const search = byId('subject_search');
    const cards = [...document.querySelectorAll('.subject_offer_card')];
    const count = byId('subject_match_count');
    const noMatches = byId('no_search_results');
    const selectedSummary = byId('selected_subject_summary');
    const selectedLabel = byId('selected_subject_label');
    const continueButton = byId('continue_to_verification');
    const verification = byId('petition_verification_flow');
    const subjectId = byId('selected_subject_id');
    const identityId = byId('selected_curriculum_subject_id');
    const yearInput = byId('academic_year');
    const termInput = byId('selected_semester_id');
    const noSubjects = byId('no_subjects_message');
    const grade = byId('file-upload');
    const gradeHost = byId('grade_upload_progress');
    const targetSection = byId('detected_grade_section');
    const targetSummary = byId('target_record_summary');
    const notice = byId('application_eligibility_notice');
    const prereqSection = byId('prerequisite_evidence_section');
    const prereqHost = byId('prerequisite_uploaders');
    const finalSection = byId('final_submission_section');
    const submit = byId('submit_petition_button');
    const readiness = byId('submission_readiness');
    const state = new Map();
    let busy = false, eligible = false, configBlocked = false, schemaAvailable = form.dataset.submissionAvailable === '1';
    let checkedTargetFile = null, targetPreliminary = null, activePrereqs = [], blockMessage = '', targetMessage = '';

    const labelFor = option => `${option.dataset.subjectCode} — ${option.dataset.subjectName}`;
    const payload = (action, file = null) => {
        const data = new FormData();
        data.set('form_action', action);
        data.set('csrf', form.elements.namedItem('csrf').value);
        data.set('academic_year', yearInput.value);
        data.set('semester', termInput.value);
        data.set('subject', subjectId.value);
        data.set('curriculum_subject_id', identityId.value);
        if (file) data.set('grade_record', file, file.name);
        return data;
    };
    const node = (tag, cls = '', text = '') => {
        const el = document.createElement(tag);
        if (cls) el.className = cls;
        el.textContent = text;
        return el;
    };
    function setBusy(value) { busy = value; updateControls(); }
    function updateControls() {
        const selected = Boolean(identityId.value);
        search.disabled = busy;
        continueButton.disabled = busy || !selected;
        grade.disabled = busy || !selected;
        const targetReady = targetPreliminary === 'failed_target' && checkedTargetFile === grade.files[0];
        for (const item of state.values()) item.input.disabled = busy || !targetReady || !item.item.can_upload;
        prereqSection.hidden = !targetReady || state.size === 0;
        const prereqsReady = activePrereqs.every(item => item.completion_state==='passed' || state.get(String(item.curriculum_subject_id))?.passed === true);
        const canSubmit = selected && eligible && targetPreliminary === 'failed_target' && checkedTargetFile === grade.files[0] && prereqsReady;
        finalSection.hidden = false;
        submit.disabled = busy || !canSubmit || !schemaAvailable;
        notice.hidden = true; // Use one readiness message beside the always-visible button.
        const missing = activePrereqs.filter(item => item.completion_state !== 'passed' && !state.get(String(item.curriculum_subject_id))?.passed);
        readiness.textContent = busy ? 'Processing your evidence. Please wait for validation to finish.'
            : !selected ? 'Select a subject, then upload its failed target grade record first.'
            : !schemaAvailable ? 'Petition submission is temporarily unavailable. Please contact the academic office.'
            : configBlocked ? blockMessage
            : !targetReady ? (targetMessage || 'Upload and validate the selected target subject grade of 5.0 first.')
            : !eligible ? (blockMessage || 'Resolve the displayed academic eligibility requirement before submitting.')
            : !prereqsReady ? `Upload and validate passing prerequisite evidence for: ${missing.map(item => item.subject_code).join(', ')}. Failed or incomplete grades do not qualify.`
            : 'Your evidence has passed preliminary checks. Submit your petition for Department Head review.';
        readiness.classList.toggle('adaptive_notice_blocking', selected && !busy && (!canSubmit || !schemaAvailable));
        readiness.classList.toggle('adaptive_notice_ready', canSubmit && schemaAvailable && !busy);
    }
    function renderCards() {
        const term = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        cards.forEach((card, index) => {
            const option = options[index];
            const year = option.dataset.yearLevel ? `${option.dataset.yearLevel} year` : 'year level pending';
            const searchable = `${option.dataset.subjectCode} ${option.dataset.subjectName} ${year} ${option.dataset.academicYear} ${option.dataset.semesterLabel}`.toLocaleLowerCase();
            const visible = !term || searchable.includes(term);
            card.hidden = !visible;
            if (visible) matches++;
            const isSelected = option === catalog.options[catalog.selectedIndex] && Boolean(identityId.value);
            card.setAttribute('aria-pressed', String(isSelected));
            card.querySelector('.subject_offer_indicator').textContent = isSelected ? '✓' : '○';
        });
        count.textContent = `${matches} available subject${matches === 1 ? '' : 's'}`;
        noMatches.hidden = !options.length || matches > 0;
        noSubjects.hidden = options.length > 0;
        selectedSummary.hidden = !identityId.value;
        selectedLabel.textContent = identityId.value ? labelFor(catalog.options[catalog.selectedIndex]) : '';
    }
    function renderRecord(host, record) {
        host.replaceChildren();
        if (!record) return;
        const data = [['Subject code',record.code],['Subject title',record.title],['Grade',record.grade],['Academic year',record.year],['Semester',record.semester],['OCR confidence',record.confidence == null ? 'Not available' : `${record.confidence}% (estimate)`]];
        const list = node('dl','academic_summary');
        for (const [name,value] of data) { const row=node('div'); row.append(node('dt','',name),node('dd','',value || 'Not identified')); list.append(row); }
        host.append(list,node('p','academic_review_note','OCR is a preliminary reading. The Department Head will verify the original evidence.'));
    }
    function makeUploader(item) {
        const id = String(item.curriculum_subject_id);
        const card = node('article','prerequisite_evidence_card');
        card.dataset.prerequisiteId = id;
        card.append(node('h5','',`${item.subject_code} — ${item.subject_name}`),node('p','',`${item.subject_code} — ${item.subject_name} is a prerequisite of the selected subject. Upload your grade record showing successful completion.`));
        const label = node('label','file-dropzone prerequisite_file_dropzone');
        label.append(node('span','upload-title','Upload prerequisite grade evidence'),node('span','upload-subtitle','PDF, JPG or PNG · up to 5 MB'));
        const input = document.createElement('input'); input.type='file'; input.accept='.pdf,.jpg,.jpeg,.png'; input.required=true; input.dataset.prerequisiteId=id;
        label.append(input);
        const progress = node('div',''); card.append(label,progress);
        const summary = node('div','prerequisite_record_summary'); summary.setAttribute('aria-live','polite'); card.append(summary);
        const entry = {item,card,input,summary,passed:false,receipt:'',file:null};
        entry.upload = new UploadProgress(progress,{
            url:form.action,label:`${item.subject_code} evidence`,onBusy:setBusy,
            onRetry:()=>{if(entry.file){const data=payload('check_prerequisite_record');data.set('prerequisite_curriculum_subject_id',id);data.set('prerequisite_proof',entry.file,entry.file.name);entry.upload.start(entry.file,data);}},
            processingMessage:'Upload complete. Reading the prerequisite grade…',
            successMessage:'',
            onSuccess(result) {
                entry.file=input.files[0] || null;
                entry.receipt=String(result.receipt || '');
                entry.passed=result.preliminary?.state==='passed' && Boolean(entry.file && entry.receipt);
                renderRecord(summary,result.record);
                updateControls();
            },
            onFailure() { entry.passed=false; entry.receipt=''; summary.replaceChildren(); updateControls(); }
        });
        input.addEventListener('change',()=>{
            entry.file=input.files[0] || null; entry.passed=false; entry.receipt=''; summary.replaceChildren(); entry.upload.reset(entry.file);
            if (!entry.file) { updateControls(); return; }
            const data=payload('check_prerequisite_record');
            data.set('prerequisite_curriculum_subject_id',id); data.set('prerequisite_proof',entry.file,entry.file.name);
            entry.upload.start(entry.file,data);
        });
        input.addEventListener('click',()=>{if(!busy&&entry.file){input.value='';entry.file=null;entry.passed=false;entry.receipt='';summary.replaceChildren();updateControls();}});
        return entry;
    }
    function showPrerequisites(option, resolvedItems = null) {
        state.clear(); prereqHost.replaceChildren();
        if (Array.isArray(resolvedItems)) activePrereqs=resolvedItems;
        else { try { activePrereqs=JSON.parse(option?.dataset.prerequisiteItems || '[]'); } catch (_) { activePrereqs=[]; } }
        const unresolved=activePrereqs.filter(item=>item.completion_state!=='passed');
        prereqSection.hidden=true;
        for (const item of unresolved) { const entry=makeUploader(item); state.set(String(item.curriculum_subject_id),entry); prereqHost.append(entry.card); }
    }
    function clearSubject(option = null) {
        catalog.selectedIndex=option?.index ?? 0;
        subjectId.value=option?.value || ''; identityId.value=option?.dataset.curriculumSubjectId || '';
        yearInput.value=option?.dataset.academicYear || ''; termInput.value=option?.dataset.semester || '';
        grade.value=''; verification.hidden=true;
        const prerequisiteStatus=option?.dataset.prerequisiteReviewStatus || '';
        configBlocked=Boolean(option && !['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'].includes(prerequisiteStatus));
        checkedTargetFile=null; targetPreliminary=null; targetMessage=''; eligible=false; targetSection.hidden=true; targetSummary.replaceChildren();
        blockMessage=option?.dataset.eligibilityMessage || (configBlocked ? 'Prerequisites have not been configured for this subject. A Super Admin must save its prerequisite configuration.' : '');
        showPrerequisites(option); preview.reset(null); submission.reset(null); renderCards(); updateControls();
    }
    function choose(option) { if (option) clearSubject(option); }

    const preview=new UploadProgress(gradeHost,{
        url:form.action,label:'Target grade record',onBusy:setBusy,processingMessage:'Upload complete. Reading the selected subject grade…',
        successMessage:'Target grade read. Preliminary validation is complete.',onRetry:()=>checkTarget(),
        onSuccess(result) {
            const record=result.record; renderRecord(targetSummary,record); targetSection.hidden=!record;
            targetPreliminary=result.preliminary?.state || 'unresolved'; eligible=result.eligible===true;
            targetMessage=targetPreliminary==='failed_target' ? '' : (result.preliminary?.message || result.message || 'The selected target grade could not be validated as 5.0.');
            checkedTargetFile=targetPreliminary==='failed_target' && !record?.ambiguous ? grade.files[0] : null;
            if (typeof result.submission_available === 'boolean') schemaAvailable=result.submission_available;
            if (result.prerequisite_items) {
                const byId=new Map(result.prerequisite_items.map(item=>[String(item.curriculum_subject_id),item]));
                activePrereqs=activePrereqs.map(item=>byId.get(String(item.curriculum_subject_id)) || item);
                showPrerequisites(catalog.options[catalog.selectedIndex],activePrereqs);
            }
            if (!eligible) blockMessage=result.message || 'Resolve the displayed application requirement before submitting.';
            updateControls();
        },
        onFailure(message,result) { targetSection.hidden=!result?.record; renderRecord(targetSummary,result?.record); targetMessage='Correct the target evidence upload error above, then validate the target grade again.'; targetPreliminary='unresolved'; checkedTargetFile=null; updateControls(); }
    });
    const submission=new UploadProgress(gradeHost,{
        url:form.action,label:'Petition submission',allowRedirect:true,onBusy:setBusy,
        successMessage:'Your petition and supporting evidence were submitted and are pending Department Head review.',
        onRetry:()=>form.requestSubmit(submit),
        onFailure(message, result, status) {
            if (status===422 || status===409) { eligible=false; blockMessage=message; updateControls(); }
            submission.refs.error.hidden=true;
            readiness.textContent=message || 'Your petition was not saved. Retry submission or contact the academic office.';
            readiness.classList.remove('adaptive_notice_ready');
            readiness.classList.add('adaptive_notice_blocking');
        }
    });
    function checkTarget() {
        if (busy || !identityId.value || !grade.files[0]) return;
        checkedTargetFile=null; targetPreliminary=null; targetMessage=''; eligible=false; targetSection.hidden=true; targetSummary.replaceChildren();
        showPrerequisites(catalog.options[catalog.selectedIndex]);
        const file=grade.files[0], data=payload('check_grade_record',file);
        preview.start(file,data);
    }
    grade.addEventListener('click',()=>{if(!busy&&grade.files[0]){grade.value='';checkedTargetFile=null;targetPreliminary=null;targetMessage='';eligible=false;targetSection.hidden=true;targetSummary.replaceChildren();showPrerequisites(catalog.options[catalog.selectedIndex]);updateControls();}});
    grade.addEventListener('change',checkTarget);
    form.addEventListener('submit',event=>{
        event.preventDefault();
        if (busy || submit.disabled || !grade.files[0] || checkedTargetFile!==grade.files[0]) { updateControls(); return; }
        const data=payload('submit_petition',grade.files[0]);
        for (const [id,item] of state) {
            if (!item.passed || !item.file || !item.receipt) {
                readiness.textContent=`Recheck the passing evidence for ${item.item.subject_code} before submitting.`;
                return;
            }
            data.append(`prerequisite_proofs[${id}]`,item.file,item.file.name);
            data.append(`prerequisite_receipts[${id}]`,item.receipt);
        }
        preview.reset(null); submission.start(grade.files[0],data);
    });

    search.addEventListener('input',renderCards);
    cards.forEach((card,index)=>card.addEventListener('click',()=>choose(options[index])));
    continueButton.addEventListener('click',()=>{
        if (!identityId.value || busy) return;
        verification.hidden=false;
        grade.focus();
    });
    const draft=window.petitionApplicationDraft||{};
    const draftOption=options.find(option=>option.value===String(draft.subject||'')&&option.dataset.curriculumSubjectId===String(draft.curriculum_subject_id||'')&&option.dataset.semester===String(draft.semester||''));
    if(draftOption)choose(draftOption); else clearSubject();
})();
