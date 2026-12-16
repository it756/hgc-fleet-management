const cirQ = selector => document.querySelector(selector);
const cirEsc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
let cirItems = [];
let cirHistoryItems = [];
let cirArchiveKey = '';
let cirCanIgnore = false;
let cirAiText = '';
let cirAiSpeech = null;
const cirInFlight = new Set();

async function cirApi(url, options = {}) {
    const response = await fetch(url, {cache:'no-store', ...options, headers:{'X-Requested-With':'XMLHttpRequest', ...(options.headers || {})}});
    const raw = await response.text();
    let data;
    try { data = JSON.parse(raw); } catch { throw new Error(`Server response error (HTTP ${response.status}).`); }
    if (!response.ok || data.ok === false) throw new Error(data.message || `Request failed (HTTP ${response.status}).`);
    return data;
}

function cirTypeLabel(type) { return ({EXPIRY_CONFLICT:'Expiry conflict', UNMATCHED_ASSET:'Unmatched asset row', INVALID_EXPIRY:'Invalid expiry date'})[type] || type; }
function cirSetBusy(button, busy, text) {
    if (!button) return;
    if (busy) {
        if (!button.dataset.cirOriginal) button.dataset.cirOriginal = button.innerHTML;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = `<span class="cir-spinner" aria-hidden="true"></span>${cirEsc(text || 'Please wait…')}`;
    } else {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (button.dataset.cirOriginal) button.innerHTML = button.dataset.cirOriginal;
        delete button.dataset.cirOriginal;
    }
}
function cirValues(item) {
    return (item.values || []).map(value => `<div class="cir-value"><span><b>${cirEsc(value.column)}</b><br><small>${cirEsc(value.value)}</small></span><small>${cirEsc(value.expiry_date || value.value_status)}</small></div>`).join('');
}
function cirRender(items, history) {
    const filter = cirQ('#cirType').value;
    const rows = items.filter(item => filter === 'ALL' || item.exception_type === filter);
    cirQ('#cirRows').innerHTML = rows.map(item => {
        const cls = item.exception_type === 'EXPIRY_CONFLICT' ? 'conflict' : item.exception_type === 'UNMATCHED_ASSET' ? 'unmatched' : 'invalid';
        const action = item.exception_type === 'UNMATCHED_ASSET' ? 'Correct / link' : 'Correct expiry';
        const ignoreButton = cirCanIgnore ? `<button class="btn cir-danger" type="button" data-cir-ignore="${cirEsc(item.exception_key)}">Ignore / archive</button>` : '';
        return `<tr><td><span class="cir-type-pill ${cls}">${cirEsc(cirTypeLabel(item.exception_type))}</span><br><small>${cirEsc(item.reason || 'Review and resolve this source data.')}</small></td><td><b>${cirEsc(item.registration || 'Unidentified registration')}</b><br><small>${cirEsc(item.asset_scope)}${item.asset_id ? ` · asset #${Number(item.asset_id)}` : ''}</small></td><td><b>${cirEsc(item.certificate_name || 'Multiple certificate fields')}</b>${item.expiry_dates?.length ? `<br><small>Dates: ${item.expiry_dates.map(cirEsc).join(', ')}</small>` : ''}</td><td><div class="cir-values">${cirValues(item)}</div></td><td><span class="cir-source">${cirEsc(item.sheet_name)} · row ${Number(item.source_row_number)} · section ${Number(item.source_group_number)}</span></td><td><button class="btn cir-row-ai" type="button" data-cir-ai="${cirEsc(item.exception_key)}">Ask AI ✨</button></td><td><div class="cir-actions"><button class="btn primary" type="button" data-cir-correct="${cirEsc(item.exception_key)}">${action}</button>${ignoreButton}</div></td></tr>`;
    }).join('') || `<tr><td colspan="7" class="cir-empty">${items.length ? 'No exceptions match this filter.' : 'All imported certificate exceptions have been resolved or archived.'}</td></tr>`;
    const decisions = (history || []).slice().sort((a,b) => String(b.reviewed_at).localeCompare(String(a.reviewed_at)));
    cirQ('#cirHistory').innerHTML = decisions.length ? `<details><summary>Decision history (${decisions.length})</summary><ul>${decisions.map(item => `<li><span class="cir-history-status ${cirEsc(item.resolution_status)}">${cirEsc(item.resolution_status)}</span> · ${cirEsc(item.exception_type.replaceAll('_',' '))} · ${cirEsc(item.reviewed_at)}${item.resolution_note ? ` · ${cirEsc(item.resolution_note)}` : ''}</li>`).join('')}</ul></details>` : '';
}
async function cirLoad() {
    const body = cirQ('#cirRows');
    body.innerHTML = '<tr><td colspan="7" class="empty">Loading exceptions…</td></tr>';
    try {
        const data = await cirApi('api/certificate-import-review.php?action=list');
        cirItems = data.items || [];
        cirHistoryItems = data.history || [];
        cirCanIgnore = !!data.can_ignore;
        const counts = data.counts || {};
        cirQ('#cirPendingCount').textContent = Number(data.pending_count || 0);
        cirQ('#cirConflictCount').textContent = Number(counts.EXPIRY_CONFLICT || 0);
        cirQ('#cirUnmatchedCount').textContent = Number(counts.UNMATCHED_ASSET || 0);
        cirQ('#cirInvalidCount').textContent = Number(counts.INVALID_EXPIRY || 0);
        cirQ('#cirStatus').textContent = data.pending_count ? `Showing ${data.pending_count} pending review items.` : 'No pending items.';
        cirRender(cirItems, cirHistoryItems);
    } catch (error) { body.innerHTML = `<tr><td colspan="7" class="empty">${cirEsc(error.message)}</td></tr>`; cirQ('#cirStatus').textContent = error.message; }
}
function cirOpen(item) {
    const modal = cirQ('#cirModal');
    const fields = cirQ('#cirFields');
    modal.dataset.key = item.exception_key;
    cirQ('#cirModalTitle').textContent = cirTypeLabel(item.exception_type);
    cirQ('#cirModalMessage').textContent = '';
    cirQ('#cirModalIntro').textContent = item.exception_type === 'UNMATCHED_ASSET' ? 'Correct the registration and asset type to link this source row to an exact FleetDesk asset. Valid dates are added only when they do not conflict with existing workbook values. Invalid dates can be corrected below.' : item.exception_type === 'EXPIRY_CONFLICT' ? 'Choose the expiry date verified against the certificate. This correction will be saved in FleetDesk only.' : 'Enter the correct expiry date before this value becomes a certificate record.';
    if (item.exception_type === 'UNMATCHED_ASSET') {
        fields.innerHTML = `<div class="cir-field"><span>Correct asset type</span><select name="asset_scope" required><option value="">Select asset type</option><option value="HORSE" ${item.asset_scope === 'HORSE' ? 'selected' : ''}>Horse</option><option value="TANKER" ${item.asset_scope === 'TANKER' ? 'selected' : ''}>Tanker</option><option value="FLATBED" ${item.asset_scope === 'FLATBED' ? 'selected' : ''}>Flatbed</option></select><small>Use the type shown on the actual FleetDesk asset.</small></div><label class="cir-field"><span>Exact asset registration</span><input name="registration" required maxlength="150" value="${cirEsc(item.registration)}" placeholder="Enter the exact registration used in FleetDesk"></label>${(item.values || []).filter(value => value.value_status === 'INVALID').map(value => `<label class="cir-field"><span>Correct expiry date · ${cirEsc(value.column)} <small>(currently ${cirEsc(value.value)})</small></span><input type="date" data-cir-expiry-id="${Number(value.id)}"></label>`).join('')}`;
    } else {
        const initial = item.exception_type === 'EXPIRY_CONFLICT' ? (item.expiry_dates?.[0] || '') : '';
        fields.innerHTML = `<label class="cir-field"><span>Verified expiry date</span><input type="date" name="expiry_date" required value="${cirEsc(initial)}"></label><small>${(item.values || []).map(value => `${cirEsc(value.column)}: ${cirEsc(value.value)} (${cirEsc(value.sheet)} row ${Number(value.row)})`).join(' · ')}</small>`;
    }
    cirQ('#cirSave').textContent = item.exception_type === 'UNMATCHED_ASSET' ? 'Link asset and save' : 'Save corrected expiry';
    modal.hidden = false;
    cirQ('#cirClose').focus();
}
function cirShowArchive(item) {
    cirArchiveKey = item.exception_key;
    cirQ('#cirConfirmTitle').textContent = 'Are you sure you want to archive this?';
    cirQ('#cirConfirmText').textContent = `This will remove the ${cirTypeLabel(item.exception_type).toLowerCase()} for ${item.registration || 'this source row'} from the pending review table. It will not create or change a certificate. The original source values will remain in the review history.`;
    cirQ('#cirConfirmMessage').textContent = '';
    cirQ('#cirConfirmNote').value = '';
    cirQ('#cirConfirmModal').hidden = false;
    cirQ('#cirConfirmYes').focus();
}
function cirResolve(key, decision) {
    const item = cirItems.find(value => value.exception_key === key);
    if (!item) return;
    if (decision === 'ignore' || decision === 'archive') { cirShowArchive(item); return; }
    cirOpen(item);
}
async function cirArchive() {
    if (!cirArchiveKey || cirInFlight.has('archive')) return;
    const button = cirQ('#cirConfirmYes');
    cirInFlight.add('archive');
    cirSetBusy(button, true, 'Archiving…');
    cirQ('#cirConfirmMessage').textContent = 'Saving archive decision…';
    try {
        const data = await cirApi('api/certificate-import-review.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({exception_key:cirArchiveKey,decision:'archive',note:cirQ('#cirConfirmNote').value.trim()})});
        cirQ('#cirConfirmModal').hidden = true;
        cirQ('#cirStatus').textContent = data.message;
        cirArchiveKey = '';
        await cirLoad();
    } catch (error) { cirQ('#cirConfirmMessage').textContent = error.message; }
    finally { cirInFlight.delete('archive'); cirSetBusy(button, false); }
}
function cirOpenAi() {
    window.speechSynthesis?.cancel();
    cirAiText = '';
    cirQ('#cirAiModal').hidden = false;
    cirQ('#cirAiModalLoading').hidden = false;
    cirQ('#cirAiModalError').hidden = true;
    cirQ('#cirAiModalResult').hidden = true;
    cirQ('#cirAiPlay').disabled = true;
    cirQ('#cirAiPause').disabled = true;
    cirQ('#cirAiStop').disabled = true;
    cirQ('#cirAiModalClose').focus();
}
function cirCloseAi() {
    window.speechSynthesis?.cancel();
    cirAiSpeech = null;
    cirQ('#cirAiModal').hidden = true;
    cirQ('#cirAiPause').textContent = 'Pause';
}
function cirPlayAi() {
    if (!cirAiText || !('speechSynthesis' in window) || !window.SpeechSynthesisUtterance) return;
    window.speechSynthesis.cancel();
    cirAiSpeech = new SpeechSynthesisUtterance(cirAiText);
    cirAiSpeech.lang = 'en-ZA';
    cirAiSpeech.onstart = () => { cirQ('#cirAiPause').disabled = false; cirQ('#cirAiStop').disabled = false; cirQ('#cirAiPause').textContent = 'Pause'; };
    cirAiSpeech.onend = () => { cirAiSpeech = null; cirQ('#cirAiPause').disabled = true; cirQ('#cirAiStop').disabled = true; cirQ('#cirAiPause').textContent = 'Pause'; };
    cirAiSpeech.onerror = () => { cirAiSpeech = null; cirQ('#cirAiPause').disabled = true; cirQ('#cirAiStop').disabled = true; };
    window.speechSynthesis.speak(cirAiSpeech);
}
function cirToggleAiSpeech() {
    const synth = window.speechSynthesis;
    if (!synth) return;
    if (synth.speaking && !synth.paused) { synth.pause(); cirQ('#cirAiPause').textContent = 'Resume'; }
    else if (synth.paused) { synth.resume(); cirQ('#cirAiPause').textContent = 'Pause'; }
}
async function cirAskAi(key = '', button = null) {
    const requestKey = `ai:${key || 'all'}`;
    if (cirInFlight.has(requestKey)) return;
    cirInFlight.add(requestKey);
    cirSetBusy(button, true, 'Analysing…');
    cirOpenAi();
    cirQ('#cirAiModalTitle').textContent = key ? 'AI exception analysis' : 'AI review of all pending exceptions';
    cirQ('#cirAiModalIntro').textContent = key ? 'Review the evidence and recommendations before deciding.' : 'AI is reviewing the unresolved exception data together.';
    try {
        const data = await cirApi('api/certificate-import-review.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'analyze',key})});
        cirAiText = data.analysis || 'No recommendation returned.';
        cirQ('#cirAiModalResult').textContent = cirAiText;
        cirQ('#cirAiModalResult').hidden = false;
        cirQ('#cirAiPlay').disabled = !('speechSynthesis' in window);
        cirQ('#cirAiModalError').hidden = true;
    } catch (error) { cirQ('#cirAiModalError').textContent = error.message; cirQ('#cirAiModalError').hidden = false; }
    finally { cirQ('#cirAiModalLoading').hidden = true; cirInFlight.delete(requestKey); cirSetBusy(button, false); }
}
async function cirSubmitCorrection(event) {
    event.preventDefault();
    if (cirInFlight.has('correction')) return;
    const form = event.currentTarget;
    const item = cirItems.find(value => value.exception_key === cirQ('#cirModal').dataset.key);
    if (!item) return;
    const values = new FormData(form);
    const payload = {exception_key:item.exception_key,note:String(values.get('note') || '')};
    if (item.exception_type === 'UNMATCHED_ASSET') {
        payload.decision = 'link'; payload.asset_scope = values.get('asset_scope'); payload.registration = values.get('registration'); payload.expiry_corrections = {};
        form.querySelectorAll('[data-cir-expiry-id]').forEach(element => { if (element.value) payload.expiry_corrections[element.dataset.cirExpiryId] = element.value; });
    } else { payload.decision = 'correct'; payload.expiry_date = values.get('expiry_date'); }
    const save = cirQ('#cirSave');
    cirInFlight.add('correction'); cirSetBusy(save, true, 'Saving…'); cirQ('#cirModalMessage').textContent = 'Saving FleetDesk review…';
    try {
        const data = await cirApi('api/certificate-import-review.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
        cirQ('#cirModal').hidden = true; cirQ('#cirStatus').textContent = data.message; await cirLoad();
    } catch (error) { cirQ('#cirModalMessage').textContent = error.message; }
    finally { cirInFlight.delete('correction'); cirSetBusy(save, false); }
}
document.addEventListener('DOMContentLoaded', () => {
    cirLoad();
    cirQ('#cirRefresh').addEventListener('click', event => cirLoad());
    cirQ('#cirType').addEventListener('change', () => cirRender(cirItems, cirHistoryItems));
    cirQ('#cirAnalyzeAll').addEventListener('click', event => cirAskAi('', event.currentTarget));
    cirQ('#cirRows').addEventListener('click', event => {
        const correct = event.target.closest('[data-cir-correct]');
        const ignore = event.target.closest('[data-cir-ignore]');
        const ai = event.target.closest('[data-cir-ai]');
        if (correct) cirResolve(correct.dataset.cirCorrect, 'correct');
        if (ignore && cirCanIgnore) cirResolve(ignore.dataset.cirIgnore, 'archive');
        if (ai) cirAskAi(ai.dataset.cirAi, ai);
    });
    const close = () => { cirQ('#cirModal').hidden = true; };
    const closeConfirm = () => { if (!cirInFlight.has('archive')) { cirQ('#cirConfirmModal').hidden = true; cirArchiveKey = ''; } };
    cirQ('#cirConfirmYes').addEventListener('click', cirArchive);
    cirQ('#cirConfirmClose').addEventListener('click', closeConfirm);
    cirQ('#cirConfirmCancel').addEventListener('click', closeConfirm);
    cirQ('#cirConfirmModal').addEventListener('click', event => { if (event.target === cirQ('#cirConfirmModal')) closeConfirm(); });
    cirQ('#cirClose').addEventListener('click', close); cirQ('#cirCancel').addEventListener('click', close);
    cirQ('#cirModal').addEventListener('click', event => { if (event.target === cirQ('#cirModal')) close(); });
    cirQ('#cirForm').addEventListener('submit', cirSubmitCorrection);
    cirQ('#cirAiModalClose').addEventListener('click', cirCloseAi);
    cirQ('#cirAiModal').addEventListener('click', event => { if (event.target === cirQ('#cirAiModal')) cirCloseAi(); });
    cirQ('#cirAiPlay').addEventListener('click', cirPlayAi);
    cirQ('#cirAiPause').addEventListener('click', cirToggleAiSpeech);
    cirQ('#cirAiStop').addEventListener('click', () => { window.speechSynthesis?.cancel(); cirAiSpeech = null; cirQ('#cirAiPause').disabled = true; cirQ('#cirAiStop').disabled = true; cirQ('#cirAiPause').textContent = 'Pause'; });
});
