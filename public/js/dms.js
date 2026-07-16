/**
 * DMS Pro — dms.js
 * Wires every Blade view to the real REST API (/api/v1/...)
 * Covers: Auth · Folders · Files · Upload (single/bulk/zip) ·
 *         Check-In/Out · Metadata · Delete · Search · Saved Searches ·
 *         Autocomplete · OCR preview · Barcode/QR · Version history
 */

/* ─────────────────────────────────────────────────────────────
   0.  GLOBALS & UTILITIES
───────────────────────────────────────────────────────────── */
window.onerror = function (msg, url, line) {
  console.error("🔥 JS CRASH:", msg, "at line:", line);
};
const API = '/api/v1';
/** Auth via session cookie (Sanctum stateful) — credentials sent on same-origin requests only */
function authHeaders(extra = {}) {
  return {
    'Accept': 'application/json',
    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
    ...extra,
  };
}

/** Generic JSON fetch wrapper */
async function api(method, path, body = null, isFormData = false) {
  const headers = isFormData ? authHeaders() : authHeaders({ 'Content-Type': 'application/json' });
  const opts = { method, headers, credentials: 'same-origin' };
  if (body) opts.body = isFormData ? body : JSON.stringify(body);
  const res = await fetch(`${API}${path}`, opts);
  const json = await res.json().catch(() => ({}));
  if (!res.ok) throw { status: res.status, message: json.message ?? 'Request failed', errors: json.errors };
  return json;
}

/** Show a temporary toast/flash notification */
function toast(msg, type = 'success', duration = 3500) {
  const old = document.getElementById('dms-toast');
  if (old) old.remove();
  const el = document.createElement('div');
  el.id = 'dms-toast';
  const color = type === 'success' ? '#16a34a' : type === 'warning' ? '#d97706' : '#dc2626';
  el.style.cssText = `
    position:fixed;bottom:24px;right:24px;z-index:99999;
    background:${color};color:#fff;padding:12px 20px;border-radius:10px;
    font-size:14px;font-weight:500;max-width:380px;
    box-shadow:0 4px 20px rgba(0,0,0,.18);
    animation:slideUp .25s ease;
  `;
  el.textContent = msg;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), duration);
}

/** Add slideUp keyframe if not present */
if (!document.getElementById('dms-keyframes')) {
  const s = document.createElement('style');
  s.id = 'dms-keyframes';
  s.textContent = `
    @keyframes slideUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
    @keyframes spin{to{transform:rotate(360deg)}}
    .dms-spinner{display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.4);
      border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;vertical-align:middle;margin-right:6px}
  `;
  document.head.appendChild(s);
}

/** Confirm dialog (returns Promise<bool>) */
function confirm2(msg) {
  return new Promise(res => res(window.confirm(msg)));
}

/** Roles from layout meta tag */
function userRoles() {
  try {
    return JSON.parse(document.querySelector('meta[name="user-roles"]')?.content ?? '[]');
  } catch {
    return [];
  }
}

function userIsAdmin() {
  const perms = JSON.parse(document.querySelector('meta[name="user-permissions"]')?.content || '[]');
  if (perms.includes('manage_organizations')) return true;
  return userRoles().includes('Admin');
}

const FOLDER_VISIBILITY_OPTIONS = [
  { value: 'private', label: 'Only me (private)', hint: 'Only you can see and manage this folder.' },
  { value: 'sub_dept', label: 'My sub-department', hint: 'Only colleagues in your sub-department can see this folder.' },
  { value: 'dept', label: 'My department', hint: 'Everyone in your department (all sub-departments) can see this folder.' },
  { value: 'company', label: 'My company', hint: 'Everyone in your company (all offices) can see this folder.' },
  { value: 'all_org', label: 'Whole organization', hint: 'Everyone in your organization can see this folder.' },
];

function allowedVisibilityValues() {
  if (userIsAdmin()) return FOLDER_VISIBILITY_OPTIONS.map(o => o.value);
  const scope = document.querySelector('meta[name="user-data-scope"]')?.content ?? 'own_dept';
  if (scope === 'all_org') return ['private', 'sub_dept', 'dept', 'company', 'all_org'];
  if (scope === 'company') return ['private', 'sub_dept', 'dept', 'company'];
  return ['private', 'sub_dept', 'dept'];
}

function setupNewFolderVisibilityField() {
  const wrap = document.getElementById('nf-visibility-wrap');
  const sel  = document.getElementById('nf-visibility');
  const hint = document.getElementById('nf-visibility-hint');
  if (!wrap || !sel) return;

  const allowed = allowedVisibilityValues();
  sel.innerHTML = '';
  FOLDER_VISIBILITY_OPTIONS.filter(o => allowed.includes(o.value)).forEach(o => {
    sel.appendChild(new Option(o.label, o.value));
  });
  sel.value = 'sub_dept';

  if (hint) {
    const updateHint = () => {
      const opt = FOLDER_VISIBILITY_OPTIONS.find(o => o.value === sel.value);
      hint.textContent = opt?.hint ?? '';
    };
    sel.onchange = updateHint;
    updateHint();
  }

  wrap.style.display = '';
}

/** Format bytes → human readable */
function fmtSize(b) {
  if (b < 1024) return b + ' B';
  if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
  return (b / 1048576).toFixed(1) + ' MB';
}

/* ─────────────────────────────────────────────────────────────
   1.  MODAL HELPERS
───────────────────────────────────────────────────────────── */
function openModal(id) {
  // Close other dms overlays so they don't stack (upload modal uses z-index 1060 too)
  document.querySelectorAll('.modal-overlay.active').forEach(el => {
    if (el.id !== id) {
      el.classList.remove('active');
      el.style.display = 'none';
    }
  });
  const el = document.getElementById(id);
  if (el) { el.classList.add('active'); el.style.display = 'flex'; }
}

function closeModal(id) {
  if (id === 'upload-modal') {
    if (_uploadXhr) {
      _uploadXhr.abort();
      _uploadXhr = null;
    }
    resetUploadModal();
  }
  const el = document.getElementById(id);
  if (el) { el.classList.remove('active'); el.style.display = 'none'; }
}

function closeOnOverlay(e, id) {
  if (e.target === e.currentTarget) closeModal(id);
}

/* ─────────────────────────────────────────────────────────────
   2.  UPLOAD MODAL — full single / multi / zip flow
───────────────────────────────────────────────────────────── */
let _currentFolderId = null;
let _uploadXhr = null;

function openUploadModal(folderId = null) {
  _currentFolderId = folderId;
  // FIXED: Always write the resolved folder_id into the hidden input immediately.
  // This is the single source of truth — the visible <select> has no name attr
  // so it never interferes with FormData.
  const hiddenFolderInput = document.getElementById('upload-folder-id');
  if (hiddenFolderInput) hiddenFolderInput.value = folderId ?? '';

  resetUploadModal();
  populateFolderDropdown(folderId);
  openModal('upload-modal');
}

function resetUploadModal() {
  clearSelectedFile();
  const form = document.getElementById('upload-form');
  if (form) form.reset();
  setProgress(0, '');
  document.getElementById('upload-progress-bar')?.style.setProperty('display','none');
  document.getElementById('id-status')?.style.setProperty('display','none');
  document.getElementById('custom-fields-section')?.style.setProperty('display','none');
  const btn = document.getElementById('upload-submit-btn');
  if (btn) btn.disabled = true;
  // Reset tabs
  document.querySelectorAll('.upload-tab').forEach(t => t.classList.remove('active'));
  document.querySelector('.upload-tab[data-tab="single"]')?.classList.add('active');
  document.getElementById('upload-type').value = 'single';
  _multiFiles = [];
  renderMultiFileList();
}

/** Switch between Single / Multiple / ZIP tabs */
function setUploadTab(el, tab) {
  document.querySelectorAll('.upload-tab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('upload-type').value = tab;
  const fi = document.getElementById('file-input');
  if (!fi) return;
  if (tab === 'multiple') {
    fi.multiple = true;
    fi.removeAttribute('accept');
  } else if (tab === 'zip') {
    fi.multiple = false;
    fi.accept = '.zip';
  } else {
    fi.multiple = false;
    fi.accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.zip';
  }
}

/** Drag & drop */
function handleDragOver(e) {
  e.preventDefault();
  document.getElementById('drop-zone')?.classList.add('drag-over');
}
function handleDragLeave() {
  document.getElementById('drop-zone')?.classList.remove('drag-over');
}
function handleDrop(e) {
  e.preventDefault();
  handleDragLeave();
  const files = e.dataTransfer.files;
  if (!files.length) return;
  const tab = document.getElementById('upload-type')?.value ?? 'single';
  if (tab === 'multiple') {
    _multiFiles = [..._multiFiles, ...Array.from(files)];
    renderMultiFileList();
    showFileSelectedSection(files[0]);
  } else {
    const input = document.getElementById('file-input');
    const dt = new DataTransfer();
    dt.items.add(files[0]);
    input.files = dt.files;
    handleFileSelect({ target: input });
  }
}

/** File input change */
function handleFileSelect(e) {
  const files = e?.target?.files;
  if (!files || !files.length) return;
  const tab = document.getElementById('upload-type')?.value ?? 'single';
  if (tab === 'multiple') {
    _multiFiles = [..._multiFiles, ...Array.from(files)];
    renderMultiFileList();
    showFileSelectedSection(files[0]);
  } else {
    showFileSelectedSection(files[0]);
  }
}

/** Show the metadata form section */
function showFileSelectedSection(file) {
  if (!file) return;
  const section = document.getElementById('file-selected-section');
  if (!section) return;
  section.style.display = 'block';
  document.getElementById('selected-file-name').textContent = file.name;
  document.getElementById('selected-file-size').textContent = fmtSize(file.size);
  // file type icon
  const ext = file.name.split('.').pop().toLowerCase();
  const icons = { pdf:'📕', doc:'📘', docx:'📘', xls:'📗', xlsx:'📗', ppt:'📙', pptx:'📙', jpg:'🖼', jpeg:'🖼', png:'🖼', gif:'🖼', txt:'📄', csv:'📊', zip:'🗜' };
  document.getElementById('selected-file-icon').textContent = icons[ext] ?? '📄';
  // auto-detect document type
  const typeMap = { pdf:'PDF', doc:'Word', docx:'Word', xls:'Excel', xlsx:'Excel', ppt:'PowerPoint', pptx:'PowerPoint', jpg:'Image', jpeg:'Image', png:'Image', gif:'Image', txt:'Text', csv:'Excel' };
  const sel = document.getElementById('doc-type-select');
  if (sel && typeMap[ext]) { sel.value = typeMap[ext]; loadCustomFields(typeMap[ext]); }
  // auto-gen file ID
  autoGenerateFileId(file.name);
  // enable submit
  document.getElementById('upload-submit-btn').disabled = false;
  // FIXED: folder row visibility is now fully managed by populateFolderDropdown()
  // which runs when the modal opens — no need to toggle it again here.
  // OCR hint for images/PDFs
  showOcrHint(ext);
}

function clearSelectedFile() {
  document.getElementById('file-selected-section')?.style.setProperty('display','none');
  document.getElementById('file-input').value = '';
  const btn = document.getElementById('upload-submit-btn');
  if (btn) btn.disabled = true;
  _multiFiles = [];
  renderMultiFileList();
}

/** Auto-generate a file ID from the filename */
function autoGenerateFileId(name) {
  const base = name.replace(/\.[^.]+$/, '').replace(/[^a-zA-Z0-9]/g, '-').toUpperCase().slice(0, 20);
  const ts = Date.now().toString().slice(-5);
  const el = document.getElementById('file-id-input');
  if (el && !el.value) el.value = `${base}-${ts}`;
}

/** Generate a barcode value for the upload form (optional; server can also generate later) */
function generateBarcodeValue() {
  const el = document.getElementById('barcode-value-input');
  if (!el) return;
  const fileId = document.getElementById('file-id-input')?.value?.trim();
  const rand = Math.random().toString(36).slice(2, 6).toUpperCase();
  const stamp = new Date().toISOString().slice(2, 10).replace(/-/g, '');
  el.value = fileId || `BC-${stamp}-${rand}`;
  el.dispatchEvent(new Event('input', { bubbles: true }));
  toast('Barcode value generated. You can still edit it.', 'success');
}

/** Check file ID uniqueness */
async function checkFileId() {
  const el = document.getElementById('file-id-input');
  const st = document.getElementById('id-status');
  if (!el || !st || !el.value) return;
  try {
    // Basic client-side pattern check — real uniqueness validated server-side
    const id = el.value.trim();
    if (id.length < 4) { st.textContent = '✕ Too short'; st.className = 'id-unavailable'; st.style.display = 'block'; return; }
    st.textContent = '✓ Format looks good'; st.className = 'id-available'; st.style.display = 'block';
  } catch {}
}

function resetIdStatus() {
  document.getElementById('id-status')?.style.setProperty('display','none');
}

/** Load custom fields for a document type */
async function loadCustomFields(docType) {
  const container = document.getElementById('custom-fields-container');
  const section = document.getElementById('custom-fields-section');
  const label = document.getElementById('custom-fields-type-label');
  if (!container || !section) return;
  container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Loading fields…</em>';
  section.style.display = 'block';
  if (label) label.textContent = docType;
  try {
    let fields = [];
    try {
      const res = await fetch(`/api/custom-fields?document_type=${encodeURIComponent(docType)}`, {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (res.ok) {
        const json = await res.json();
        fields = json.data || [];
      }
    } catch (_) { /* fall back to built-ins */ }

    if (!fields.length) {
      fields = getBuiltInCustomFields(docType);
    }

    container.innerHTML = '';
    fields.forEach(f => {
      const div = document.createElement('div');
      div.className = 'form-group';
      const req = f.required ? ' <span class="req">*</span>' : '';
      const opts = f.options || [];
      const inputType = f.type === 'select' || f.type === 'dropdown' ? 'select'
        : (f.type === 'textarea' ? 'textarea' : (f.type || 'text'));
      let control = '';
      if (inputType === 'select') {
        control = `<select class="form-control form-select" name="custom_${f.key}"${f.required ? ' required' : ''}>`
          + `<option value="">—</option>`
          + opts.map(o => `<option value="${escapeHtml(String(o))}">${escapeHtml(String(o))}</option>`).join('')
          + `</select>`;
      } else if (inputType === 'textarea') {
        control = `<textarea class="form-control" name="custom_${f.key}" rows="2" placeholder="${escapeHtml(f.placeholder || '')}"${f.required ? ' required' : ''}></textarea>`;
      } else if (inputType === 'checkbox') {
        control = `<label style="font-size:13px;display:flex;gap:8px;align-items:center"><input type="checkbox" name="custom_${f.key}" value="1"> Yes</label>`;
      } else {
        const t = ['number','date','email','url'].includes(inputType) ? inputType : 'text';
        control = `<input class="form-control" type="${t}" name="custom_${f.key}" placeholder="${escapeHtml(f.placeholder || '')}"${f.required ? ' required' : ''}>`;
      }
      div.innerHTML = `<label class="form-label">${escapeHtml(f.label || f.key)}${req}</label>${control}`;
      container.appendChild(div);
    });
    if (!fields.length) section.style.display = 'none';
  } catch { section.style.display = 'none'; }
}

function getBuiltInCustomFields(type) {
  const map = {
    'Contract':    [{ key:'contract_no', label:'Contract No.', type:'text', placeholder:'e.g. CN-2026-001' },
                    { key:'party',       label:'Counter Party',  type:'text', placeholder:'Company name' },
                    { key:'value',       label:'Contract Value', type:'number', placeholder:'0.00' }],
    'Invoice':     [{ key:'invoice_no', label:'Invoice No.',  type:'text', placeholder:'INV-001' },
                    { key:'vendor',     label:'Vendor',        type:'text', placeholder:'Vendor name' },
                    { key:'amount',     label:'Amount',        type:'number', placeholder:'0.00' },
                    { key:'currency',   label:'Currency',      type:'select', options:['PKR','USD','EUR','GBP','AED'] }],
    'Policy':      [{ key:'policy_no',  label:'Policy No.',   type:'text', placeholder:'POL-001' },
                    { key:'dept',       label:'Department',    type:'text', placeholder:'HR / Finance…' },
                    { key:'version',    label:'Policy Version',type:'text', placeholder:'v1.0' }],
    'Report':      [{ key:'period',     label:'Reporting Period', type:'text', placeholder:'Q1 2026' },
                    { key:'author',     label:'Report Author',    type:'text', placeholder:'Full name' }],
    'HR Document': [{ key:'emp_id',     label:'Employee ID',   type:'text', placeholder:'EMP-001' },
                    { key:'category',   label:'HR Category',   type:'select', options:['Offer Letter','Appraisal','Warning','Leave','Other'] }],
    'Finance':     [{ key:'account_no', label:'Account No.',   type:'text', placeholder:'ACC-001' },
                    { key:'amount',     label:'Amount',        type:'number', placeholder:'0.00' },
                    { key:'currency',   label:'Currency',      type:'select', options:['PKR','USD','EUR','GBP','AED'] }],
  };
  return map[type] ?? [];
}

/** OCR hint banner for images & PDFs */
function showOcrHint(ext) {
  const ocrBanner = document.getElementById('ocr-hint-banner');
  if (!ocrBanner) return;
  const ocrTypes = ['jpg','jpeg','png','gif','pdf'];
  ocrBanner.style.display = ocrTypes.includes(ext) ? 'flex' : 'none';
}

/** Populate folder dropdown in upload modal */
async function populateFolderDropdown(currentFolderId = null) {
  const sel  = document.getElementById('folder-select-visible');
  const row  = document.getElementById('folder-select-row');
  const hint = document.getElementById('folder-select-hint');
  if (!sel) return;

  if (currentFolderId) {
    // FIXED: Folder already known — hide selector, the hidden input already has the value.
    if (row)  row.style.display  = 'none';
    if (hint) hint.style.display = 'block';
    sel.innerHTML = `<option value="${currentFolderId}" selected>Current folder (pre-selected)</option>`;
    return;
  }

  // No pre-selected folder — show selector and load all folders from API
  if (row)  row.style.display  = '';
  if (hint) hint.style.display = 'none';
  sel.innerHTML = '<option value="">— Loading folders… —</option>';
  try {
    const data = await api('GET', '/dropdowns/folders');
    if (!data || data.length === 0) {
      sel.innerHTML = '<option value="">— No folders found. Create one first. —</option>';
      return;
    }
    sel.innerHTML = '<option value="">— Select target folder —</option>';
    data.forEach(f => {
      const opt = new Option(f.name, f.id);
      sel.appendChild(opt);
    });
  } catch (err) {
    sel.innerHTML = '<option value="">— Could not load folders —</option>';
    console.error('populateFolderDropdown error:', err);
  }
}

// ── Multi-file tracking ──
let _multiFiles = [];
function renderMultiFileList() {
  const container = document.getElementById('multi-file-list');
  if (!container) return;
  if (!_multiFiles.length) { container.innerHTML = ''; return; }
  container.innerHTML = _multiFiles.map((f, i) => `
    <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f3f4f6;font-size:13px">
      <span>📄</span>
      <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${escapeHtml(f.name)}</span>
      <span style="color:#9ca3af">${fmtSize(f.size)}</span>
      <button type="button" onclick="removeMultiFile(${i})" style="background:none;border:none;cursor:pointer;color:#dc2626;font-size:12px">✕</button>
    </div>`).join('');
}
function removeMultiFile(i) { _multiFiles.splice(i, 1); renderMultiFileList(); }

/** Main upload submit */
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('upload-form');
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const tab = document.getElementById('upload-type')?.value ?? 'single';
      if (tab === 'multiple') { await submitMultipleFiles(); }
      else { await submitSingleFile(form); }
    });
  }

  // Wire folder delete buttons (pages that still use HTML forms)
  wireFolderActions();
  wireFileActions();
  wireSearchAutocomplete();
  wireSaveSearch();
  wireCheckInOut();
  wireEditForm();
  wireNewFolderModal();
  loadSidebarFolders();
});

/** Submit a single file upload */
async function submitSingleFile(form) {
  const fd = new FormData(form);

  // FIXED: Resolve folder_id from one canonical source.
  // _currentFolderId is set when modal opened inside a folder page.
  // Otherwise, read from the visible dropdown and write into the hidden input.
  let folderId = _currentFolderId;
  if (!folderId) {
    const visibleSel = document.getElementById('folder-select-visible');
    folderId = visibleSel?.value ?? '';
  }
  if (!folderId) {
    toast('Please select a target folder before uploading.', 'error');
    return;
  }
  // Always explicitly set folder_id in FormData (overrides whatever was there)
  fd.set('folder_id', folderId);

  // Build name from filename if the name field is absent
  if (!fd.get('name')) fd.set('name', document.getElementById('file-input').files[0]?.name ?? 'Document');
  setProgress(5, 'Uploading…');
  const btn = document.getElementById('upload-submit-btn');
  btn.disabled = true;
  btn.innerHTML = '<span class="dms-spinner"></span> Uploading…';
  try {
    await uploadWithProgress(fd);
  } catch (err) {
    toast('Upload failed: ' + (err.message ?? 'Unknown error'), 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '⬆ Upload File';
  }
}

/** XHR-based upload to track real progress */
function uploadWithProgress(fd) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    _uploadXhr = xhr;
    xhr.open('POST', `${API}/files`);
    xhr.withCredentials = true;
    xhr.setRequestHeader('Accept', 'application/json');
    const csrf = document.querySelector('meta[name=csrf-token]')?.content;
    if (csrf) xhr.setRequestHeader('X-CSRF-TOKEN', csrf);

    xhr.upload.addEventListener('progress', (e) => {
      if (e.lengthComputable) {
        const pct = Math.round((e.loaded / e.total) * 90);
        setProgress(pct, `Uploading… ${pct}%`);
      }
    });

    xhr.addEventListener('load', () => {
      _uploadXhr = null;
      const json = JSON.parse(xhr.responseText || '{}');
      if (xhr.status >= 200 && xhr.status < 300) {
        setProgress(100, 'Done!');
        const status = json.data?.approval_status ?? 'published';
        let msg = json.message;
        if (!json.is_duplicate && !json.is_new_version) {
          if (status === 'pending_dept') {
            msg = '✓ Submitted for department approval — track it under Approvals.';
          } else if (status === 'pending_system') {
            msg = '✓ Submitted — awaiting system administrator approval.';
          } else if (status === 'published') {
            msg = '✓ File uploaded successfully.';
          }
        } else if (json.is_duplicate) {
          msg = '⚠ This exact file already exists in this folder.';
        } else if (json.is_new_version) {
          msg = '✓ New version uploaded.';
        }
        toast(msg, json.is_duplicate ? 'warning' : 'success');
        closeModal('upload-modal');
        setTimeout(() => window.location.reload(), 800);
        resolve(json);
      } else {
        reject({ message: json.message ?? 'Upload failed', errors: json.errors });
      }
    });
    xhr.addEventListener('error', () => { _uploadXhr = null; reject({ message: 'Network error during upload' }); });
    xhr.addEventListener('abort', () => { _uploadXhr = null; reject({ message: 'Upload cancelled' }); });
    xhr.send(fd);
  });
}

async function submitMultipleFiles() {
  if (!_multiFiles.length) { toast('No files selected', 'error'); return; }
  const btn = document.getElementById('upload-submit-btn');
  btn.disabled = true;
  // FIXED: use same canonical folder resolution as submitSingleFile
  let folderId = _currentFolderId;
  if (!folderId) {
    const visibleSel = document.getElementById('folder-select-visible');
    folderId = visibleSel?.value ?? '';
  }
  if (!folderId) { toast('Please select a target folder', 'error'); btn.disabled = false; return; }

  let done = 0;
  setProgress(0, `Uploading 0 / ${_multiFiles.length}`);

  for (const file of _multiFiles) {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('folder_id', folderId);
    fd.append('name', file.name);
    fd.append('document_type', document.getElementById('doc-type-select')?.value || 'Other');
    fd.append('upload_type', 'multiple');
    const csrf = document.querySelector('meta[name=csrf-token]')?.content;
    if (csrf) fd.append('_token', csrf);
    try {
      await api('POST', '/file', fd, true);
      done++;
      const pct = Math.round((done / _multiFiles.length) * 100);
      setProgress(pct, `Uploading ${done} / ${_multiFiles.length}`);
    } catch (err) {
      toast(`Failed: ${file.name} — ${err.message}`, 'error');
    }
  }
  toast(`✓ Uploaded ${done} of ${_multiFiles.length} files.`);
  closeModal('upload-modal');
  setTimeout(() => window.location.reload(), 800);
}

function setProgress(pct, label) {
  const bar = document.getElementById('upload-progress-bar');
  const fill = document.getElementById('progress-fill');
  const lbl = document.getElementById('upload-progress-label');
  if (!bar) return;
  if (pct > 0) bar.style.display = 'block';
  if (fill) fill.style.width = pct + '%';
  if (lbl) lbl.textContent = label;
}

/* ─────────────────────────────────────────────────────────────
   3.  FOLDER ACTIONS — create, rename, delete, move
───────────────────────────────────────────────────────────── */
function wireNewFolderModal() {
  // "New Folder" button opens inline modal (or route returns form page)
  // We intercept the sidebar + header + document-index "New Folder" links
  document.querySelectorAll('a[href*="/folders/create"]').forEach(link => {
    link.addEventListener('click', e => {
      e.preventDefault();
      let parentId = null;
      try {
        const url = new URL(link.href, window.location.origin);
        parentId = url.searchParams.get('parent_id');
      } catch (_) {}
      openNewFolderModal(parentId);
    });
  });
}

function openNewFolderModal(prefillParentId = null) {
  // Rebuild modal so visibility UI stays in sync with role/scoping updates
  document.getElementById('new-folder-modal')?.remove();
  if (!document.getElementById('new-folder-modal')) {
    const html = `
    <div class="modal-overlay" id="new-folder-modal" onclick="closeOnOverlay(event,'new-folder-modal')" style="display:none">
      <div class="dms-modal" style="max-width:420px">
        <div class="dms-modal-header">
          <div class="dms-modal-title"><i class="bi bi-folder-plus me-1"></i> New Folder</div>
          <button class="dms-modal-close" onclick="closeModal('new-folder-modal')">✕</button>
        </div>
        <div class="dms-modal-body" style="padding:20px">
          <div class="form-group" style="margin-bottom:14px">
            <label class="form-label">Folder Name <span class="req">*</span></label>
            <input class="form-control" id="nf-name" type="text" placeholder="e.g. Finance Documents 2026" autofocus>
          </div>
          <div class="form-group" style="margin-bottom:14px">
            <label class="form-label">Parent Folder</label>
            <select class="form-control form-select" id="nf-parent">
              <option value="">— Root (no parent) —</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:20px" id="nf-visibility-wrap">
            <label class="form-label">Who can see this folder?</label>
            <select class="form-control form-select" id="nf-visibility"></select>
            <div id="nf-visibility-hint" style="font-size:11px;color:#6b7280;margin-top:6px;line-height:1.45"></div>
            <div style="font-size:11px;color:#9ca3af;margin-top:4px">
              <strong>Parent folder</strong> = put this inside an existing folder, or leave as root.
            </div>
          </div>
          <div style="display:flex;gap:10px">
            <button class="btn btn-outline" onclick="closeModal('new-folder-modal')">Cancel</button>
            <button class="btn btn-primary" id="nf-submit" onclick="submitNewFolder()">
              <i class="bi bi-folder-plus me-1"></i>Create Folder
            </button>
          </div>
        </div>
      </div>
    </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }
  // Populate parent dropdown (preselect when creating a sub-folder)
  api('GET', '/dropdowns/folders').then(data => {
    const sel = document.getElementById('nf-parent');
    if (!sel) return;
    sel.innerHTML = '<option value="">— Root (top level) —</option>';
    (data ?? []).forEach(f => sel.appendChild(new Option(f.name, f.id)));
    if (prefillParentId) {
      sel.value = String(prefillParentId);
    }
  }).catch(() => {});
  setupNewFolderVisibilityField();
  openModal('new-folder-modal');
  setTimeout(() => document.getElementById('nf-name')?.focus(), 100);
}

async function submitNewFolder() {
  const name = document.getElementById('nf-name')?.value.trim();
  const parent_id = document.getElementById('nf-parent')?.value || null;
  const visibility_scope = document.getElementById('nf-visibility')?.value ?? 'private';
  if (!name) { toast('Folder name is required', 'error'); return; }
  const btn = document.getElementById('nf-submit');
  btn.disabled = true; btn.innerHTML = '<span class="dms-spinner"></span> Creating…';
  try {
    const res = await api('POST', '/folders', { name, parent_id, visibility_scope });
    const folder = res.data ?? res;
    toast(`✓ Folder "${folder?.name ?? name}" created`);
    closeModal('new-folder-modal');
    const id = folder?.id;
    if (id) {
      // Always land in the new folder; ?upload=1 opens the upload dialog when permitted
      window.location.href = `/folders/${id}?upload=1`;
    } else {
      setTimeout(() => window.location.reload(), 600);
    }
  } catch (err) {
    toast('Failed: ' + (err.message ?? 'Unknown error'), 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-folder-plus me-1"></i>Create Folder';
  }
}

function wireFolderActions() {
  // Intercept HTML-form folder DELETE submissions → AJAX
  document.querySelectorAll('form[action*="/folders/"]').forEach(form => {
    const method = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
    if (method !== 'DELETE') return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!(await confirm2('Delete this folder and ALL its contents? This cannot be undone.'))) return;
      const url = form.action;
      const id = url.split('/folders/')[1]?.split('/')[0];
      try {
        await api('DELETE', `/folders/${id}`);
        toast('✓ Folder deleted');
        const row = form.closest('.folder-list-row, .folder-card, tr');
        row ? row.remove() : setTimeout(() => window.location.reload(), 500);
      } catch (err) { toast('Delete failed: ' + err.message, 'error'); }
    });
  });

  // Rename / edit folder forms
  document.querySelectorAll('form[action*="/folders/"]').forEach(form => {
    const method = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
    if (method !== 'PUT' && method !== 'PATCH') return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const url = form.action;
      const id = url.split('/folders/')[1]?.split('/')[0];
      const data = Object.fromEntries(new FormData(form));
      delete data._token; delete data._method;
      try {
        await api('PUT', `/folders/${id}`, data);
        toast('✓ Folder updated');
        window.history.back();
      } catch (err) { toast('Update failed: ' + err.message, 'error'); }
    });
  });
}

/* ─────────────────────────────────────────────────────────────
   4.  FILE ACTIONS — view, download, delete, edit metadata
───────────────────────────────────────────────────────────── */
function wireFileActions() {
  // Intercept delete forms for files
  document.querySelectorAll('form[action*="/files/"]').forEach(form => {
    const method = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
    if (method !== 'DELETE') return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!(await confirm2('Permanently delete this file?'))) return;
      const url = form.action;
      const id = url.split('/files/')[1]?.split('/')[0];
      try {
        await api('DELETE', `/files/${id}`);
        toast('✓ File deleted');
        const row = form.closest('.folder-list-row, tr');
        row ? row.remove() : setTimeout(() => window.location.reload(), 500);
      } catch (err) { toast('Delete failed: ' + err.message, 'error'); }
    });
  });

  // Download buttons — use API signed URL
  document.querySelectorAll('a[href*="/files/"][href*="/download"]').forEach(link => {
    link.addEventListener('click', async (e) => {
      e.preventDefault();
      const id = link.href.match(/\/files\/(\d+)\/download/)?.[1];
      if (!id) return;
      await downloadVersion(id);
    });
  });
}

/* ─────────────────────────────────────────────────────────────
   5.  EDIT METADATA FORM (files/edit.blade.php)
───────────────────────────────────────────────────────────── */
function wireEditForm() {
  const form = document.querySelector('form[action*="/files/"][method="POST"]');
  if (!form) return;
  const methodInput = form.querySelector('input[name="_method"]');
  if (!methodInput || methodInput.value.toUpperCase() !== 'PUT') return;

  // Native POST → Laravel redirect to preview. Do not AJAX:
  // history.back() skipped reload, and FormData→object broke custom_fields[].
  form.addEventListener('submit', () => {
    const btn = form.querySelector('[type="submit"]');
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<span class="dms-spinner"></span> Saving…';
    }
  });
}

/* ─────────────────────────────────────────────────────────────
   6.  CHECK-IN / CHECK-OUT
───────────────────────────────────────────────────────────── */
function wireCheckInOut() {
  // Check-out button
  document.querySelectorAll('[data-action="checkout"]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id = btn.dataset.fileId;
      if (!id) return;
      try {
        await api('POST', `/files/${id}/checkout`);
        toast('✓ File checked out — you can now edit it.');
        updateCheckoutUI(id, 'out');
      } catch (err) { toast('Check-out failed: ' + err.message, 'error'); }
    });
  });

  // Check-in button — optional new file version
  document.querySelectorAll('[data-action="checkin"]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id = btn.dataset.fileId;
      if (!id) return;
      const fileInput = document.getElementById('checkin-file-input');
      if (fileInput && !fileInput.files.length) {
        fileInput.click();
        fileInput.onchange = () => btn.click();
        return;
      }
      if (fileInput?.files.length) {
        const fd = new FormData();
        fd.append('file', fileInput.files[0]);
        const csrf = document.querySelector('meta[name=csrf-token]')?.content;
        if (csrf) fd.append('_token', csrf);
        try {
          await api('POST', `/files/${id}/checkin`, fd, true);
          toast('✓ New version checked in.');
          setTimeout(() => window.location.reload(), 600);
        } catch (err) { toast('Check-in failed: ' + err.message, 'error'); }
      } else {
        try {
          await api('POST', `/files/${id}/checkin`);
          toast('✓ File checked in (lock released).');
          updateCheckoutUI(id, 'in');
        } catch (err) { toast('Check-in failed: ' + err.message, 'error'); }
      }
    });
  });
}

function updateCheckoutUI(fileId, state) {
  const out = document.querySelector(`[data-action="checkout"][data-file-id="${fileId}"]`);
  const in_ = document.querySelector(`[data-action="checkin"][data-file-id="${fileId}"]`);
  if (state === 'out') {
    out?.style.setProperty('display', 'none');
    in_?.style.setProperty('display', 'inline-flex');
    const badge = document.getElementById(`checkout-badge-${fileId}`);
    if (badge) { badge.textContent = '🔒 Checked Out'; badge.style.color = '#dc2626'; }
  } else {
    out?.style.setProperty('display', 'inline-flex');
    in_?.style.setProperty('display', 'none');
    const badge = document.getElementById(`checkout-badge-${fileId}`);
    if (badge) { badge.textContent = '✓ Available'; badge.style.color = '#16a34a'; }
  }
}

/* ─────────────────────────────────────────────────────────────
   7.  VERSION HISTORY — load dynamically in preview page
───────────────────────────────────────────────────────────── */
async function loadVersionHistory(fileId) {
  const container = document.getElementById('version-history-container');
  if (!container) return;
  const canEdit = container.dataset.canEdit === '1';
  window._versionFileId = fileId;
  container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Loading versions…</em>';
  try {
    const res = await api('GET', `/files/${fileId}/versions`);
    const versions = res.data ?? [];
    window._versionList = versions;
    const latestVersion = Math.max(...versions.map(v => v.version), 0);
    if (!versions.length) { container.innerHTML = '<em style="font-size:13px;color:#9ca3af">No version history.</em>'; return; }

    const options = versions.map(v =>
      `<option value="${v.id}">v${v.version}${v.version === latestVersion ? ' (current)' : ''}</option>`
    ).join('');

    container.innerHTML = `
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;padding:10px;background:#f8fafc;border-radius:8px;border:1px solid #e5e7eb">
        <span style="font-size:12px;font-weight:600;color:#374151">Compare:</span>
        <select id="cmp-a" class="form-select form-select-sm" style="width:auto">${options}</select>
        <span style="font-size:12px;color:#9ca3af">vs</span>
        <select id="cmp-b" class="form-select form-select-sm" style="width:auto">${options}</select>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="compareSelectedVersions()">
          <i class="bi bi-columns-gap"></i> Compare
        </button>
      </div>
      <div id="version-compare-result" style="display:none;margin-bottom:14px"></div>
      <table style="width:100%;font-size:13px;border-collapse:collapse">
        <thead><tr style="border-bottom:2px solid #f0f0f0;color:#6b7280">
          <th style="padding:6px 0;text-align:left">Version</th>
          <th style="padding:6px 0;text-align:left">Date</th>
          <th style="padding:6px 0;text-align:left">Size</th>
          <th style="padding:6px 0;text-align:left">Uploaded By</th>
          <th style="padding:6px 0;text-align:left">Actions</th>
        </tr></thead>
        <tbody>${versions.map(v => `
          <tr style="border-bottom:1px solid #f9fafb">
            <td style="padding:8px 0;font-weight:600">v${v.version}${v.version === latestVersion ? ' <span style="color:#16a34a;font-size:11px">(current)</span>' : ''}</td>
            <td style="padding:8px 0;color:#374151">${new Date(v.created_at).toLocaleDateString()}</td>
            <td style="padding:8px 0;color:#6b7280">${fmtSize(v.file_size ?? 0)}</td>
            <td style="padding:8px 0;color:#6b7280">${escapeHtml(v.uploaded_by?.name ?? '—')}</td>
            <td style="padding:8px 0">
              <div style="display:flex;gap:6px;flex-wrap:wrap">
                <button onclick="downloadVersion(${v.id})" class="btn btn-outline btn-sm" title="Download">⬇</button>
                ${canEdit && v.version !== latestVersion ? `<button onclick="rollbackVersion(${v.id}, ${v.version})" class="btn btn-outline btn-sm" title="Restore this version as latest">↩ Restore</button>` : ''}
              </div>
            </td>
          </tr>`).join('')}
        </tbody>
      </table>`;

    // Default compare: previous vs current
    const selA = document.getElementById('cmp-a');
    const selB = document.getElementById('cmp-b');
    if (selA && selB && versions.length >= 2) {
      const sorted = [...versions].sort((a, b) => b.version - a.version);
      selA.value = String(sorted[1].id);
      selB.value = String(sorted[0].id);
    }
  } catch { container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load versions.</em>'; }
}

async function compareSelectedVersions() {
  const fileId = window._versionFileId;
  const a = document.getElementById('cmp-a')?.value;
  const b = document.getElementById('cmp-b')?.value;
  const out = document.getElementById('version-compare-result');
  if (!fileId || !a || !b || !out) return;
  if (a === b) { toast('Select two different versions', 'error'); return; }
  out.style.display = 'block';
  out.innerHTML = '<em style="font-size:13px;color:#9ca3af">Comparing…</em>';
  try {
    const res = await api('GET', `/files/${fileId}/compare?version_a=${a}&version_b=${b}`);
    const d = res.data ?? res;
    const fields = Object.entries(d.fields || {}).map(([k, [va, vb]]) => {
      const changed = String(va) !== String(vb);
      return `<tr style="${changed ? 'background:#fffbeb' : ''}">
        <td style="padding:6px 8px;font-weight:600;color:#6b7280;text-transform:capitalize">${escapeHtml(k.replace(/_/g,' '))}</td>
        <td style="padding:6px 8px">${escapeHtml(va ?? '—')}</td>
        <td style="padding:6px 8px">${escapeHtml(vb ?? '—')}</td>
      </tr>`;
    }).join('');
    const meta = Object.entries(d.metadata_diff || {}).map(([k, [va, vb]]) =>
      `<tr style="background:#fffbeb">
        <td style="padding:6px 8px;font-weight:600;color:#6b7280">${escapeHtml(k)}</td>
        <td style="padding:6px 8px">${escapeHtml(va ?? '—')}</td>
        <td style="padding:6px 8px">${escapeHtml(vb ?? '—')}</td>
      </tr>`
    ).join('');
    out.innerHTML = `
      <div style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff">
        <div style="padding:10px 12px;background:#f8fafc;border-bottom:1px solid #e5e7eb;font-size:13px;font-weight:600">
          Comparing v${d.version_a?.version} vs v${d.version_b?.version}
          ${d.identical ? ' <span style="color:#16a34a;font-weight:500">(identical content)</span>' : ''}
        </div>
        <table style="width:100%;font-size:12px;border-collapse:collapse">
          <thead><tr style="border-bottom:1px solid #f0f0f0;color:#6b7280">
            <th style="padding:6px 8px;text-align:left">Field</th>
            <th style="padding:6px 8px;text-align:left">v${d.version_a?.version}</th>
            <th style="padding:6px 8px;text-align:left">v${d.version_b?.version}</th>
          </tr></thead>
          <tbody>${fields}${meta}</tbody>
        </table>
        ${d.text?.changed ? `
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:0;border-top:1px solid #e5e7eb">
            <div style="padding:10px;border-right:1px solid #e5e7eb">
              <div style="font-size:11px;font-weight:600;color:#6b7280;margin-bottom:6px">Text preview (v${d.version_a?.version}) — ${d.text.a_length} chars</div>
              <pre style="white-space:pre-wrap;font-size:11px;max-height:180px;overflow:auto;margin:0;background:#f9fafb;padding:8px;border-radius:6px">${escapeHtml(d.text.a_preview || '(empty)')}</pre>
            </div>
            <div style="padding:10px">
              <div style="font-size:11px;font-weight:600;color:#6b7280;margin-bottom:6px">Text preview (v${d.version_b?.version}) — ${d.text.b_length} chars</div>
              <pre style="white-space:pre-wrap;font-size:11px;max-height:180px;overflow:auto;margin:0;background:#f9fafb;padding:8px;border-radius:6px">${escapeHtml(d.text.b_preview || '(empty)')}</pre>
            </div>
          </div>` : `<div style="padding:10px 12px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb">Extracted text unchanged between these versions.</div>`}
      </div>`;
  } catch (err) {
    out.innerHTML = `<em style="color:#dc2626;font-size:13px">Compare failed: ${err.message || 'error'}</em>`;
  }
}

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

async function rollbackVersion(versionFileId, versionNum) {
  if (!confirm(`Restore version v${versionNum} as a new latest version?`)) return;
  try {
    const res = await api('POST', `/files/${versionFileId}/rollback`);
    toast(res.message || '✓ Version restored.');
    const newId = res.data?.id;
    setTimeout(() => {
      window.location.href = newId ? `/files/${newId}` : window.location.href;
      if (!newId) window.location.reload();
    }, 600);
  } catch (err) { toast('Rollback failed: ' + err.message, 'error'); }
}

/** Open check-in flow from folder list (checks out holder must use preview page). */
function openCheckinModal(fileId) {
  window.location.href = `/files/${fileId}`;
}

async function downloadVersion(fileId) {
  if (!fileId) { toast('No file selected.', 'error'); return; }
  const btn = document.querySelector(`[data-action="download"][data-file-id="${fileId}"]`);
  const origText = btn ? btn.innerHTML : null;
  if (btn) { btn.disabled = true; btn.innerHTML = '<span class="dms-spinner"></span> Preparing…'; }
  try {
    const res = await api('GET', `/files/${fileId}/download`);
    if (!res.download_url) throw new Error('No download URL returned from server.');
    // Open in new tab — triggers browser download
    const a = document.createElement('a');
    a.href = res.download_url;
    a.target = '_blank';
    a.download = res.file_name ?? 'download';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    toast('✓ Download started');
  } catch (err) {
    console.error('[DMS] Download failed:', err);
    toast('Download failed: ' + (err.message ?? 'Server error'), 'error');
  } finally {
    if (btn) { btn.disabled = false; btn.innerHTML = origText ?? '⬇ Download'; }
  }
}

/* ─────────────────────────────────────────────────────────────
   8.  SEARCH — autocomplete + save search
───────────────────────────────────────────────────────────── */
let _autocompleteTimeout;

function wireSearchAutocomplete() {
  // Quick search in topbar
  const topbarInput = document.querySelector('.topbar-search input[name="q"]');
  if (topbarInput) attachAutocomplete(topbarInput, 'topbar-autocomplete-list');

  // Basic search page only (explicit id — not OCR / advanced)
  const basicInput = document.getElementById('search-q-input');
  if (basicInput) attachAutocomplete(basicInput, 'search-autocomplete-list');
}

function attachAutocomplete(input, listId) {
  let list = document.getElementById(listId);
  if (!list) {
    list = document.createElement('div');
    list.id = listId;
    list.className = 'dms-autocomplete-list';
    const wrap = input.closest('.topbar-search') || input.parentElement;
    wrap.style.position = 'relative';
    wrap.appendChild(list);
  }

  input.setAttribute('autocomplete', 'off');

  input.addEventListener('input', () => {
    clearTimeout(_autocompleteTimeout);
    const q = input.value.trim();
    if (q.length < 2) { list.style.display = 'none'; return; }
    _autocompleteTimeout = setTimeout(() => fetchSuggestions(q, list, input), 280);
  });

  input.addEventListener('blur', () => setTimeout(() => { list.style.display = 'none'; }, 200));
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') list.style.display = 'none';
  });
}

async function fetchSuggestions(q, list, input) {
  try {
    // Use web suggest endpoint (session auth) — returns { suggestions: string[] }
    const res = await fetch(`/search/suggest?q=${encodeURIComponent(q)}`, {
      headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
      },
      credentials: 'same-origin',
    });
    const json = await res.json().catch(() => ({}));
    const items = json.suggestions ?? [];
    if (!items.length) { list.style.display = 'none'; return; }

    const isRecent = json.type === 'recent';
    list.innerHTML = `
      <div class="dms-autocomplete-header">${isRecent ? 'Recent searches' : 'Suggestions'}</div>
      ${items.map(s => {
        const text = typeof s === 'string' ? s : (s.name || String(s));
        return `<button type="button" class="dms-autocomplete-item" data-value="${escapeHtml(text)}">
          <span class="dms-autocomplete-text">${highlight(text, q)}</span>
        </button>`;
      }).join('')}`;

    list.querySelectorAll('.dms-autocomplete-item').forEach(btn => {
      btn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        input.value = btn.dataset.value || '';
        list.style.display = 'none';
        // Submit nearest search form if present
        const form = input.closest('form');
        if (form) form.submit();
      });
    });

    list.style.display = 'block';
  } catch {
    list.style.display = 'none';
  }
}

function highlight(text, q) {
  const safe = escapeHtml(String(text));
  const safeQ = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  return safe.replace(new RegExp(`(${safeQ})`, 'gi'), '<mark style="background:#fef9c3;border-radius:2px">$1</mark>');
}

/** Save search (on search result pages) */
function wireSaveSearch() {
  const saveBtn = document.getElementById('save-search-btn');
  if (!saveBtn) return;
  saveBtn.addEventListener('click', async () => {
    const params = new URLSearchParams(window.location.search);
    const q = params.get('q')
      || document.getElementById('search-q-input')?.value?.trim()
      || document.querySelector('input[name="q"]')?.value?.trim()
      || '';
    if (!q && !params.get('type') && !params.get('folder_id') && !params.get('confidentiality')
        && !params.get('date_from') && !params.get('date_to')) {
      toast('Nothing to save — enter a search query or filters first', 'warning');
      return;
    }
    const defaultName = q || 'Advanced search ' + new Date().toLocaleDateString();
    const name = prompt('Name for this saved search:', defaultName);
    if (!name) return;
    const filters = {};
    ['type', 'folder_id', 'confidentiality', 'date_from', 'date_to', 'include_ocr'].forEach(k => {
      if (params.get(k)) filters[k] = params.get(k);
    });
    try {
      await api('POST', '/search/save', { name, query: q, filters });
      toast('✓ Search saved — open Saved Searches anytime from the Search page');
    } catch (err) { toast('Could not save search: ' + err.message, 'error'); }
  });

  // Delete saved search
  document.querySelectorAll('form[action*="/search/saved/"]').forEach(form => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!(await confirm2('Delete this saved search?'))) return;
      const id = form.action.split('/saved/')[1]?.split('/')[0];
      try {
        await api('DELETE', `/search/saved/${id}`);
        toast('✓ Saved search deleted');
        form.closest('.folder-list-row, li')?.remove();
      } catch (err) { toast('Delete failed: ' + err.message, 'error'); }
    });
  });
}

/* ─────────────────────────────────────────────────────────────
   9.  SIDEBAR FOLDERS — load dynamically
───────────────────────────────────────────────────────────── */
async function loadSidebarFolders() {
  const container = document.querySelector('.sidebar-folders');
  if (!container) return;
  // If already rendered by Blade (server-side), skip
  if (container.children.length > 0) return;
  try {
    const data = await api('GET', '/dropdowns/folders');
    container.innerHTML = '';
    (data ?? []).slice(0, 20).forEach(f => {
      const a = document.createElement('a');
      a.href = `/folders/${f.id}`;
      a.className = 'folder-item';
      a.textContent = f.name.length > 18 ? f.name.slice(0, 18) + '…' : f.name;
      container.appendChild(a);
    });
    if (!data?.length) container.innerHTML = '<span style="font-size:12px;color:#9ca3af;padding:4px 16px">No folders yet</span>';
  } catch {}
}

/* ─────────────────────────────────────────────────────────────
   10.  SHARE / PERMISSIONS MODAL
───────────────────────────────────────────────────────────── */
function openShareModal(fileId) {
  if (!document.getElementById('share-modal')) {
    const html = `
    <div class="modal-overlay" id="share-modal" onclick="closeOnOverlay(event,'share-modal')" style="display:none">
      <div class="dms-modal" style="max-width:520px">
        <div class="dms-modal-header">
          <div class="dms-modal-title">🔒 Share Document</div>
          <button class="dms-modal-close" onclick="closeModal('share-modal')">✕</button>
        </div>
        <div class="dms-modal-body" style="padding:20px">
          <div id="share-current" style="margin-bottom:16px;font-size:13px;color:#6b7280">Loading permissions…</div>
          <div class="form-group" style="margin-bottom:10px">
            <label class="form-label">Add Employee</label>
            <select class="form-control form-select" id="share-employee-sel">
              <option value="">— Select employee —</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:16px">
            <label class="form-label">Permission Level</label>
            <select class="form-control form-select" id="share-perm-sel">
              <option value="view">View</option>
              <option value="download">Download</option>
              <option value="edit">Edit</option>
              <option value="admin">Admin</option>
            </select>
          </div>
          <div style="display:flex;gap:10px">
            <button class="btn btn-outline" onclick="closeModal('share-modal')">Cancel</button>
            <button class="btn btn-primary" id="share-submit-btn" onclick="submitShare()">🔒 Update Permissions</button>
          </div>
        </div>
      </div>
    </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }
  document.getElementById('share-modal').dataset.fileId = fileId;
  // Load employees
  api('GET', '/dropdowns/employees').then(data => {
    const sel = document.getElementById('share-employee-sel');
    sel.innerHTML = '<option value="">— Select employee —</option>';
    (data ?? []).forEach(e => sel.appendChild(new Option(`${e.name} (${e.employee_code})`, e.id)));
  });
  // Load current permissions
  api('GET', `/files/${fileId}`).then(res => {
    const perms = res.data?.permissions ?? [];
    const div = document.getElementById('share-current');
    div.innerHTML = perms.length
      ? perms.map(p => `<span style="display:inline-flex;align-items:center;gap:6px;background:#f0f4f8;border-radius:4px;padding:2px 8px;margin:2px;font-size:12px">${escapeHtml(p.name ?? p.employee?.name ?? '?')}: <strong>${escapeHtml(p.permission)}</strong><button type="button" class="btn btn-sm btn-outline" style="padding:0 6px;font-size:11px" onclick="revokeShare(${p.employee_id})">✕</button></span>`).join('')
      : '<em>No custom permissions — inherits folder visibility.</em>';
  }).catch(() => {});
  openModal('share-modal');
}

async function revokeShare(employeeId) {
  const modal = document.getElementById('share-modal');
  const fileId = modal?.dataset.fileId;
  if (!fileId || !employeeId) return;
  try {
    await api('POST', `/files/${fileId}/permissions`, { revoke_employee_ids: [employeeId] });
    toast('✓ Access revoked');
    openShareModal(fileId);
  } catch (err) { toast('Revoke failed: ' + err.message, 'error'); }
}

async function submitShare() {
  const modal = document.getElementById('share-modal');
  const fileId = modal?.dataset.fileId;
  const empId = document.getElementById('share-employee-sel')?.value;
  const perm = document.getElementById('share-perm-sel')?.value;
  if (!empId) { toast('Select an employee', 'error'); return; }
  const btn = document.getElementById('share-submit-btn');
  btn.disabled = true; btn.innerHTML = '<span class="dms-spinner"></span> Saving…';
  try {
    await api('POST', `/files/${fileId}/permissions`, { permissions: [{ employee_id: empId, permission: perm }] });
    toast('✓ Permissions updated');
    closeModal('share-modal');
  } catch (err) { toast('Failed: ' + err.message, 'error'); }
  finally { btn.disabled = false; btn.innerHTML = '🔒 Update Permissions'; }
}

/* ─────────────────────────────────────────────────────────────
   11.  OCR RESULT PANEL
───────────────────────────────────────────────────────────── */
async function loadOcrResult(fileId) {
  const container = document.getElementById('ocr-result-container');
  if (!container) return;
  container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Loading OCR text…</em>';
  try {
    const res = await api('GET', `/files/${fileId}`);
    const meta = res.data?.metadata ?? {};
    const ocrText = meta.ocr_text;
    if (meta.confidentiality === 'confidential') {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Extracted text is hidden for confidential documents.</em>';
    } else if (ocrText) {
      container.innerHTML = `
        <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;
             font-family:monospace;font-size:12px;line-height:1.6;white-space:pre-wrap;max-height:300px;overflow-y:auto">
          ${escapeHtml(ocrText)}
        </div>`;
    } else {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">No OCR text available. OCR runs automatically on upload for PDFs and images.</em>';
    }
  } catch { container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load OCR text.</em>'; }
}

async function loadAiSummary(fileId) {
  const container = document.getElementById('ai-summary-container');
  if (!container) return;
  try {
    const res = await api('GET', `/files/${fileId}`);
    const meta = res.data?.metadata ?? {};
    const summary = meta.ai_summary;
    const status = meta.ai_processing_status;

    if (summary) {
      container.innerHTML = `
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px;
             font-size:14px;line-height:1.6;color:#166534">
          ${escapeHtml(summary)}
        </div>`;
    } else if (status === 'skipped_confidential') {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">AI processing skipped for confidential documents.</em>';
    } else if (status === 'processing') {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Generating summary…</em>';
    } else if (status === 'skipped_no_text') {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Not enough text content for AI summarization.</em>';
    } else {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">No AI summary yet. Summaries are generated automatically after upload when text is available.</em>';
    }
  } catch {
    container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load AI summary.</em>';
  }
}

async function applyAiTags(fileId, applyDocumentType = false) {
  try {
    const res = await api('POST', `/files/${fileId}/ai/apply-tags`, {
      apply_document_type: applyDocumentType,
    });
    toast(res.message || 'AI tags applied');
    const tagsInput = document.getElementById('tags-input');
    if (tagsInput && res.data?.tags) tagsInput.value = res.data.tags;
    loadAiSummary(fileId);
    location.reload();
  } catch (err) {
    toast('Failed: ' + err.message, 'error');
  }
}

async function reprocessAi(fileId) {
  try {
    toast('Running AI analysis…', 'info', 2000);
    await api('POST', `/files/${fileId}/ai/reprocess`);
    toast('AI analysis complete');
    location.reload();
  } catch (err) {
    toast('Failed: ' + err.message, 'error');
  }
}

function escapeHtml(text) {
  return String(text)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/* ─────────────────────────────────────────────────────────────
   12.  BARCODE/QR SCANNER (camera + ZXing fallback for desktop)
───────────────────────────────────────────────────────────── */
let _barcodeStream = null;
let _barcodeLooping = false;
let _zxingControls = null;
let _zxingReader = null;

function ensureBarcodeModal() {
  if (document.getElementById('barcode-modal')) return;
  const html = `
    <div class="modal-overlay" id="barcode-modal" style="display:none" onclick="closeOnOverlay(event,'barcode-modal')">
      <div class="dms-modal" style="max-width:480px">
        <div class="dms-modal-header">
          <div class="dms-modal-title">📷 Barcode / QR Scanner</div>
          <button class="dms-modal-close" onclick="closeBarcodeScanner()">✕</button>
        </div>
        <div class="dms-modal-body" style="padding:20px;text-align:center">
          <video id="barcode-video" autoplay playsinline muted style="width:100%;border-radius:8px;background:#000;max-height:280px"></video>
          <div id="barcode-result" style="margin-top:14px;font-size:13px;color:#6b7280;min-height:24px">Point camera at a barcode or QR code…</div>
          <div style="margin-top:16px;display:flex;gap:10px;justify-content:center">
            <button class="btn btn-outline" onclick="closeBarcodeScanner()">Close</button>
          </div>
        </div>
      </div>
    </div>`;
  document.body.insertAdjacentHTML('beforeend', html);
}

function applyBarcodeValue(val) {
  const targetId = window._barcodeTargetInputId;
  const input = targetId ? document.getElementById(targetId) : null;
  if (input) {
    input.value = val;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    toast('Barcode filled into form.', 'success');
  } else {
    window.location.href = `/search?q=${encodeURIComponent(val)}`;
  }
}

function loadScriptOnce(src) {
  return new Promise((resolve, reject) => {
    const existing = document.querySelector(`script[src="${src}"]`);
    if (existing) {
      if (existing.dataset.loaded === '1') return resolve();
      existing.addEventListener('load', () => resolve());
      existing.addEventListener('error', () => reject(new Error('Script failed')));
      return;
    }
    const s = document.createElement('script');
    s.src = src;
    s.async = true;
    s.onload = () => { s.dataset.loaded = '1'; resolve(); };
    s.onerror = () => reject(new Error('Failed to load scanner library'));
    document.head.appendChild(s);
  });
}

async function loadZXing() {
  if (window.ZXingBrowser) return window.ZXingBrowser;
  await loadScriptOnce('https://cdn.jsdelivr.net/npm/@zxing/browser@0.1.5/umd/zxing-browser.min.js');
  if (!window.ZXingBrowser) throw new Error('ZXing not available');
  return window.ZXingBrowser;
}

async function openBarcodeScanner(opts = {}) {
  const targetInputId = opts.targetInputId || null;
  window._barcodeTargetInputId = targetInputId;
  ensureBarcodeModal();

  if (!navigator.mediaDevices?.getUserMedia) {
    toast('Camera not available. Type the barcode into the field manually.', 'warning', 6000);
    document.getElementById(targetInputId)?.focus();
    return;
  }

  const resultEl = document.getElementById('barcode-result');
  if (resultEl) {
    resultEl.textContent = 'Starting camera…';
    resultEl.style.color = '#6b7280';
  }

  // Prefer ZXing on desktop — BarcodeDetector is often missing/partial on Windows Chrome/Edge
  try {
    await startZXingScanner();
    return;
  } catch (err) {
    console.warn('ZXing scanner failed, trying BarcodeDetector', err);
  }

  if ('BarcodeDetector' in window) {
    try {
      _barcodeStream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' } },
      });
      document.getElementById('barcode-video').srcObject = _barcodeStream;
      openModal('barcode-modal');
      startNativeBarcodeLoop();
      return;
    } catch (err) {
      console.warn('Native barcode camera failed', err);
    }
  }

  toast('Could not start camera scanner. Allow camera permission, or type the barcode manually.', 'warning', 7000);
  document.getElementById(targetInputId)?.focus();
}

async function startZXingScanner() {
  const ZXingBrowser = await loadZXing();
  openModal('barcode-modal');
  const video = document.getElementById('barcode-video');
  const resultEl = document.getElementById('barcode-result');
  if (resultEl) resultEl.textContent = 'Point camera at a barcode or QR code…';

  _zxingReader = new ZXingBrowser.BrowserMultiFormatReader();
  _barcodeLooping = true;

  _zxingControls = await _zxingReader.decodeFromVideoDevice(undefined, video, (result, err) => {
    if (!_barcodeLooping) return;
    if (result?.getText) {
      const val = result.getText();
      if (resultEl) {
        resultEl.innerHTML = `✓ Detected: <strong>${escapeHtml(val)}</strong>`;
        resultEl.style.color = '#16a34a';
      }
      closeBarcodeScanner();
      applyBarcodeValue(val);
    }
  });
}

async function startNativeBarcodeLoop() {
  _barcodeLooping = true;
  const detector = new BarcodeDetector({ formats: ['qr_code','code_128','code_39','ean_13','pdf417','data_matrix'] });
  const video = document.getElementById('barcode-video');
  const resultEl = document.getElementById('barcode-result');
  while (_barcodeLooping) {
    await new Promise(r => setTimeout(r, 400));
    if (!video || video.readyState < 2) continue;
    try {
      const codes = await detector.detect(video);
      if (codes.length) {
        const val = codes[0].rawValue;
        if (resultEl) {
          resultEl.innerHTML = `✓ Detected: <strong>${escapeHtml(val)}</strong>`;
          resultEl.style.color = '#16a34a';
        }
        closeBarcodeScanner();
        applyBarcodeValue(val);
        break;
      }
    } catch {}
  }
}

function closeBarcodeScanner() {
  _barcodeLooping = false;
  try { _zxingControls?.stop(); } catch {}
  _zxingControls = null;
  try { _zxingReader?.reset(); } catch {}
  _zxingReader = null;
  if (_barcodeStream) {
    _barcodeStream.getTracks().forEach(t => t.stop());
    _barcodeStream = null;
  }
  const video = document.getElementById('barcode-video');
  if (video?.srcObject) {
    try { video.srcObject.getTracks().forEach(t => t.stop()); } catch {}
    video.srcObject = null;
  }
  closeModal('barcode-modal');
}

/* ─────────────────────────────────────────────────────────────
   13.  DASHBOARD — live stats refresh
───────────────────────────────────────────────────────────── */
async function refreshDashboardStats() {
  try {
    const [foldersRes, filesRes] = await Promise.all([
      api('GET', '/folders?parent_id=null'),
      api('GET', '/files?per_page=1'),
    ]);
    const statNums = document.querySelectorAll('.stat-num');
    if (statNums[0]) statNums[0].textContent = foldersRes.meta?.total ?? foldersRes.data?.length ?? '—';
    if (statNums[1]) statNums[1].textContent = filesRes.meta?.total ?? '—';
  } catch {}
}

/* ─────────────────────────────────────────────────────────────
   14.  DOCUMENT PREVIEW — load file detail via API
───────────────────────────────────────────────────────────── */
async function loadFilePreview(fileId) {
  const container = document.getElementById('file-detail-api');
  if (!container) return;
  try {
    const res = await api('GET', `/files/${fileId}`);
    const f = res.data;
    // Update any live-data elements on the preview page
    document.getElementById('file-name-live')?.querySelector('span') && (document.getElementById('file-name-live').querySelector('span').textContent = f.name);
    document.getElementById('file-version-badge')?.textContent && (document.getElementById('file-version-badge').textContent = `v${f.version}`);
    document.getElementById('scan-status-live')?.textContent && (document.getElementById('scan-status-live').textContent = f.virus_scan_status ?? 'pending');
    const dlBtn = document.querySelector('[data-action="download"][data-file-id]');
    if (dlBtn) dlBtn.dataset.fileId = fileId;
    loadVersionHistory(fileId);
    loadOcrResult(fileId);
    loadAiSummary(fileId);
  } catch {}
}

/* ─────────────────────────────────────────────────────────────
   15.  LOGOUT
───────────────────────────────────────────────────────────── */
document.getElementById('logout-form')?.addEventListener('submit', () => {
  localStorage.removeItem('dms_token');
});

/* ─────────────────────────────────────────────────────────────
   16.  AUTO-INIT — detect current page and bootstrap
───────────────────────────────────────────────────────────── */
(function autoInit() {
  localStorage.removeItem('dms_token');

  const path = window.location.pathname;

  // Dashboard
  if (path === '/dashboard') refreshDashboardStats();

  // File preview/show page
  const previewMatch = path.match(/^\/files\/(\d+)$/);
  if (previewMatch) loadFilePreview(previewMatch[1]);

  // Load version history button
  document.querySelectorAll('[data-action="load-versions"]').forEach(btn => {
    btn.addEventListener('click', () => loadVersionHistory(btn.dataset.fileId));
  });

  // Share buttons
  document.querySelectorAll('[data-action="share"]').forEach(btn => {
    btn.addEventListener('click', () => openShareModal(btn.dataset.fileId));
  });

  // Download buttons (api-driven)
  document.querySelectorAll('[data-action="download"]').forEach(btn => {
    btn.addEventListener('click', () => downloadVersion(btn.dataset.fileId));
  });

  // Barcode scan buttons
  document.querySelectorAll('[data-action="scan-barcode"]').forEach(btn => {
    btn.addEventListener('click', () => openBarcodeScanner());
  });

  document.querySelectorAll('[data-action="apply-ai-tags"]').forEach(btn => {
    btn.addEventListener('click', () => applyAiTags(btn.dataset.fileId, btn.dataset.applyType === '1'));
  });

  document.querySelectorAll('[data-action="ai-reprocess"]').forEach(btn => {
    btn.addEventListener('click', () => reprocessAi(btn.dataset.fileId));
  });

  // Add OCR hint banner HTML if not present in modal
  const modalBody = document.querySelector('#upload-modal .modal-body');
  if (modalBody && !document.getElementById('ocr-hint-banner')) {
    const banner = document.createElement('div');
    banner.id = 'ocr-hint-banner';
    banner.style.cssText = 'display:none;align-items:center;gap:8px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:10px 14px;font-size:13px;color:#1d4ed8;margin-bottom:12px';
    banner.innerHTML = '🔍 <span>This file will be automatically processed with OCR — text will be indexed for full-text search.</span>';
    const dropZone = document.getElementById('drop-zone');
    if (dropZone) dropZone.parentElement.insertBefore(banner, dropZone.nextSibling);
  }
})();

/* ─────────────────────────────────────────────────────────────
   17.  GLOBAL KEYBOARD SHORTCUTS
───────────────────────────────────────────────────────────── */
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    ['upload-modal','new-folder-modal','share-modal','barcode-modal'].forEach(id => closeModal(id));
  }
  // Ctrl/Cmd+U → open upload
  if ((e.ctrlKey || e.metaKey) && e.key === 'u') {
    e.preventDefault();
    openUploadModal(_currentFolderId);
  }
  // Ctrl/Cmd+K → focus search
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
    e.preventDefault();
    document.querySelector('.topbar-search input')?.focus();
  }
});


/* ─────────────────────────────────────────────────────────────
   19.  PROFILE PAGE — inline AJAX updates
───────────────────────────────────────────────────────────── */
(function initProfilePage() {
  if (!window.location.pathname.startsWith('/profile')) return;

  // Auto-preview avatar before upload
  const photoInput = document.getElementById('photo-input');
  if (photoInput) {
    photoInput.addEventListener('change', function () {
      const file = this.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => {
        const preview = document.getElementById('avatar-preview');
        if (preview) {
          preview.innerHTML = `<img src="${e.target.result}" alt="Preview" style="width:100%;height:100%;object-fit:cover">`;
        }
      };
      reader.readAsDataURL(file);
    });
  }
})();

/* initAdminBadge removed — pending employee badge is handled in layouts/app.blade.php for system admins */

/* ─────────────────────────────────────────────────────────────
   21.  FOLDER SEARCH — filter folder dropdown as user types
───────────────────────────────────────────────────────────── */
(function initFolderSearch() {
  // This runs after the upload modal is opened and folders are loaded
  // We inject a search box above the folder dropdown
  const observer = new MutationObserver(() => {
    const sel = document.getElementById('folder-select-visible');
    const row = document.getElementById('folder-select-row');
    if (!sel || !row || document.getElementById('folder-search-input')) return;

    const searchWrap = document.createElement('div');
    searchWrap.style.cssText = 'margin-bottom:6px';
    const searchInput = document.createElement('input');
    searchInput.id = 'folder-search-input';
    searchInput.className = 'form-control';
    searchInput.placeholder = '🔍 Filter folders…';
    searchInput.style.cssText = 'font-size:13px;padding:7px 12px';
    searchInput.addEventListener('input', function () {
      const q = this.value.toLowerCase();
      Array.from(sel.options).forEach(opt => {
        if (opt.value === '') return; // keep placeholder
        opt.style.display = opt.text.toLowerCase().includes(q) ? '' : 'none';
      });
    });
    row.querySelector('.form-group').insertBefore(searchWrap, sel);
    searchWrap.appendChild(searchInput);
  });

  const modal = document.getElementById('upload-modal');
  if (modal) observer.observe(modal, { childList: true, subtree: true, attributes: true });
})();

/* ─────────────────────────────────────────────────────────────
   22.  UPLOAD MODAL — ensure folder required validation
───────────────────────────────────────────────────────────── */
(function patchUploadValidation() {
  // Intercept the upload form submit to validate folder is selected
  document.addEventListener('submit', function (e) {
    const form = document.getElementById('upload-form');
    if (e.target !== form) return;

    const folderId = document.getElementById('upload-folder-id')?.value;
    const folderRow = document.getElementById('folder-select-row');
    const isHidden = folderRow && folderRow.style.display === 'none';

    // If folder row is visible (not pre-selected), validate
    if (!isHidden && !folderId) {
      e.preventDefault();
      e.stopPropagation();
      const sel = document.getElementById('folder-select-visible');
      if (sel) {
        sel.style.border = '1.5px solid #dc2626';
        sel.style.boxShadow = '0 0 0 3px rgba(220,38,38,.1)';
        sel.focus();
        // Reset styling after selection
        sel.addEventListener('change', function once() {
          sel.style.border = '';
          sel.style.boxShadow = '';
          sel.removeEventListener('change', once);
        });
      }
      toast('Please select a target folder before uploading.', 'error');
    }
  }, true); // capture phase
})();

/* ─────────────────────────────────────────────────────────────
   23.  ROLE-BASED UI — hide elements based on user permissions
        (permissions injected via meta tags in the layout)
───────────────────────────────────────────────────────────── */
(function initRoleBasedUI() {
  const permMeta = document.querySelector('meta[name="user-permissions"]');
  if (!permMeta) return;

  let userPerms = [];
  try { userPerms = JSON.parse(permMeta.content); } catch {}

  const hasPermission = (perm) => userPerms.includes(perm);

  // ── Upload: hide for anyone without upload_files (Viewer role never has it) ──
  if (!hasPermission('upload_files')) {
    // Hide all upload triggers — buttons, links, drag-drop zones
    document.querySelectorAll(
      '[onclick*="openUploadModal"], .btn[onclick*="Upload"], ' +
      '[data-action="upload"], #upload-trigger, .upload-btn, ' +
      'button[onclick*="upload"], a[href*="/upload"]'
    ).forEach(el => { el.style.display = 'none'; });
    // Also intercept direct calls in case onclick is inlined in Blade
    window.openUploadModal = function() {
      toast('Your account does not have permission to upload documents.', 'error');
    };
  }

  // ── Download: hide download button if no download_files permission ──
  if (!hasPermission('download_files')) {
    document.querySelectorAll(
      '[data-action="download"], a[href*="/download"], ' +
      'button[onclick*="download"], .download-btn'
    ).forEach(el => { el.style.display = 'none'; });
  }

  // ── Folder management: hide for non-managers ──
  if (!hasPermission('manage_folders')) {
    document.querySelectorAll(
      'a[href*="folder.create"], a[href*="/folders/create"], ' +
      '[data-action="new-folder"], .new-folder-btn'
    ).forEach(el => { el.style.display = 'none'; });
  }

  // ── Edit metadata: hide edit button for view-only users ──
  if (!hasPermission('edit_files')) {
    document.querySelectorAll('[data-action="edit-metadata"], .edit-metadata-btn').forEach(el => {
      el.style.display = 'none';
    });
  }

  // ── Delete: hide delete button for users without delete_files ──
  if (!hasPermission('delete_files')) {
    document.querySelectorAll('[data-action="delete"], .delete-btn').forEach(el => {
      el.style.display = 'none';
    });
  }

  // ── Admin / employee management: hide admin panels ──
  if (!hasPermission('manage_employees') && !hasPermission('manage_roles')) {
    document.querySelectorAll('.admin-only, [data-requires="admin"]').forEach(el => {
      el.style.display = 'none';
    });
  }
})();

/* Expose new functions to global scope */
window.switchTab = window.switchTab || function(){};
window.openUploadModal   = openUploadModal;   // expose the REAL function (defined above)
window.openModal           = openModal;
window.closeModal           = closeModal;
window.closeOnOverlay       = closeOnOverlay;
window.setUploadTab         = setUploadTab;
window.handleDragOver       = handleDragOver;
window.handleDragLeave      = handleDragLeave;
window.handleDrop           = handleDrop;
window.handleFileSelect     = handleFileSelect;
window.clearSelectedFile    = clearSelectedFile;
window.checkFileId          = checkFileId;
window.resetIdStatus        = resetIdStatus;
window.loadCustomFields     = loadCustomFields;
window.removeMultiFile      = removeMultiFile;
window.openNewFolderModal   = openNewFolderModal;
window.submitNewFolder      = submitNewFolder;
window.openShareModal       = openShareModal;
window.revokeShare          = revokeShare;
window.submitShare          = submitShare;
window.openBarcodeScanner   = openBarcodeScanner;
window.generateBarcodeValue = generateBarcodeValue;
window.closeBarcodeScanner  = closeBarcodeScanner;
window.downloadVersion      = downloadVersion;
window.loadVersionHistory   = loadVersionHistory;
window.rollbackVersion      = rollbackVersion;
window.compareSelectedVersions = compareSelectedVersions;
window.openCheckinModal     = openCheckinModal;
window.loadOcrResult        = loadOcrResult;
window.loadAiSummary        = loadAiSummary;
window.applyAiTags          = applyAiTags;
window.reprocessAi          = reprocessAi;
window.toast                = toast;
