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
// UI-REDESIGN START: safe upload list rendering
function escapeHtml(value) {
  const node = document.createElement('div');
  node.textContent = String(value ?? '');
  return node.innerHTML;
}
// UI-REDESIGN END
/** Return auth headers (Sanctum token stored in localStorage) */
function authHeaders(extra = {}) {
  const token = localStorage.getItem('dms_token');
  return {
    'Accept': 'application/json',
    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
    ...(token ? { 'Authorization': `Bearer ${token}` } : {}),
    ...extra,
  };
}

/** Generic JSON fetch wrapper */
async function api(method, path, body = null, isFormData = false) {
  const headers = isFormData ? authHeaders() : authHeaders({ 'Content-Type': 'application/json' });
  const opts = { method, headers };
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
  return userRoles().includes('Admin');
}

/** Visibility options for new-folder modal (labels + who can pick them) */
const FOLDER_VISIBILITY_OPTIONS = [
  { value: 'private', label: 'Only me (private)', hint: 'Only you can see and manage this folder.' },
  { value: 'dept', label: 'My department', hint: 'Everyone in your department can see this folder.' },
  { value: 'company', label: 'My company', hint: 'Everyone in your company (all offices) can see this folder.' },
  { value: 'all_org', label: 'Whole organization', hint: 'Everyone in your organization can see this folder.' },
];

function allowedVisibilityValues() {
  if (userIsAdmin()) return FOLDER_VISIBILITY_OPTIONS.map(o => o.value);
  const scope = document.querySelector('meta[name="user-data-scope"]')?.content ?? 'own_dept';
  if (scope === 'all_org') return ['private', 'dept', 'company', 'all_org'];
  if (scope === 'company') return ['private', 'dept', 'company'];
  return ['private', 'dept'];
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
  sel.value = 'private';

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
// UI-REDESIGN START: accessible modal focus and keyboard management
let _modalReturnFocus = null;

function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;

  _modalReturnFocus = document.activeElement;
  el.classList.add('active');
  el.style.display = 'flex';
  el.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  requestAnimationFrame(() => {
    const target = el.querySelector('[autofocus], input:not([type="hidden"]):not([disabled]), select:not([disabled]), button:not([disabled]), a[href]');
    target?.focus();
  });
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;

  el.classList.remove('active');
  el.style.display = 'none';
  el.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('modal-open');
  if (_modalReturnFocus instanceof HTMLElement) _modalReturnFocus.focus();
  _modalReturnFocus = null;
}

function closeOnOverlay(e, id) {
  if (e.target === e.currentTarget) closeModal(id);
}

document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape') return;
  const activeModal = document.querySelector('.modal-overlay.active');
  if (activeModal?.id) closeModal(activeModal.id);
});
// UI-REDESIGN END

/* ─────────────────────────────────────────────────────────────
   2.  UPLOAD MODAL — full single / multi / zip flow
───────────────────────────────────────────────────────────── */
let _currentFolderId = null;

function openUploadModal(folderId = null) {
  // console.log("hello");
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

resetUploadModal = function() {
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

// UI-REDESIGN START: unified single, multiple, folder, and ZIP picker behavior
function openUploadPicker() {
  const tab = document.getElementById('upload-type')?.value ?? 'single';
  document.getElementById(tab === 'folder' ? 'folder-input' : 'file-input')?.click();
}

/** Switch between Single / Multiple / Folder / ZIP tabs */
function setUploadTab(el, tab) {
  document.querySelectorAll('.upload-tab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
  document.querySelectorAll('.upload-tab').forEach(t => t.setAttribute('aria-selected', String(t === el)));
  document.getElementById('upload-type').value = tab;
  const fi = document.getElementById('file-input');
  if (!fi) return;
  if (tab === 'multiple') {
    fi.multiple = true;
    fi.accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.bmp,.tif,.tiff,.webp,.msg,.eml';
  } else if (tab === 'folder') {
    fi.multiple = false;
  } else if (tab === 'zip') {
    fi.multiple = false;
    fi.accept = '.zip';
  } else {
    fi.multiple = false;
    fi.accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.bmp,.tif,.tiff,.webp,.zip,.msg,.eml';
  }
  clearSelectedFile();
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
  if (tab === 'multiple' || tab === 'folder') {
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
  const files = e.target.files;
  if (!files.length) return;
  const tab = document.getElementById('upload-type')?.value ?? 'single';
  if (tab === 'multiple') {
    _multiFiles = [..._multiFiles, ...Array.from(files)];
    renderMultiFileList();
    showFileSelectedSection(files[0]);
  } else {
    showFileSelectedSection(files[0]);
  }
}

function handleFolderSelect(e) {
  const files = Array.from(e.target.files ?? []);
  if (!files.length) return;
  _multiFiles = files;
  renderMultiFileList();
  showFileSelectedSection(files[0]);
}
// UI-REDESIGN END

/** Show the metadata form section */
function showFileSelectedSection(file) {
  document.getElementById('file-selected-section').style.display = 'block';
  document.getElementById('selected-file-name').textContent = file.name;
  document.getElementById('selected-file-size').textContent = fmtSize(file.size);
  renderUploadPreview(file);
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
  const folderInput = document.getElementById('folder-input');
  if (folderInput) folderInput.value = '';
  const btn = document.getElementById('upload-submit-btn');
  if (btn) btn.disabled = true;
  _multiFiles = [];
  renderMultiFileList();
  clearUploadPreview();
}

// UI-REDESIGN START: local upload preview lifecycle
let _uploadPreviewUrl = null;
function renderUploadPreview(file) {
  clearUploadPreview();
  const container = document.getElementById('upload-local-preview');
  if (!container || !file) return;

  const extension = file.name.split('.').pop()?.toLowerCase();
  if (!file.type.startsWith('image/') && extension !== 'pdf') return;

  _uploadPreviewUrl = URL.createObjectURL(file);
  if (file.type.startsWith('image/')) {
    const image = document.createElement('img');
    image.src = _uploadPreviewUrl;
    image.alt = `Preview of ${file.name}`;
    container.appendChild(image);
  } else {
    const frame = document.createElement('iframe');
    frame.src = _uploadPreviewUrl;
    frame.title = `Preview of ${file.name}`;
    container.appendChild(frame);
  }
  container.style.display = 'block';
}

function clearUploadPreview() {
  const container = document.getElementById('upload-local-preview');
  if (container) {
    container.replaceChildren();
    container.style.display = 'none';
  }
  if (_uploadPreviewUrl) URL.revokeObjectURL(_uploadPreviewUrl);
  _uploadPreviewUrl = null;
}
// UI-REDESIGN END

// UI-REDESIGN START: server-coordinated document identifier
/** Auto-generate a file ID from the server. */
async function autoGenerateFileId(name) {
  const el = document.getElementById('file-id-input');
  if (!el || el.value) return;
  try {
    const result = await api('GET', '/files/generate-id');
    el.value = result.file_id;
  } catch {
    const base = name.replace(/\.[^.]+$/, '').replace(/[^a-zA-Z0-9]/g, '-').toUpperCase().slice(0, 20);
    el.value = `${base}-${Date.now().toString().slice(-5)}`;
  }
}

/** Check file ID uniqueness */
async function checkFileId() {
  const el = document.getElementById('file-id-input');
  const st = document.getElementById('id-status');
  if (!el || !st || !el.value) return;
  try {
    const id = el.value.trim();
    if (id.length < 4) { st.textContent = '✕ Too short'; st.className = 'id-unavailable'; st.style.display = 'block'; return; }
    const result = await api('GET', `/files/check-id?file_id=${encodeURIComponent(id)}`);
    st.textContent = result.available ? '✓ ID is available' : '✕ ID is already in use';
    st.className = result.available ? 'id-available' : 'id-unavailable';
    st.style.display = 'block';
  } catch {}
}

function resetIdStatus() {
  document.getElementById('id-status')?.style.setProperty('display','none');
}
// UI-REDESIGN END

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
    // Custom field definitions are type-specific — we don't have a dedicated endpoint
    // so we render well-known fields per type and enhance with API data
    const builtIn = getBuiltInCustomFields(docType);
    container.innerHTML = '';
    builtIn.forEach(f => {
      const div = document.createElement('div');
      div.className = 'form-group';
      div.innerHTML = `
        <label class="form-label">${f.label}${f.required ? ' <span class="req">*</span>' : ''}</label>
        ${f.type === 'select'
          ? `<select class="form-control form-select" name="custom_${f.key}">${f.options.map(o=>`<option>${o}</option>`).join('')}</select>`
          : `<input class="form-control" type="${f.type}" name="custom_${f.key}" placeholder="${f.placeholder ?? ''}">`
        }`;
      container.appendChild(div);
    });
    if (!builtIn.length) section.style.display = 'none';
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
  // console.log('hi beenish');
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
  // console.log("HI");
  try {
    // console.log("hi");
    const data = await api('GET', '/dropdowns/folders');
    if (!data || data.length === 0) {
      sel.innerHTML = '<option value="">— No folders found. Create one first. —</option>';
      return;
    }
    // console.log("YES"+ data);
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
  // UI-REDESIGN START: reviewable batch file list with relative paths
  container.innerHTML = _multiFiles.map((f, i) => `
    <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f3f4f6;font-size:13px">
      <span>📄</span>
      <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${escapeHtml(f.webkitRelativePath || f.name)}</span>
      <span style="color:#9ca3af">${fmtSize(f.size)}</span>
      <button type="button" onclick="removeMultiFile(${i})" style="background:none;border:none;cursor:pointer;color:#dc2626;font-size:12px">✕</button>
    </div>`).join('');
  // UI-REDESIGN END
}
function removeMultiFile(i) { _multiFiles.splice(i, 1); renderMultiFileList(); }

/** Main upload submit */
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('upload-form');
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const tab = document.getElementById('upload-type')?.value ?? 'single';
      if (tab === 'multiple' || tab === 'folder') { await submitMultipleFiles(form, tab); }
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
    xhr.open('POST', `${API}/files`);
    const token = localStorage.getItem('dms_token');
    if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);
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
      const json = JSON.parse(xhr.responseText || '{}');
      if (xhr.status >= 200 && xhr.status < 300) {
        setProgress(100, 'Done!');
        const msg = json.is_duplicate ? '⚠ Duplicate detected — new version created.'
                  : json.is_new_version ? '✓ New version uploaded.'
                  : '✓ File uploaded successfully.';
        toast(msg, json.is_duplicate ? 'warning' : 'success');
        closeModal('upload-modal');
        setTimeout(() => window.location.reload(), 800);
        resolve(json);
      } else {
        reject({ message: json.message ?? 'Upload failed', errors: json.errors });
      }
    });
    xhr.addEventListener('error', () => reject({ message: 'Network error during upload' }));
    xhr.send(fd);
  });
}

// UI-REDESIGN START: atomic batch and folder upload submission
async function submitMultipleFiles(form, uploadType = 'multiple') {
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

  const batchData = new FormData(form);
  batchData.delete('file');
  batchData.set('folder_id', folderId);
  batchData.set('upload_type', uploadType);
  _multiFiles.forEach(file => {
    batchData.append('files[]', file, file.name);
    batchData.append('relative_paths[]', file.webkitRelativePath || file.name);
  });

  setProgress(5, `Uploading ${_multiFiles.length} files...`);
  btn.innerHTML = '<span class="dms-spinner"></span> Uploading batch...';
  try {
    const result = await uploadBatchWithProgress(batchData, _multiFiles.length);
    const completed = result.data?.processed_files ?? 0;
    const failed = result.data?.failed_files ?? 0;
    setProgress(100, `Completed ${completed} of ${_multiFiles.length}`);
    toast(failed ? `Uploaded ${completed}; ${failed} failed.` : `Uploaded ${completed} files successfully.`, failed ? 'warning' : 'success');
    closeModal('upload-modal');
    setTimeout(() => window.location.reload(), 800);
  } catch (err) {
    toast(`Batch upload failed: ${err.message}`, 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-cloud-arrow-up"></i> Upload';
  }
}

function uploadBatchWithProgress(formData, fileCount) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${API}/files/batch`);
    Object.entries(authHeaders()).forEach(([name, value]) => xhr.setRequestHeader(name, value));
    xhr.upload.addEventListener('progress', event => {
      if (!event.lengthComputable) return;
      const percent = Math.max(5, Math.round((event.loaded / event.total) * 90));
      setProgress(percent, `Uploading ${fileCount} files... ${percent}%`);
    });
    xhr.addEventListener('load', () => {
      const result = JSON.parse(xhr.responseText || '{}');
      if (xhr.status >= 200 && xhr.status < 300) resolve(result);
      else reject({ status: xhr.status, message: result.message ?? 'Batch upload failed', errors: result.errors });
    });
    xhr.addEventListener('error', () => reject({ message: 'Network error during batch upload' }));
    xhr.send(formData);
  });
}
// UI-REDESIGN END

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
      openNewFolderModal();
    });
  });
}

function openNewFolderModal() {
  document.getElementById('new-folder-modal')?.remove();
  if (!document.getElementById('new-folder-modal')) {
    const html = `
    <div class="modal-overlay" id="new-folder-modal" onclick="closeOnOverlay(event,'new-folder-modal')" style="display:none">
      <div class="dms-modal" style="max-width:420px">
        <div class="dms-modal-header">
          <div class="dms-modal-title">📁 New Folder</div>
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
          <!-- UI-REDESIGN START: new folder category selector -->
          <div class="form-group" style="margin-bottom:14px">
            <label class="form-label">Category</label>
            <select class="form-control form-select" id="nf-category">
              <option value="">No category</option>
            </select>
            <div style="font-size:11px;color:#6b7280;margin-top:6px;line-height:1.45">Optional taxonomy label for faster browsing and reporting.</div>
          </div>
          <!-- UI-REDESIGN END -->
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
            <button class="btn btn-primary" id="nf-submit" onclick="submitNewFolder()">📁 Create Folder</button>
          </div>
        </div>
      </div>
    </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }
  // Populate parent dropdown
  api('GET', '/dropdowns/folders').then(data => {
    const sel = document.getElementById('nf-parent');
    if (!sel) return;
    sel.innerHTML = '<option value="">— Root (top level) —</option>';
    (data ?? []).forEach(f => sel.appendChild(new Option(f.name, f.id)));
  }).catch(() => {});
  // UI-REDESIGN START: populate folder category dropdown
  api('GET', '/dropdowns/categories').then(data => {
    const sel = document.getElementById('nf-category');
    if (!sel) return;
    sel.innerHTML = '<option value="">No category</option>';
    (data ?? []).forEach(category => sel.appendChild(new Option(category.name, category.id)));
  }).catch(() => {});
  // UI-REDESIGN END
  setupNewFolderVisibilityField();
  openModal('new-folder-modal');
  setTimeout(() => document.getElementById('nf-name')?.focus(), 100);
}

async function submitNewFolder() {
  const name = document.getElementById('nf-name')?.value.trim();
  const parent_id = document.getElementById('nf-parent')?.value || null;
  // UI-REDESIGN: include category assignment in folder creation payload
  const category_id = document.getElementById('nf-category')?.value || null;
  const visibility_scope = document.getElementById('nf-visibility')?.value ?? 'private';
  if (!name) { toast('Folder name is required', 'error'); return; }
  const btn = document.getElementById('nf-submit');
  btn.disabled = true; btn.innerHTML = '<span class="dms-spinner"></span> Creating…';
  try {
    const res = await api('POST', '/folders', { name, parent_id, category_id, visibility_scope });
    toast(`✓ Folder "${res.data?.name}" created`);
    closeModal('new-folder-modal');
    setTimeout(() => window.location.reload(), 600);
  } catch (err) {
    toast('Failed: ' + (err.message ?? 'Unknown error'), 'error');
  } finally {
    btn.disabled = false; btn.innerHTML = '📁 Create Folder';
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

// UI-REDESIGN START: folder favorites and copy workflow
async function toggleFolderFavorite(folderId, button) {
  const isFavorite = button?.getAttribute('aria-pressed') === 'true';
  try {
    const result = await api(isFavorite ? 'DELETE' : 'POST', `/folders/${folderId}/favorite`);
    const nextState = Boolean(result.is_favorite);
    button?.setAttribute('aria-pressed', String(nextState));
    button?.setAttribute('title', nextState ? 'Remove from favorites' : 'Add to favorites');
    const icon = button?.querySelector('i');
    if (icon) icon.className = `bi ${nextState ? 'bi-star-fill text-warning' : 'bi-star'}`;
    const label = button?.querySelector('span');
    if (label) label.textContent = nextState ? 'Favorited' : 'Favorite';
    if (!nextState) document.querySelector(`[data-favorite-folder-card="${folderId}"]`)?.remove();
    toast(result.message);
  } catch (err) {
    toast(err.message || 'Could not update favorite.', 'error');
  }
}

async function openCopyFolderModal(folderId, folderName, currentParentId = null) {
  document.getElementById('copy-folder-modal')?.remove();
  const html = `
    <div class="modal-overlay" id="copy-folder-modal" role="dialog" aria-modal="true" aria-labelledby="copyFolderTitle" onclick="closeOnOverlay(event,'copy-folder-modal')">
      <div class="dms-modal" style="max-width:460px">
        <div class="dms-modal-header">
          <div class="dms-modal-title" id="copyFolderTitle"><i class="bi bi-copy"></i> Copy folder</div>
          <button type="button" class="dms-modal-close" aria-label="Close copy dialog" onclick="closeModal('copy-folder-modal')">&times;</button>
        </div>
        <div class="dms-modal-body">
          <div class="form-group mb-3">
            <label class="form-label" for="copy-folder-name">Copy name</label>
            <input class="form-control" id="copy-folder-name" maxlength="255" value="${escapeHtml(folderName)} Copy">
          </div>
          <div class="form-group mb-3">
            <label class="form-label" for="copy-folder-parent">Destination</label>
            <select class="form-control form-select" id="copy-folder-parent"><option value="">Root level</option></select>
          </div>
          <p class="form-hint">Accessible files and the complete nested folder structure will be copied.</p>
        </div>
        <div class="dms-modal-footer">
          <button type="button" class="btn btn-outline" onclick="closeModal('copy-folder-modal')">Cancel</button>
          <button type="button" class="btn btn-primary" id="copy-folder-submit">Copy folder</button>
        </div>
      </div>
    </div>`;
  document.body.insertAdjacentHTML('beforeend', html);

  const select = document.getElementById('copy-folder-parent');
  try {
    const folders = await api('GET', '/dropdowns/folders');
    const blockedIds = new Set([Number(folderId)]);
    let changed = true;
    while (changed) {
      changed = false;
      folders.forEach(folder => {
        if (blockedIds.has(Number(folder.parent_id)) && !blockedIds.has(Number(folder.id))) {
          blockedIds.add(Number(folder.id));
          changed = true;
        }
      });
    }
    folders.filter(folder => !blockedIds.has(Number(folder.id))).forEach(folder => {
      const option = new Option(folder.name, folder.id, false, Number(folder.id) === Number(currentParentId));
      select.appendChild(option);
    });
  } catch {
    select.innerHTML = '<option value="">Root level</option>';
  }

  document.getElementById('copy-folder-submit')?.addEventListener('click', async event => {
    const name = document.getElementById('copy-folder-name')?.value.trim();
    if (!name) { toast('Copy name is required.', 'error'); return; }
    event.currentTarget.disabled = true;
    event.currentTarget.innerHTML = '<span class="dms-spinner"></span> Copying...';
    try {
      const result = await api('POST', `/folders/${folderId}/copy`, {
        name,
        parent_id: select?.value || null,
      });
      toast(result.message);
      window.location.href = `/folders/${result.data.id}`;
    } catch (err) {
      toast(err.message || 'Folder copy failed.', 'error');
      event.currentTarget.disabled = false;
      event.currentTarget.textContent = 'Copy folder';
    }
  });

  openModal('copy-folder-modal');
  setTimeout(() => document.getElementById('copy-folder-name')?.focus(), 100);
}
// UI-REDESIGN END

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
      try {
        const res = await api('GET', `/files/${id}/download`);
        window.open(res.download_url, '_blank');
      } catch (err) { toast('Download failed: ' + err.message, 'error'); }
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

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const url = form.action;
    const id = url.split('/files/')[1]?.split('/')[0];
    const data = Object.fromEntries(new FormData(form));
    delete data._token; delete data._method;
    const btn = form.querySelector('[type="submit"]');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="dms-spinner"></span> Saving…'; }
    try {
      await api('PATCH', `/files/${id}/metadata`, data);
      toast('✓ Document updated');
      setTimeout(() => window.history.back(), 600);
    } catch (err) {
      toast('Update failed: ' + (err.message ?? 'Error'), 'error');
      if (btn) { btn.disabled = false; btn.innerHTML = '💾 Save Changes'; }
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

  // Check-in button
  document.querySelectorAll('[data-action="checkin"]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id = btn.dataset.fileId;
      if (!id) return;
      // If there's a new file to upload with check-in
      const fileInput = document.getElementById('checkin-file-input');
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
          toast('✓ File checked in.');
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
  container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Loading versions…</em>';
  try {
    const res = await api('GET', `/files/${fileId}/versions`);
    const versions = res.data ?? [];
    if (!versions.length) { container.innerHTML = '<em style="font-size:13px;color:#9ca3af">No version history.</em>'; return; }
    container.innerHTML = `
      <table style="width:100%;font-size:13px;border-collapse:collapse">
        <thead><tr style="border-bottom:2px solid #f0f0f0;color:#6b7280">
          <th style="padding:6px 0;text-align:left">Version</th>
          <th style="padding:6px 0;text-align:left">Date</th>
          <th style="padding:6px 0;text-align:left">Size</th>
          <th style="padding:6px 0;text-align:left">Action</th>
        </tr></thead>
        <tbody>${versions.map(v => `
          <tr style="border-bottom:1px solid #f9fafb">
            <td style="padding:8px 0;font-weight:600">v${v.version}</td>
            <td style="padding:8px 0;color:#374151">${new Date(v.created_at).toLocaleDateString()}</td>
            <td style="padding:8px 0;color:#6b7280">${fmtSize(v.file_size ?? 0)}</td>
            <td style="padding:8px 0"><button onclick="downloadVersion(${v.id})" class="btn btn-outline btn-sm">⬇</button></td>
          </tr>`).join('')}
        </tbody>
      </table>`;
  } catch { container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load versions.</em>'; }
}


const _downloadInProgress = new Set();
async function downloadVersion(fileId) {
  if (!fileId) { toast('No file selected.', 'error'); return; }
  // Guard: prevent duplicate concurrent downloads for the same file
  if (_downloadInProgress.has(fileId)) return;
  _downloadInProgress.add(fileId);

  const btn = document.querySelector(`[data-action="download"][data-file-id="${fileId}"]`);
  const origHTML = btn ? btn.innerHTML : null;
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
    _downloadInProgress.delete(fileId);
    if (btn) { btn.disabled = false; btn.innerHTML = origHTML ?? '<i class="bi bi-download"></i>'; }
  }
}

/* ─────────────────────────────────────────────────────────────
   8.  SEARCH — autocomplete + save search
───────────────────────────────────────────────────────────── */
let _autocompleteTimeout;

function wireSearchAutocomplete() {
  // UI-REDESIGN: standalone search autocomplete removed; My Documents owns search.
}

function attachAutocomplete(input, listId) {
  // Create list container
  let list = document.getElementById(listId);
  if (!list) {
    list = document.createElement('div');
    list.id = listId;
    list.style.cssText = `
      position:absolute;z-index:9999;background:#fff;border:1px solid #e5e7eb;
      border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);max-width:400px;
      font-size:13px;display:none;`;
    input.parentElement.style.position = 'relative';
    input.parentElement.appendChild(list);
  }

  input.addEventListener('input', () => {
    clearTimeout(_autocompleteTimeout);
    const q = input.value.trim();
    if (q.length < 2) { list.style.display = 'none'; return; }
    _autocompleteTimeout = setTimeout(() => fetchSuggestions(q, list, input), 280);
  });

  input.addEventListener('blur', () => setTimeout(() => { list.style.display = 'none'; }, 200));
}

async function fetchSuggestions(q, list, input) {
  try {
    const res = await api('GET', `/files?search=${encodeURIComponent(q)}&per_page=5`);
    const items = res.data ?? [];
    if (!items.length) { list.style.display = 'none'; return; }
    list.innerHTML = items.map(f => `
      <div onclick="window.location='/files/${f.id}'"
           style="padding:10px 14px;cursor:pointer;border-bottom:1px solid #f3f4f6"
           onmouseenter="this.style.background='#f9fafb'" onmouseleave="this.style.background='#fff'">
        <div style="font-weight:500;color:#1e1b4b">${highlight(f.name, q)}</div>
        <div style="font-size:11px;color:#9ca3af">${f.document_type ?? ''} · ${f.folder?.name ?? ''}</div>
      </div>`).join('');
    list.style.display = 'block';
  } catch { list.style.display = 'none'; }
}

function highlight(text, q) {
  return text.replace(new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')})`, 'gi'), '<mark style="background:#fef9c3;border-radius:2px">$1</mark>');
}

/** Save search (on search result pages) */
function wireSaveSearch() {
  const saveBtn = document.getElementById('save-search-btn');
  if (!saveBtn) return;
  saveBtn.addEventListener('click', async () => {
    const q = new URLSearchParams(window.location.search).get('q') ?? '';
    if (!q) { toast('Nothing to save — enter a search query first', 'warning'); return; }
    const name = prompt('Name for this saved search:', q);
    if (!name) return;
    try {
      await api('POST', '/files', { name, query: q, filters: {} });
      toast('✓ Search saved');
    } catch (err) { toast('Could not save search: ' + err.message, 'error'); }
  });

  // Delete saved search
  document.querySelectorAll('form[data-removed-saved-search]').forEach(form => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!(await confirm2('Delete this saved search?'))) return;
      const id = form.action.split('/saved/')[1]?.split('/')[0];
      try {
        await api('DELETE', `/files/${id}`);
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
      ? perms.map(p => `<span style="display:inline-block;background:#f0f4f8;border-radius:4px;padding:2px 8px;margin:2px;font-size:12px">${p.employee?.name ?? '?'}: <strong>${p.permission}</strong></span>`).join('')
      : '<em>No custom permissions — inherits folder visibility.</em>';
  }).catch(() => {});
  openModal('share-modal');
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
    const meta = res.data?.metadata ?? [];
    const ocrEntry = meta.find(m => m.meta_key === 'ocr_text');
    if (ocrEntry?.meta_value) {
      container.innerHTML = `
        <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;
             font-family:monospace;font-size:12px;line-height:1.6;white-space:pre-wrap;max-height:300px;overflow-y:auto">
          ${ocrEntry.meta_value}
        </div>`;
    } else {
      container.innerHTML = '<em style="font-size:13px;color:#9ca3af">No OCR text available. OCR runs automatically on upload for PDFs and images.</em>';
    }
  } catch { container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load OCR text.</em>'; }
}

/* ─────────────────────────────────────────────────────────────
   12.  BARCODE/QR SCANNER (camera-based, client-side)
───────────────────────────────────────────────────────────── */
let _barcodeStream = null;

async function openBarcodeScanner() {
  if (!('BarcodeDetector' in window)) {
    toast('Barcode scanner not supported in this browser. Use Chrome 83+ or Edge.', 'warning', 5000);
    return;
  }
  // Build scanner modal
  if (!document.getElementById('barcode-modal')) {
    const html = `
    <div class="modal-overlay" id="barcode-modal" style="display:none" onclick="closeOnOverlay(event,'barcode-modal')">
      <div class="dms-modal" style="max-width:480px">
        <div class="dms-modal-header">
          <div class="dms-modal-title">📷 Barcode / QR Scanner</div>
          <button class="dms-modal-close" onclick="closeBarcodeScanner()">✕</button>
        </div>
        <div class="dms-modal-body" style="padding:20px;text-align:center">
          <video id="barcode-video" autoplay playsinline muted style="width:100%;border-radius:8px;background:#000;max-height:280px"></video>
          <div id="barcode-result" style="margin-top:14px;font-size:14px;color:#374151;min-height:24px"></div>
          <div style="margin-top:16px;display:flex;gap:10px;justify-content:center">
            <button class="btn btn-outline" onclick="closeBarcodeScanner()">Close</button>
            <button class="btn btn-primary" onclick="scanBarcode()">📷 Scan</button>
          </div>
        </div>
      </div>
    </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }
  try {
    _barcodeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    document.getElementById('barcode-video').srcObject = _barcodeStream;
    openModal('barcode-modal');
    startBarcodeLoop();
  } catch { toast('Camera access denied.', 'error'); }
}

let _barcodeLooping = false;
async function startBarcodeLoop() {
  _barcodeLooping = true;
  const detector = new BarcodeDetector({ formats: ['qr_code','code_128','code_39','ean_13','pdf417','data_matrix'] });
  const video = document.getElementById('barcode-video');
  const result = document.getElementById('barcode-result');
  while (_barcodeLooping) {
    await new Promise(r => setTimeout(r, 400));
    if (!video || video.readyState < 2) continue;
    try {
      const codes = await detector.detect(video);
      if (codes.length) {
        const val = codes[0].rawValue;
        result.innerHTML = `✓ Detected: <strong>${val}</strong>`;
        result.style.color = '#16a34a';
        closeBarcodeScanner();
        // Send to search
        window.location.href = `/documents?keywords=${encodeURIComponent(val)}`;
        break;
      }
    } catch {}
  }
}

function closeBarcodeScanner() {
  _barcodeLooping = false;
  if (_barcodeStream) { _barcodeStream.getTracks().forEach(t => t.stop()); _barcodeStream = null; }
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
  } catch {}
}

/* ─────────────────────────────────────────────────────────────
   15.  LOGOUT
───────────────────────────────────────────────────────────── */
document.getElementById('logout-form')?.addEventListener('submit', async (e) => {
  // Clear token before the form submits
  localStorage.removeItem('dms_token');
});

/* ─────────────────────────────────────────────────────────────
   16.  AUTO-INIT — detect current page and bootstrap
───────────────────────────────────────────────────────────── */
(function autoInit() {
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
    // UI-REDESIGN: route share actions through the enhanced modal override
    btn.addEventListener('click', () => window.openShareModal(btn.dataset.fileId));
  });

  // Download buttons (api-driven)
  document.querySelectorAll('[data-action="download"]').forEach(btn => {
    btn.addEventListener('click', () => downloadVersion(btn.dataset.fileId));
  });

  // Barcode scan buttons
  document.querySelectorAll('[data-action="scan-barcode"]').forEach(btn => {
    btn.addEventListener('click', openBarcodeScanner);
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
    ['upload-modal','new-folder-modal','share-modal','barcode-modal'].forEach(closeModal);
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

/* ─────────────────────────────────────────────────────────────
   20.  NOTIFICATION BADGE — show pending approvals count for admins
───────────────────────────────────────────────────────────── */
(function initAdminBadge() {
  const adminLink = document.querySelector('a[href*="/admin/employees"]');
  if (!adminLink) return;

  api('GET', '/admin/pending-count').then(data => {
    if (data && data.count > 0) {
      const badge = document.createElement('span');
      badge.style.cssText = `
        background:#ef4444;color:#fff;font-size:10px;font-weight:700;
        border-radius:10px;padding:1px 6px;margin-left:6px;vertical-align:middle;
      `;
      badge.textContent = data.count;
      adminLink.appendChild(badge);
    }
  }).catch(() => {}); // Silently fail if not admin
})();

/* ─────────────────────────────────────────────────────────────
   21.  FOLDER SEARCH — filter folder dropdown as user types
───────────────────────────────────────────────────────────── */
// UI-REDESIGN START: notification unread badge
(function initNotificationBadge() {
  const topbarBadge = document.getElementById('notification-badge');
  const sidebarBadge = document.getElementById('notification-sidebar-badge');
  if (!topbarBadge && !sidebarBadge) return;

  api('GET', '/notifications/unread-count').then(data => {
    const count = Number(data?.count ?? 0);
    [topbarBadge, sidebarBadge].forEach(badge => {
      if (!badge) return;
      badge.textContent = count > 99 ? '99+' : String(count);
      badge.classList.toggle('d-none', count <= 0);
    });
  }).catch(() => {});
})();
// UI-REDESIGN END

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

  // Hide upload button for users without upload_files permission
  if (!hasPermission('upload_files')) {
    document.querySelectorAll('[onclick*="openUploadModal"], .btn[onclick*="Upload"]').forEach(el => {
      el.style.display = 'none';
    });
  }

  // Hide folder create button for users without manage_folders permission
  if (!hasPermission('manage_folders')) {
    document.querySelectorAll('a[href*="folder.create"], a[href*="/folders/create"]').forEach(el => {
      el.style.display = 'none';
    });
  }
})();

// UI-REDESIGN START: OCR panel supports current metadata payload and safe rendering
async function loadOcrResultV2(fileId) {
  const container = document.getElementById('ocr-result-container');
  if (!container) return;
  container.innerHTML = '<em style="font-size:13px;color:#9ca3af">Loading OCR text...</em>';
  try {
    const res = await api('GET', `/files/${fileId}`);
    const metaPayload = res.data?.metadata ?? {};
    const meta = Array.isArray(metaPayload)
      ? Object.fromEntries(metaPayload.map(m => [m.meta_key, m.meta_value]))
      : metaPayload;
    if (meta.ocr_text) {
      container.innerHTML = `<pre>${escapeHtml(meta.ocr_text)}</pre>`;
    } else {
      const status = meta.ocr_status ? ` Current status: ${meta.ocr_status}.` : '';
      container.innerHTML = `<em style="font-size:13px;color:#9ca3af">No OCR text available.${escapeHtml(status)}</em>`;
    }
  } catch {
    container.innerHTML = '<em style="color:#dc2626;font-size:13px">Could not load OCR text.</em>';
  }
}

async function reprocessOcr(fileId) {
  const btn = document.querySelector(`[data-action="reprocess-ocr"][data-file-id="${fileId}"]`);
  const oldLabel = btn?.innerHTML;
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span class="dms-spinner"></span> Processing';
  }
  try {
    const res = await api('POST', `/files/${fileId}/ocr/reprocess`);
    toast(res.message || 'OCR processing complete.');
    await loadOcrResultV2(fileId);
  } catch (err) {
    toast(err.message || 'OCR processing failed.', 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = oldLabel;
    }
  }
}

document.querySelectorAll('[data-action="reprocess-ocr"]').forEach(btn => {
  btn.addEventListener('click', () => reprocessOcr(btn.dataset.fileId));
});

// UI-REDESIGN START: version rollback interaction
async function rollbackVersion(fileId) {
  if (!await confirm2('Rollback this historical version into a new latest version?')) return;
  try {
    const res = await api('POST', `/files/${fileId}/rollback`);
    toast(res.message || 'Version rollback created.');
    if (res.data?.id) {
      window.location.href = `/files/${res.data.id}`;
    } else {
      window.location.reload();
    }
  } catch (err) {
    toast(err.message || 'Version rollback failed.', 'error');
  }
}

document.querySelectorAll('[data-action="rollback-version"]').forEach(btn => {
  btn.addEventListener('click', () => rollbackVersion(btn.dataset.fileId));
});
// UI-REDESIGN END

{
  const previewMatch = window.location.pathname.match(/^\/files\/(\d+)$/);
  if (previewMatch) loadOcrResultV2(previewMatch[1]);
}
// UI-REDESIGN END

// UI-REDESIGN START: complete document sharing modal
function renderSharePermissions(perms) {
  const div = document.getElementById('share-current');
  if (!div) return;
  if (!perms.length) {
    div.innerHTML = '<em>No custom document permissions. Folder visibility may still grant access.</em>';
    return;
  }

  div.innerHTML = perms.map((p, index) => `
    <span class="share-permission-chip">
      ${escapeHtml(p.name)}${p.employee_code ? ` <small>${escapeHtml(p.employee_code)}</small>` : ''}
      <strong>${escapeHtml(p.permission)}</strong>
      <button type="button" aria-label="Remove access for ${escapeHtml(p.name)}" onclick="removeSharePermission(${index})">&times;</button>
    </span>
  `).join('');
}

function currentSharePermissions() {
  try {
    return JSON.parse(document.getElementById('share-modal')?.dataset.permissions ?? '[]');
  } catch {
    return [];
  }
}

function removeSharePermission(index) {
  const modal = document.getElementById('share-modal');
  const perms = currentSharePermissions();
  perms.splice(index, 1);
  modal.dataset.permissions = JSON.stringify(perms);
  renderSharePermissions(perms);
}

function openShareModalV2(fileId) {
  if (!document.getElementById('share-modal')) {
    const html = `
    <div class="modal-overlay" id="share-modal" onclick="closeOnOverlay(event,'share-modal')" style="display:none">
      <div class="dms-modal" style="max-width:620px">
        <div class="dms-modal-header">
          <div class="dms-modal-title">Share Document</div>
          <button class="dms-modal-close" onclick="closeModal('share-modal')">&times;</button>
        </div>
        <div class="dms-modal-body" style="padding:20px">
          <div id="share-current" class="share-permission-list">Loading permissions...</div>
          <div class="form-group" style="margin-bottom:10px">
            <label class="form-label">Add Employee</label>
            <select class="form-control form-select" id="share-employee-sel">
              <option value="">Select employee</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:16px">
            <label class="form-label">Permission Level</label>
            <select class="form-control form-select" id="share-perm-sel">
              <option value="view">View only</option>
              <option value="download">View and download</option>
              <option value="edit">Edit metadata and versions</option>
              <option value="admin">Administer access</option>
            </select>
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button class="btn btn-outline" onclick="closeModal('share-modal')">Cancel</button>
            <button class="btn btn-primary" id="share-submit-btn" onclick="submitShare()">Save Access</button>
          </div>
        </div>
      </div>
    </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }

  const modal = document.getElementById('share-modal');
  modal.dataset.fileId = fileId;
  modal.dataset.permissions = '[]';
  renderSharePermissions([]);

  api('GET', '/dropdowns/employees').then(data => {
    const sel = document.getElementById('share-employee-sel');
    sel.innerHTML = '<option value="">Select employee</option>';
    (data ?? []).forEach(e => sel.appendChild(new Option(`${e.name} (${e.employee_code})`, e.id)));
  });

  api('GET', `/files/${fileId}`).then(res => {
    const permissions = (res.data?.permissions ?? []).map(p => ({
      employee_id: Number(p.employee_id),
      name: p.name ?? p.employee?.name ?? 'Employee',
      employee_code: p.employee_code ?? p.employee?.employee_code ?? '',
      permission: p.permission ?? 'view',
    }));
    modal.dataset.permissions = JSON.stringify(permissions);
    renderSharePermissions(permissions);
  }).catch(() => {});

  openModal('share-modal');
}

async function submitShareV2() {
  const modal = document.getElementById('share-modal');
  const fileId = modal?.dataset.fileId;
  const empId = document.getElementById('share-employee-sel')?.value;
  const perm = document.getElementById('share-perm-sel')?.value;
  const employeeSelect = document.getElementById('share-employee-sel');
  const selectedEmployee = employeeSelect?.selectedOptions?.[0];
  let permissions = currentSharePermissions();

  if (empId) {
    permissions = permissions.filter(p => Number(p.employee_id) !== Number(empId));
    permissions.push({
      employee_id: Number(empId),
      name: selectedEmployee?.textContent?.replace(/\s*\([^)]*\)\s*$/, '') ?? 'Employee',
      employee_code: selectedEmployee?.textContent?.match(/\(([^)]*)\)/)?.[1] ?? '',
      permission: perm,
    });
    modal.dataset.permissions = JSON.stringify(permissions);
    renderSharePermissions(permissions);
  }

  const btn = document.getElementById('share-submit-btn');
  btn.disabled = true;
  btn.innerHTML = '<span class="dms-spinner"></span> Saving';
  try {
    await api('POST', `/files/${fileId}/permissions`, {
      mode: 'sync',
      permissions: permissions.map(p => ({ employee_id: p.employee_id, permission: p.permission })),
    });
    toast('Permissions updated');
    closeModal('share-modal');
  } catch (err) {
    toast('Failed: ' + err.message, 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = 'Save Access';
  }
}
// UI-REDESIGN END

// UI-REDESIGN START: single-file prepare upload and OCR review workflow
let _preparedUpload = null;

function resetUploadModal() {
  const form = document.getElementById('upload-form');
  if (form) form.reset();
  _preparedUpload = null;
  const hiddenFolderInput = document.getElementById('upload-folder-id');
  if (hiddenFolderInput) hiddenFolderInput.value = _currentFolderId ?? '';
  document.getElementById('drop-zone')?.style.setProperty('display', 'block');
  document.getElementById('file-selected-section')?.style.setProperty('display', 'none');
  document.getElementById('file-input') && (document.getElementById('file-input').value = '');
  setProgress(0, '');
  document.getElementById('upload-progress-bar')?.style.setProperty('display', 'none');
  const btn = document.getElementById('upload-submit-btn');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-stars me-1"></i>Extract OCR';
  }
};

openUploadPicker = function() {
  const input = document.getElementById('file-input');
  if (!input) return;
  input.multiple = false;
  input.click();
};

setUploadTab = function() {
  document.getElementById('upload-type')?.setAttribute('value', 'single');
};

handleDrop = function(e) {
  e.preventDefault();
  handleDragLeave();
  const file = e.dataTransfer.files?.[0];
  if (!file) return;
  const input = document.getElementById('file-input');
  const dt = new DataTransfer();
  dt.items.add(file);
  input.files = dt.files;
  handleFileSelect({ target: input });
};

handleFileSelect = function(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  showFileSelectedSection(file);
};

showFileSelectedSection = function(file) {
  document.getElementById('drop-zone')?.style.setProperty('display', 'none');
  document.getElementById('file-selected-section')?.style.setProperty('display', 'block');
  const nameEl = document.getElementById('selected-file-name');
  const sizeEl = document.getElementById('selected-file-size');
  if (nameEl) nameEl.textContent = file.name;
  if (sizeEl) sizeEl.textContent = fmtSize(file.size);
  const title = document.getElementById('upload-name');
  if (title && !title.value) title.value = file.name.replace(/\.[^.]+$/, '');
  // UI-REDESIGN START: auto-generated upload metadata defaults
  applyGeneratedUploadMetadata(file);
  // UI-REDESIGN END
  const btn = document.getElementById('upload-submit-btn');
  if (btn) btn.disabled = false;
};

// UI-REDESIGN START: auto-generated upload metadata defaults
function applyGeneratedUploadMetadata(file) {
  const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
  const baseName = file.name.replace(/\.[^.]+$/, '');
  const detectedType = detectUploadDocumentType(extension);
  const title = humanizeFileTitle(baseName);
  const keywords = buildUploadKeywords(baseName, extension, detectedType);
  const docNumber = buildUploadDocumentNumber(extension);
  const today = new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: '2-digit' });

  setIfEmpty('upload-name', title);
  setIfEmpty('upload-document-number', docNumber);
  setIfEmpty('upload-tags', keywords);
  setIfEmpty('upload-description', `${title} (${detectedType}, ${fmtSize(file.size)})`);
  setIfEmpty('upload-remarks', `Metadata auto-generated from filename on ${today}.`);
  setSelectIfEmpty('upload-classification', 'internal');
  setSelectIfEmpty('upload-status', 'active');
}

function setIfEmpty(id, value) {
  const el = document.getElementById(id);
  if (el && !String(el.value ?? '').trim()) el.value = value;
}

function setSelectIfEmpty(id, value) {
  const el = document.getElementById(id);
  if (el && !String(el.value ?? '').trim()) el.value = value;
}

function humanizeFileTitle(value) {
  return String(value || 'Untitled document')
    .replace(/[_\-]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .replace(/\b\w/g, char => char.toUpperCase());
}

function detectUploadDocumentType(extension) {
  const map = {
    pdf: 'PDF',
    doc: 'Word',
    docx: 'Word',
    xls: 'Excel',
    xlsx: 'Excel',
    csv: 'CSV',
    ppt: 'PowerPoint',
    pptx: 'PowerPoint',
    jpg: 'Image',
    jpeg: 'Image',
    png: 'Image',
    gif: 'Image',
    bmp: 'Image',
    tif: 'Image',
    tiff: 'Image',
    webp: 'Image',
    txt: 'Text',
    msg: 'Email',
    eml: 'Email',
  };
  return map[extension] ?? 'Document';
}

function buildUploadKeywords(baseName, extension, detectedType) {
  const words = String(baseName)
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .split(' ')
    .filter(word => word.length > 2);
  return [...new Set([...words, detectedType.toLowerCase(), extension].filter(Boolean))].join(', ');
}

function buildUploadDocumentNumber(extension) {
  const now = new Date();
  const year = now.getFullYear();
  const stamp = `${String(now.getMonth() + 1).padStart(2, '0')}${String(now.getDate()).padStart(2, '0')}${String(now.getHours()).padStart(2, '0')}${String(now.getMinutes()).padStart(2, '0')}${String(now.getSeconds()).padStart(2, '0')}`;
  return `DOC-${year}-${stamp}${extension ? '-' + extension.toUpperCase() : ''}`;
}
// UI-REDESIGN END

clearSelectedFile = function() {
  document.getElementById('drop-zone')?.style.setProperty('display', 'block');
  document.getElementById('file-selected-section')?.style.setProperty('display', 'none');
  const input = document.getElementById('file-input');
  if (input) input.value = '';
  const btn = document.getElementById('upload-submit-btn');
  if (btn) btn.disabled = true;
  setProgress(0, '');
  document.getElementById('upload-progress-bar')?.style.setProperty('display', 'none');
};

submitSingleFile = async function(form) {
  const fileInput = document.getElementById('file-input');
  const file = fileInput?.files?.[0];
  if (!file) {
    toast('Please choose one file first.', 'error');
    return;
  }

  let folderId = _currentFolderId;
  if (!folderId) folderId = document.getElementById('folder-select-visible')?.value ?? '';
  if (!folderId) {
    toast('Please select a target folder before uploading.', 'error');
    return;
  }

  const fd = new FormData();
  fd.append('file', file, file.name);
  fd.append('folder_id', folderId);

  const btn = document.getElementById('upload-submit-btn');
  btn.disabled = true;
  btn.innerHTML = '<span class="dms-spinner"></span> Extracting OCR';
  setProgress(8, 'Uploading temporary file…');

  try {
    const prepared = await prepareUploadWithProgress(fd);
    _preparedUpload = prepared;
    fillSaveFileModal(form, prepared);
    closeModal('upload-modal');
    openModal('save-file-modal');
    setProgress(0, '');
  } catch (err) {
    toast('Upload preparation failed: ' + (err.message ?? 'Unknown error'), 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-stars me-1"></i>Extract OCR';
  }
};

function prepareUploadWithProgress(fd) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${API}/files/prepare`);
    Object.entries(authHeaders()).forEach(([name, value]) => xhr.setRequestHeader(name, value));
    xhr.upload.addEventListener('progress', event => {
      if (!event.lengthComputable) return;
      const percent = Math.max(8, Math.round((event.loaded / event.total) * 70));
      setProgress(percent, `Uploading temporary file… ${percent}%`);
    });
    xhr.addEventListener('load', () => {
      const result = JSON.parse(xhr.responseText || '{}');
      if (xhr.status >= 200 && xhr.status < 300) {
        setProgress(100, 'OCR/indexing ready for review.');
        resolve(result);
      } else {
        reject({ status: xhr.status, message: result.message ?? 'Prepare upload failed', errors: result.errors });
      }
    });
    xhr.addEventListener('error', () => reject({ message: 'Network error during upload preparation' }));
    xhr.send(fd);
  });
}

function fillSaveFileModal(uploadForm, prepared) {
  const fd = new FormData(uploadForm);
  const copy = (source, target) => {
    const el = document.getElementById(target);
    if (el) el.value = fd.get(source) ?? '';
  };

  document.getElementById('prepared-upload-id').value = prepared.temp_upload_id;
  document.getElementById('prepared-folder-id').value = prepared.file?.folder_id ?? '';
  document.getElementById('prepared-file-name').textContent = prepared.file?.name ?? '—';
  document.getElementById('prepared-ocr-status').textContent = prepared.ocr?.status ?? 'skipped';
  document.getElementById('prepared-ocr-source').textContent = prepared.ocr?.source ?? 'unsupported';
  document.getElementById('prepared-ocr-words').textContent = prepared.ocr?.word_count ?? 0;

  copy('name', 'save-name');
  copy('document_number', 'save-document-number');
  copy('classification', 'save-classification');
  copy('status', 'save-status');
  copy('tags', 'save-tags');
  copy('description', 'save-description');
  copy('remarks', 'save-remarks');
  document.getElementById('save-ocr-text').value = prepared.ocr?.text ?? '';
}

document.addEventListener('DOMContentLoaded', () => {
  const saveForm = document.getElementById('save-file-form');
  if (!saveForm) return;
  saveForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const btn = document.getElementById('save-file-submit-btn');
    btn.disabled = true;
    btn.innerHTML = '<span class="dms-spinner"></span> Saving';
    const fd = new FormData(saveForm);
    if (!fd.get('keywords')) fd.set('keywords', fd.get('tags') ?? '');
    try {
      const result = await api('POST', '/files/commit', fd, true);
      toast(result.message ?? 'File saved.');
      closeModal('save-file-modal');
      setTimeout(() => window.location.reload(), 800);
    } catch (err) {
      toast('Save failed: ' + (err.message ?? 'Unknown error'), 'error');
    } finally {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-save me-1"></i>Save File';
    }
  });
});

function backToUploadFromSave() {
  closeModal('save-file-modal');
  openModal('upload-modal');
}

async function cancelPreparedUpload() {
  const tempId = document.getElementById('prepared-upload-id')?.value;
  if (tempId) {
    try { await api('DELETE', `/files/prepare/${encodeURIComponent(tempId)}`); } catch {}
  }
  _preparedUpload = null;
  closeModal('save-file-modal');
}

wireSearchAutocomplete = function() {
  // Search is now handled inline on My Documents. Standalone search autocomplete is intentionally disabled.
};

wireSaveSearch = function() {
  // Saved standalone searches were removed from the active UI.
};
// UI-REDESIGN END

// UI-REDESIGN START: persistent My Documents advanced search panel
function toggleDocumentsAdvancedSearch() {
  const panel = document.getElementById('documentsAdvancedSearch');
  const button = document.getElementById('documentsAdvancedSearchToggle');
  if (!panel) return;
  const isHidden = panel.style.display === 'none' || getComputedStyle(panel).display === 'none';
  panel.style.display = isHidden ? 'block' : 'none';
  if (button) button.setAttribute('aria-expanded', String(isHidden));
}
// UI-REDESIGN END

/* Expose new functions to global scope */
window.switchTab = window.switchTab || function(){};
window.openUploadModal   = openUploadModal;   // expose the REAL function (defined above)
window.openUploadPicker  = openUploadPicker;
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
window.backToUploadFromSave = backToUploadFromSave;
window.cancelPreparedUpload = cancelPreparedUpload;
window.toggleDocumentsAdvancedSearch = toggleDocumentsAdvancedSearch;
window.openNewFolderModal   = openNewFolderModal;
window.submitNewFolder      = submitNewFolder;
window.openShareModal       = openShareModalV2;
window.submitShare          = submitShareV2;
window.removeSharePermission = removeSharePermission;
window.openBarcodeScanner   = openBarcodeScanner;
window.closeBarcodeScanner  = closeBarcodeScanner;
window.downloadVersion      = downloadVersion;
window.loadVersionHistory   = loadVersionHistory;
window.loadOcrResult        = loadOcrResultV2;
window.reprocessOcr         = reprocessOcr;
window.rollbackVersion       = rollbackVersion;
window.toast                = toast;
