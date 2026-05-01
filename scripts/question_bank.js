// Question Bank — Client-side logic
const API = 'api/question_bank.php';
let currentPage = 1, totalPages = 1, totalFiltered = 0, stats = null, selectedIds = new Set();
let selectAllFiltered = false, searchTimer = null;

document.addEventListener('DOMContentLoaded', () => {
    loadStats();
    loadQuestions();
    setupListeners();
});

function getCSRF() { return document.getElementById('csrf_token')?.value || ''; }

// --- Toast Notifications ---
function showToast(message, type = 'success') {
    const container = document.getElementById('toast-container') || createToastContainer();
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    const icons = { success: 'ph-check-circle', error: 'ph-x-circle', info: 'ph-info', warning: 'ph-warning' };
    toast.innerHTML = `<i class="ph-duotone ${icons[type] || icons.info}"></i><span>${message}</span>`;
    container.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('show'));
    setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 300); }, 4000);
}

function createToastContainer() {
    const c = document.createElement('div');
    c.id = 'toast-container';
    document.body.appendChild(c);
    return c;
}

// --- Stats ---
async function loadStats() {
    const r = await fetch(`${API}?action=stats`);
    stats = await r.json();
    if (!stats.success) return;
    document.getElementById('stat-total').textContent = stats.total;
    document.getElementById('stat-unattached').textContent = stats.unattached;
    const topCat = Object.keys(stats.byCategory)[0] || '—';
    document.getElementById('stat-top-cat').textContent = topCat + ' (' + (stats.byCategory[topCat] || 0) + ')';
    const diffs = stats.byDifficulty;
    document.getElementById('stat-difficulty').textContent =
        `E:${diffs['Easy']||0} M:${diffs['Medium']||0} H:${diffs['Hard']||0}`;

    const catSel = document.getElementById('filter-category');
    catSel.innerHTML = '<option value="">All Categories</option>';
    stats.categories.forEach(c => { catSel.innerHTML += `<option value="${esc(c)}">${esc(c)}</option>`; });

    const examSel = document.getElementById('filter-exam');
    examSel.innerHTML = '<option value="">All Exams</option><option value="0">Unattached</option>';
    stats.exams.forEach(e => { examSel.innerHTML += `<option value="${e.id}">${esc(e.title)}</option>`; });
}

// --- Questions List ---
async function loadQuestions(page) {
    if (page) currentPage = page;
    const params = getFilterParams();
    params.set('action', 'list');
    params.set('page', currentPage);

    document.getElementById('table-body').innerHTML = '<tr><td colspan="8" style="text-align:center;padding:40px;color:#94a3b8;">Loading...</td></tr>';

    const r = await fetch(`${API}?${params}`);
    const data = await r.json();
    if (!data.success) return;

    totalPages = data.pages;
    totalFiltered = data.total;
    selectAllFiltered = false;
    selectedIds.clear();
    updateBulkBar();
    renderTable(data.data);
    renderPagination(data.page, data.pages, data.total);
}

function getFilterParams() {
    return new URLSearchParams({
        category: document.getElementById('filter-category').value,
        difficulty: document.getElementById('filter-difficulty').value,
        exam_id: document.getElementById('filter-exam').value,
        search: document.getElementById('filter-search').value
    });
}

function renderTable(rows) {
    const tbody = document.getElementById('table-body');
    if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:60px;color:#94a3b8;"><i class="ph-duotone ph-magnifying-glass" style="font-size:2rem;display:block;margin-bottom:10px;"></i>No questions found</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((q, i) => {
        const num = (currentPage - 1) * 25 + i + 1;
        const qText = q.question_text || '';
        const truncated = qText.length > 80 ? qText.substring(0, 80) + '…' : qText;
        const exam = q.exam_title || '—';
        const diff = q.difficulty_level || 'Medium';
        const diffClass = diff === 'Easy' ? 'badge-easy' : diff === 'Hard' ? 'badge-hard' : 'badge-medium';
        return `<tr>
            <td><input type="checkbox" class="q-check" data-id="${q.id}" onchange="toggleSelect(${q.id}, this.checked)"></td>
            <td class="num">${num}</td>
            <td class="q-text" data-preview="${esc(qText)}\nA) ${esc(q.option_a||'')}\nB) ${esc(q.option_b||'')}\nC) ${esc(q.option_c||'')}\nD) ${esc(q.option_d||'')}\n✓ ${(q.correct_answer||'a').toUpperCase()}">${esc(truncated)}</td>
            <td>${esc(q.category || '—')}</td>
            <td><span class="badge ${diffClass}">${esc(diff)}</span></td>
            <td class="exam-col">${esc(exam)}</td>
            <td class="answer-col">${(q.correct_answer || 'a').toUpperCase()}</td>
            <td class="actions-col">
                <button class="btn-icon" onclick='openEditModal(${JSON.stringify(q)})' title="Edit"><i class="ph-duotone ph-pencil-simple"></i></button>
                <button class="btn-icon btn-icon-danger" onclick="deleteQuestion(${q.id})" title="Delete"><i class="ph-duotone ph-trash"></i></button>
            </td>
        </tr>`;
    }).join('');
}

function renderPagination(page, pages, total) {
    const el = document.getElementById('pagination');
    if (pages <= 1) { el.innerHTML = `<span class="pg-info">${total} questions</span>`; return; }

    let html = `<span class="pg-info">${total} questions — Page ${page} of ${pages}</span><div class="pg-btns">`;
    html += `<button ${page<=1?'disabled':''} onclick="loadQuestions(${page-1})">‹</button>`;

    const range = [];
    for (let i = 1; i <= pages; i++) {
        if (i === 1 || i === pages || (i >= page - 2 && i <= page + 2)) range.push(i);
        else if (range[range.length-1] !== '...') range.push('...');
    }
    range.forEach(p => {
        if (p === '...') html += '<span class="pg-dots">…</span>';
        else html += `<button class="${p===page?'active':''}" onclick="loadQuestions(${p})">${p}</button>`;
    });

    html += `<button ${page>=pages?'disabled':''} onclick="loadQuestions(${page+1})">›</button></div>`;
    el.innerHTML = html;
}

// --- Selection & Bulk ---
function toggleSelect(id, checked) {
    selectAllFiltered = false;
    if (checked) selectedIds.add(id); else selectedIds.delete(id);
    updateBulkBar();
}

function toggleSelectAll(checked) {
    document.querySelectorAll('.q-check').forEach(cb => { cb.checked = checked; toggleSelect(parseInt(cb.dataset.id), checked); });
    // Show "select all matching" banner if there are more pages
    if (checked && totalFiltered > 25) {
        document.getElementById('select-all-banner').style.display = 'block';
        document.getElementById('select-all-total').textContent = totalFiltered;
    } else {
        document.getElementById('select-all-banner').style.display = 'none';
        selectAllFiltered = false;
    }
    updateBulkBar();
}

function selectAllMatchingQuestions() {
    selectAllFiltered = true;
    selectedIds.clear(); // We'll use the filter params instead of IDs
    document.getElementById('select-all-banner').innerHTML =
        `<i class="ph-duotone ph-check-circle" style="color:var(--success)"></i> All <strong>${totalFiltered}</strong> matching questions selected. <a href="#" onclick="clearSelection(); return false;">Clear</a>`;
    updateBulkBar();
}

function clearSelection() {
    selectAllFiltered = false;
    selectedIds.clear();
    document.querySelectorAll('.q-check').forEach(cb => cb.checked = false);
    document.querySelector('thead input[type=checkbox]').checked = false;
    document.getElementById('select-all-banner').style.display = 'none';
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('bulk-bar');
    const cnt = selectAllFiltered ? totalFiltered : selectedIds.size;
    bar.style.display = cnt > 0 ? 'flex' : 'none';
    document.getElementById('bulk-count').textContent = cnt;
}

// Helper: get IDs for bulk ops (either selected set or fetch all filtered IDs)
async function getSelectedIds() {
    if (!selectAllFiltered) return [...selectedIds];
    // Fetch ALL matching IDs from server
    const params = getFilterParams();
    params.set('action', 'list_ids');
    const r = await fetch(`${API}?${params}`);
    const data = await r.json();
    return data.success ? data.ids : [];
}

async function bulkDelete() {
    const cnt = selectAllFiltered ? totalFiltered : selectedIds.size;
    if (!confirm(`Delete ${cnt} questions? This cannot be undone.`)) return;
    const ids = await getSelectedIds();
    const fd = new FormData();
    fd.append('action', 'bulk_delete');
    fd.append('ids', JSON.stringify(ids));
    fd.append('csrf_token', getCSRF());
    await fetch(API, {method:'POST', body:fd});
    clearSelection();
    showToast(`${ids.length} questions deleted`, 'success');
    loadStats();
    loadQuestions();
}

// --- CRUD ---
async function deleteQuestion(id) {
    if (!confirm('Delete this question?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('csrf_token', getCSRF());
    await fetch(API, {method:'POST', body:fd});
    showToast('Question deleted', 'success');
    loadStats();
    loadQuestions();
}

function openEditModal(q) {
    document.getElementById('edit-id').value = q.id;
    document.getElementById('edit-question').value = q.question_text || '';
    document.getElementById('edit-opt-a').value = q.option_a || '';
    document.getElementById('edit-opt-b').value = q.option_b || '';
    document.getElementById('edit-opt-c').value = q.option_c || '';
    document.getElementById('edit-opt-d').value = q.option_d || '';
    document.getElementById('edit-answer').value = (q.correct_answer || 'a').toLowerCase();
    document.getElementById('edit-category').value = q.category || '';
    document.getElementById('edit-difficulty').value = q.difficulty_level || 'Medium';
    document.getElementById('edit-modal').classList.add('show');
}

function closeModal(id) { document.getElementById(id).classList.remove('show'); }

async function saveEdit() {
    const fd = new FormData();
    fd.append('action', 'update');
    fd.append('csrf_token', getCSRF());
    fd.append('id', document.getElementById('edit-id').value);
    fd.append('question_text', document.getElementById('edit-question').value);
    fd.append('option_a', document.getElementById('edit-opt-a').value);
    fd.append('option_b', document.getElementById('edit-opt-b').value);
    fd.append('option_c', document.getElementById('edit-opt-c').value);
    fd.append('option_d', document.getElementById('edit-opt-d').value);
    fd.append('correct_answer', document.getElementById('edit-answer').value);
    fd.append('category', document.getElementById('edit-category').value);
    fd.append('difficulty_level', document.getElementById('edit-difficulty').value);

    const r = await fetch(API, {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) { closeModal('edit-modal'); showToast('Question updated'); loadQuestions(); loadStats(); }
    else showToast('Error: ' + (data.error || 'Unknown'), 'error');
}

function openAddModal() {
    document.getElementById('add-question').value = '';
    document.getElementById('add-opt-a').value = '';
    document.getElementById('add-opt-b').value = '';
    document.getElementById('add-opt-c').value = '';
    document.getElementById('add-opt-d').value = '';
    document.getElementById('add-answer').value = 'a';
    document.getElementById('add-category').value = '';
    document.getElementById('add-difficulty').value = 'Medium';
    document.getElementById('add-modal').classList.add('show');
}

async function saveAdd() {
    const fd = new FormData();
    fd.append('action', 'add');
    fd.append('csrf_token', getCSRF());
    fd.append('question_text', document.getElementById('add-question').value);
    fd.append('option_a', document.getElementById('add-opt-a').value);
    fd.append('option_b', document.getElementById('add-opt-b').value);
    fd.append('option_c', document.getElementById('add-opt-c').value);
    fd.append('option_d', document.getElementById('add-opt-d').value);
    fd.append('correct_answer', document.getElementById('add-answer').value);
    fd.append('category', document.getElementById('add-category').value);
    fd.append('difficulty_level', document.getElementById('add-difficulty').value);

    const r = await fetch(API, {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) { closeModal('add-modal'); showToast('Question added'); loadQuestions(); loadStats(); }
    else showToast('Error: ' + (data.error || 'Unknown'), 'error');
}

// --- Upload ---
async function uploadFile() {
    const fileInput = document.getElementById('upload-file');
    const file = fileInput.files[0];
    if (!file) { showToast('Please select a file', 'warning'); return; }

    const ext = file.name.split('.').pop().toLowerCase();
    if (!['csv','gift','txt','zip'].includes(ext)) { showToast('Unsupported format. Use .csv, .gift, or .zip', 'error'); return; }

    const fd = new FormData();
    fd.append('action', 'upload');
    fd.append('csrf_token', getCSRF());
    fd.append('file', file);
    fd.append('default_category', document.getElementById('upload-category').value || 'General');
    fd.append('default_difficulty', document.getElementById('upload-difficulty').value || 'Medium');

    const btn = document.getElementById('upload-btn');
    const prog = document.getElementById('upload-progress');
    btn.disabled = true; btn.textContent = 'Uploading...';
    prog.style.display = 'block';

    try {
        const r = await fetch(API, {method:'POST', body:fd});
        const data = await r.json();
        prog.style.display = 'none';
        btn.disabled = false; btn.textContent = 'Upload to Bank';
        if (data.success) {
            let msg = `Imported ${data.inserted} questions`;
            if (data.skipped > 0) msg += ` (${data.skipped} duplicates skipped)`;
            showToast(msg, data.inserted > 0 ? 'success' : 'info');
            fileInput.value = '';
            document.getElementById('drop-label').textContent = 'Drop .csv, .gift, or .zip here — or click to browse';
            loadStats();
            loadQuestions();
        } else {
            showToast(data.error || 'Upload failed', 'error');
        }
    } catch(e) {
        prog.style.display = 'none';
        btn.disabled = false; btn.textContent = 'Upload to Bank';
        showToast('Upload error: ' + e.message, 'error');
    }
}

// --- Export ---
function exportAs(format) {
    const params = getFilterParams();
    if (format === 'gift') window.location = `${API}?action=export_gift&${params}`;
    else if (format === 'xlsx') window.location = `${API}?action=export_xlsx&${params}`;
    else if (format === 'print') window.open(`${API}?action=print_view&${params}`, '_blank');
}

// --- Create Exam from Bank ---
function openCreateExamModal() {
    const cnt = selectAllFiltered ? totalFiltered : selectedIds.size;
    if (cnt === 0) { showToast('Select at least one question first', 'warning'); return; }
    document.getElementById('exam-title').value = '';
    document.getElementById('exam-duration').value = '20';
    document.getElementById('exam-q-count').textContent = `📋 ${cnt} questions will be copied into the new exam`;
    document.getElementById('exam-modal').classList.add('show');
}

async function createExamFromBank() {
    const title = document.getElementById('exam-title').value.trim();
    if (!title) { showToast('Please enter an exam title', 'warning'); return; }

    const ids = await getSelectedIds();
    const fd = new FormData();
    fd.append('action', 'create_exam');
    fd.append('csrf_token', getCSRF());
    fd.append('title', title);
    fd.append('duration', document.getElementById('exam-duration').value);
    fd.append('ids', JSON.stringify(ids));

    const r = await fetch(API, {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) {
        closeModal('exam-modal');
        clearSelection();
        showToast(data.message, 'success');
        if (confirm(`Open in Exam Editor to review & activate?`)) {
            window.location = `edit_exam.php?id=${data.exam_id}`;
        } else {
            loadStats();
            loadQuestions();
        }
    } else {
        showToast(data.error || 'Failed to create exam', 'error');
    }
}

// --- Drag & Drop ---
function setupListeners() {
    const dropzone = document.getElementById('dropzone');
    const fileInput = document.getElementById('upload-file');

    ['dragenter','dragover'].forEach(e => dropzone.addEventListener(e, ev => { ev.preventDefault(); dropzone.classList.add('drag-over'); }));
    ['dragleave','drop'].forEach(e => dropzone.addEventListener(e, ev => { ev.preventDefault(); dropzone.classList.remove('drag-over'); }));
    dropzone.addEventListener('drop', ev => {
        if (ev.dataTransfer.files.length) { fileInput.files = ev.dataTransfer.files; document.getElementById('drop-label').textContent = ev.dataTransfer.files[0].name; }
    });
    dropzone.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', () => {
        if (fileInput.files[0]) document.getElementById('drop-label').textContent = fileInput.files[0].name;
    });

    document.getElementById('filter-search').addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadQuestions(1), 300);
    });
    document.getElementById('filter-category').addEventListener('change', () => loadQuestions(1));
    document.getElementById('filter-difficulty').addEventListener('change', () => loadQuestions(1));
    document.getElementById('filter-exam').addEventListener('change', () => loadQuestions(1));
}

function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

// --- Smart Generator ---
let genRuleCount = 0;

function openGeneratorModal() {
    document.getElementById('gen-title').value = '';
    document.getElementById('gen-duration').value = '20';
    document.getElementById('gen-rules').innerHTML = '';
    document.getElementById('gen-summary').style.display = 'none';
    genRuleCount = 0;
    addGenRule(); // Start with one rule
    document.getElementById('gen-modal').classList.add('show');
}

function addGenRule() {
    genRuleCount++;
    const cats = stats?.categories || [];
    const catOpts = '<option value="">Any Category</option>' + cats.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
    const html = `<div class="gen-rule" id="gen-rule-${genRuleCount}" style="display:grid;grid-template-columns:2fr 1fr 80px auto 30px;gap:8px;align-items:center;">
        <div><select class="gr-cat">${catOpts}</select></div>
        <div><select class="gr-diff"><option value="">Any Difficulty</option><option>Easy</option><option>Medium</option><option>Hard</option></select></div>
        <div><input type="number" class="gr-count" value="10" min="1" max="500" placeholder="#"></div>
        <span class="gr-avail" style="font-size:.78rem;font-weight:700;white-space:nowrap;"></span>
        <button onclick="this.parentElement.remove();updateGenSummary()" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:1.2rem;padding:6px;"><i class="ph-bold ph-x"></i></button>
    </div>`;
    document.getElementById('gen-rules').insertAdjacentHTML('beforeend', html);
    document.querySelectorAll('.gr-cat,.gr-diff,.gr-count').forEach(el => el.addEventListener('change', updateGenSummary));
    document.querySelectorAll('.gr-count').forEach(el => el.addEventListener('input', updateGenSummary));
    updateGenSummary();
}

function getAvailableCount(cat, diff) {
    if (!stats?.catDiffMatrix) return '?';
    let total = 0;
    stats.catDiffMatrix.forEach(m => {
        const catMatch = !cat || m.category === cat;
        const diffMatch = !diff || m.difficulty === diff;
        if (catMatch && diffMatch) total += m.count;
    });
    return total;
}

function updateGenSummary() {
    const rules = document.querySelectorAll('.gen-rule');
    let total = 0, warnings = 0;
    rules.forEach(r => {
        const cat = r.querySelector('.gr-cat').value;
        const diff = r.querySelector('.gr-diff').value;
        const count = parseInt(r.querySelector('.gr-count')?.value || 0);
        const avail = getAvailableCount(cat, diff);
        const el = r.querySelector('.gr-avail');
        total += count;
        if (count > avail) {
            el.style.color = '#e11d48';
            el.textContent = `⚠️ ${avail} avail`;
            warnings++;
        } else {
            el.style.color = '#10b981';
            el.textContent = `✓ ${avail} avail`;
        }
    });
    const el = document.getElementById('gen-summary');
    el.style.display = total > 0 ? 'block' : 'none';
    if (warnings > 0) {
        el.style.background = '#fef3c7'; el.style.color = '#92400e';
        el.textContent = `⚠️ ${rules.length} rule(s) → ~${total} questions — ${warnings} rule(s) exceed available count`;
    } else {
        el.style.background = '#ecfdf5'; el.style.color = '#065f46';
        el.textContent = `📋 ${rules.length} rule(s) → ~${total} questions will be randomly selected`;
    }
}

function getGenRules() {
    const rules = [];
    document.querySelectorAll('.gen-rule').forEach(r => {
        rules.push({
            category: r.querySelector('.gr-cat').value,
            difficulty: r.querySelector('.gr-diff').value,
            count: parseInt(r.querySelector('.gr-count').value || 0)
        });
    });
    return rules;
}

async function generateExam() {
    const title = document.getElementById('gen-title').value.trim();
    if (!title) { showToast('Enter an exam title', 'warning'); return; }
    const rules = getGenRules().filter(r => r.count > 0);
    if (rules.length === 0) { showToast('Add at least one rule', 'warning'); return; }

    const fd = new FormData();
    fd.append('action', 'generate_exam');
    fd.append('csrf_token', getCSRF());
    fd.append('title', title);
    fd.append('duration', document.getElementById('gen-duration').value);
    fd.append('rules', JSON.stringify(rules));

    const r = await fetch(API, {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) {
        closeModal('gen-modal');
        showToast(data.message, 'success');
        if (confirm(`Open in Exam Editor to review & activate?`)) {
            window.location = `edit_exam.php?id=${data.exam_id}`;
        } else { loadStats(); loadQuestions(); }
    } else {
        showToast(data.error || 'Generation failed', 'error');
    }
}

// --- Category Manager ---
function openCategoryModal() {
    if (!stats) return;
    const cats = stats.byCategory;
    let html = '<div style="display:flex;flex-wrap:wrap;gap:8px;">';
    for (const [name, count] of Object.entries(cats)) {
        html += `<span style="background:#f1f5f9;padding:6px 14px;border-radius:20px;font-size:.85rem;font-weight:600;">${esc(name)} <span style="color:#94a3b8;">(${count})</span></span>`;
    }
    html += '</div>';
    document.getElementById('cat-list').innerHTML = html;

    const sel = document.getElementById('cat-rename-from');
    sel.innerHTML = stats.categories.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
    document.getElementById('cat-rename-to').value = '';
    document.getElementById('cat-modal').classList.add('show');
}

async function renameCategory() {
    const from = document.getElementById('cat-rename-from').value;
    const to = document.getElementById('cat-rename-to').value.trim();
    if (!from || !to) { showToast('Enter both from and to names', 'warning'); return; }

    const fd = new FormData();
    fd.append('action', 'rename_category');
    fd.append('csrf_token', getCSRF());
    fd.append('old_name', from);
    fd.append('new_name', to);

    const r = await fetch(API, {method:'POST', body:fd});
    const data = await r.json();
    if (data.success) {
        showToast(data.message, 'success');
        await loadStats();
        openCategoryModal(); // Refresh
        loadQuestions();
    } else {
        showToast(data.error || 'Rename failed', 'error');
    }
}
