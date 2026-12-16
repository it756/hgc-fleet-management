(() => {
    let reviewCases = [];
    let canDismiss = false;
    let pendingDecision = null;
    let decisionBusy = false;
    const q = selector => document.querySelector(selector);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    const activeStatuses = ['OPEN','IN_REVIEW'];
    window.renderFleetReviewCases = (items, canIgnore) => {
        reviewCases = Array.isArray(items) ? items : [];
        canDismiss = !!canIgnore;
        const typeSelect = q('#reviewTypeFilter');
        const typeBefore = typeSelect.value || 'ALL';
        const types = [...new Set(reviewCases.map(row => String(row.case_type || '')))].filter(Boolean).sort();
        typeSelect.innerHTML = '<option value="ALL">All types</option>' + types.map(type => `<option value="${esc(type)}">${esc(type.replaceAll('_',' '))}</option>`).join('');
        typeSelect.value = types.includes(typeBefore) || typeBefore === 'ALL' ? typeBefore : 'ALL';
        draw();
    };
    function draw() {
        const type = q('#reviewTypeFilter').value;
        const status = q('#reviewStatusFilter').value;
        const rows = reviewCases.filter(item => (type === 'ALL' || item.case_type === type) && (status === 'ALL' || (status === 'ACTIVE' ? activeStatuses.includes(item.case_status) : item.case_status === status)));
        const head = q('#reportHead');
        const body = q('#reportRows');
        head.innerHTML = '<tr><th>CASE</th><th>TYPE</th><th>PRIORITY</th><th>SUMMARY</th><th>STATUS</th><th>CREATED</th><th>AI SUGGESTION</th><th>ACTION</th></tr>';
        body.innerHTML = rows.map(item => {
            let action = '—';
            if (canDismiss && activeStatuses.includes(item.case_status)) action = `<button class="btn review-case-ignore" type="button" data-review-case="${Number(item.id)}" data-review-action="ignore">Ignore</button>`;
            else if (canDismiss && item.case_status === 'DISMISSED') action = `<button class="btn" type="button" data-review-case="${Number(item.id)}" data-review-action="restore">Restore</button>`;
            const ai = activeStatuses.includes(item.case_status) ? `<button class="btn ai-suggestion-button" type="button" data-ai-case="${Number(item.id)}">Ask AI</button>` : '—';
            const stamp = item.detected_at ? new Date(String(item.detected_at).replace(' ','T')).toLocaleString() : '—';
            return `<tr><td>#${Number(item.id)}</td><td>${esc(item.case_type)}</td><td>${esc(item.severity)}</td><td>${esc(item.description)}</td><td><span class="pill ${esc(String(item.case_status).toLowerCase())}">${esc(item.case_status)}</span></td><td>${esc(stamp)}</td><td>${ai}</td><td>${action}</td></tr>`;
        }).join('') || '<tr><td colspan="8" class="empty">No review cases match these filters.</td></tr>';
        q('#reviewQueueMessage').textContent = `${rows.length} of ${reviewCases.filter(item => (type === 'ALL' || item.case_type === type)).length} matching cases shown.` + (canDismiss ? '' : ' Your role cannot ignore or restore cases.');
    }
    function openDecision(button) {
        if (button.disabled || decisionBusy) return;
        const action = button.dataset.reviewAction;
        const caseId = Number(button.dataset.reviewCase);
        pendingDecision = {action, caseId};
        q('#reviewConfirmTitle').textContent = action === 'ignore' ? 'Ignore this review case?' : 'Restore this review case?';
        q('#reviewConfirmText').textContent = action === 'ignore' ? `Ignore review case #${caseId}? You can find it again by selecting “Ignored” in the status filter.` : `Restore review case #${caseId} to the open queue?`;
        q('#reviewConfirmMessage').textContent = '';
        q('#reviewConfirmSubmit').textContent = action === 'ignore' ? 'Yes, ignore case' : 'Yes, restore case';
        q('#reviewConfirmSubmit').classList.toggle('review-confirm-ignore', action === 'ignore');
        q('#reviewConfirmModal').hidden = false;
        q('#reviewConfirmCancel').focus();
    }
    function closeDecision() {
        if (decisionBusy) return;
        q('#reviewConfirmModal').hidden = true;
        pendingDecision = null;
    }
    async function confirmDecision() {
        if (!pendingDecision || decisionBusy) return;
        const {action, caseId} = pendingDecision;
        const button = q('#reviewConfirmSubmit');
        const original = button.innerHTML;
        decisionBusy = true;
        button.disabled = true;
        button.setAttribute('aria-busy','true');
        button.innerHTML = '<span class="review-action-spinner" aria-hidden="true"></span>Please wait…';
        q('#reviewConfirmCancel').disabled = true;
        q('#reviewConfirmClose').disabled = true;
        q('#reviewConfirmMessage').textContent = action === 'ignore' ? 'Ignoring review case…' : 'Restoring review case…';
        q('#reviewQueueMessage').textContent = action === 'ignore' ? 'Ignoring review case…' : 'Restoring review case…';
        try {
            const response = await fetch('api/review-case-status.php', {method:'POST',cache:'no-store',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},body:JSON.stringify({case_id:caseId,action})});
            const data = await response.json();
            if (!response.ok || data.ok === false) throw new Error(data.message || 'The review case was not updated.');
            const target = reviewCases.find(item => Number(item.id) === caseId);
            if (target) target.case_status = data.case_status;
            q('#reviewQueueMessage').textContent = data.message;
            q('#reviewConfirmModal').hidden = true;
            pendingDecision = null;
            draw();
        } catch (error) { q('#reviewConfirmMessage').textContent = error.message || 'Could not update the review case.'; }
        finally { decisionBusy = false; button.disabled = false; button.removeAttribute('aria-busy'); button.innerHTML = original; q('#reviewConfirmCancel').disabled = false; q('#reviewConfirmClose').disabled = false; }
    }
    document.addEventListener('DOMContentLoaded', () => {
        q('#reviewTypeFilter')?.addEventListener('change', draw);
        q('#reviewStatusFilter')?.addEventListener('change', draw);
        q('#reportRows')?.addEventListener('click', event => {
            const action = event.target.closest('[data-review-action]');
            if (action) openDecision(action);
        });
        q('#reviewConfirmSubmit')?.addEventListener('click', confirmDecision);
        q('#reviewConfirmCancel')?.addEventListener('click', closeDecision);
        q('#reviewConfirmClose')?.addEventListener('click', closeDecision);
        q('#reviewConfirmModal')?.addEventListener('click', event => { if (event.target === q('#reviewConfirmModal')) closeDecision(); });
        document.addEventListener('keydown', event => { if (event.key === 'Escape' && !q('#reviewConfirmModal').hidden) closeDecision(); });
    });
})();
