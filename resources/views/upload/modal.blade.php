{{-- resources/views/upload/modal.blade.php --}}
{{-- Included in layouts/app.blade.php — available on every page --}}

{{-- UI-REDESIGN START: accessible enterprise upload workflow shell --}}
<div class="modal-overlay" id="upload-modal" role="dialog" aria-modal="true" aria-labelledby="uploadModalTitle" onclick="closeOnOverlay(event, 'upload-modal')">
    <div class="dms-modal">

        <div class="dms-modal-header">
            <div class="dms-modal-title" id="uploadModalTitle"><i class="bi bi-cloud-arrow-up me-2"></i>Upload document</div>
            <button class="dms-modal-close" type="button" aria-label="Close upload dialog" onclick="closeModal('upload-modal')">✕</button>
        </div>

        <div class="dms-modal-body">

            {{-- Upload type tabs --}}
            <div class="upload-tabs">
                <div class="upload-tab active" onclick="setUploadTab(this, 'single')" data-tab="single">
                    📄 Single File
                </div>
                <div class="upload-tab" onclick="setUploadTab(this, 'multiple')" data-tab="multiple">
                    📋 Multiple Files
                </div>
                {{-- UI-REDESIGN START: folder upload mode --}}
                <div class="upload-tab" onclick="setUploadTab(this, 'folder')" data-tab="folder">
                    <i class="bi bi-folder-plus"></i> Folder Upload
                </div>
                {{-- UI-REDESIGN END --}}
                <div class="upload-tab" onclick="setUploadTab(this, 'zip')" data-tab="zip">
                    🗜 ZIP Archive
                </div>
            </div>

            <form id="upload-form" enctype="multipart/form-data">
                @csrf
                {{--
                    FIXED: Only ONE hidden input for folder_id (no name on the select).
                    JS writes the resolved folder_id here before submit.
                    The visible <select> uses id="folder-select-visible" (no name attr)
                    so it never conflicts with this hidden input in FormData.
                --}}
                <input type="hidden" name="folder_id" id="upload-folder-id" value="">
                <input type="hidden" name="upload_type" id="upload-type" value="single">

                {{-- Drop zone --}}
                <div class="drop-zone" id="drop-zone"
                     onclick="openUploadPicker()"
                     ondragover="handleDragOver(event)"
                     ondragleave="handleDragLeave(event)"
                     ondrop="handleDrop(event)">
                    <div class="drop-zone-icon">⬆</div>
                    <div class="drop-zone-title">Drag & drop or click Browse</div>
                    {{-- UI-REDESIGN: upload limit matches the validated server contract --}}
                    <div class="drop-zone-sub">PDF, Office, images, text, ZIP, MSG and EML — max 50 MB each</div>
                    <button type="button" class="btn btn-outline btn-sm"
                            onclick="event.stopPropagation(); openUploadPicker()">
                        Browse
                    </button>
                    <input type="file" id="file-input" name="file" style="display:none"
                           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.bmp,.tif,.tiff,.webp,.zip,.msg,.eml"
                           onchange="handleFileSelect(event)">
                    {{-- UI-REDESIGN: directory picker preserves relative paths for folder uploads --}}
                    <input type="file" id="folder-input" style="display:none" webkitdirectory directory multiple
                           onchange="handleFolderSelect(event)">
                </div>

                {{-- UI-REDESIGN: accessible selected-file list for batch uploads --}}
                <div id="multi-file-list" class="upload-file-list" aria-live="polite"></div>

                {{-- Selected file card (hidden until file chosen) --}}
                <div id="file-selected-section" style="display:none">

                    <div class="file-selected-card">
                        <div id="selected-file-icon" class="file-selected-icon">📄</div>
                        <div style="flex:1;min-width:0">
                            <div id="selected-file-name" class="file-selected-name">—</div>
                            <div id="selected-file-size" class="file-selected-size">—</div>
                        </div>
                        <div class="clear-file-btn" onclick="clearSelectedFile()" title="Remove">✕</div>
                    </div>

                    {{-- UI-REDESIGN: safe local preview for selected PDF and image uploads --}}
                    <div id="upload-local-preview" class="upload-local-preview" style="display:none"></div>

                    {{-- Row 1: Owner Name + File ID --}}
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Owner Name <span class="req">*</span></label>
                            <input class="form-control" type="text" name="owner_name"
                                   value="{{ auth()->user()->name ?? '' }}"
                                   placeholder="e.g. John Smith">
                        </div>
                        <div class="form-group">
                            <label class="form-label">
                                File ID
                                <span class="label-hint">(auto-generated, editable)</span>
                            </label>
                            <div class="form-control-with-action">
                                <input class="form-control" type="text" name="file_id"
                                       id="file-id-input" placeholder="e.g. FILE-2026-00001"
                                       oninput="resetIdStatus()">
                                <button type="button" class="id-check-btn" onclick="checkFileId()"
                                        title="Check availability">↺</button>
                            </div>
                            <div id="id-status" style="display:none" class="id-available"></div>
                        </div>
                    </div>

                    {{-- Row 2: File Type + File Date --}}
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">File Type <span class="req">*</span></label>
                            <select class="form-control form-select" name="document_type" id="doc-type-select"
                                    onchange="loadCustomFields(this.value)" required>
                                <option value="">— Select type —</option>
                                <option value="PDF">PDF</option>
                                <option value="Word">Word Document</option>
                                <option value="Excel">Excel Spreadsheet</option>
                                <option value="PowerPoint">PowerPoint</option>
                                <option value="Image">Image</option>
                                <option value="Text">Text File</option>
                                <option value="Contract">Contract</option>
                                <option value="Invoice">Invoice</option>
                                <option value="Policy">Policy</option>
                                <option value="Report">Report</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">File Date</label>
                            <input class="form-control" type="date" name="file_date"
                                   value="{{ now()->format('Y-m-d') }}">
                        </div>
                    </div>

                    {{--
                        FIXED: Folder selector row.
                        - The <select> has NO name attribute — it's only used to read the value in JS.
                        - JS writes the chosen folder_id into the hidden #upload-folder-id input.
                        - Row is hidden automatically by JS when _currentFolderId is already set.
                    --}}
                    <div class="form-row" id="folder-select-row">
                        <div class="form-group" style="grid-column:span 2">
                            <label class="form-label">Target Folder <span class="req">*</span></label>
                            <select class="form-control form-select" id="folder-select-visible"
                                    onchange="document.getElementById('upload-folder-id').value = this.value">
                                <option value="">— Loading folders… —</option>
                            </select>
                            <div class="form-hint" id="folder-select-hint" style="display:none;color:#16a34a">
                                ✓ Folder pre-selected from current page
                            </div>
                        </div>
                    </div>

                    {{-- Row 4: Description --}}
                    <div class="form-row single">
                        <div class="form-group">
                            <label class="form-label">Description</label>
                            <input class="form-control" type="text" name="description"
                                   placeholder="Brief description of this file">
                        </div>
                    </div>

                    {{-- Row 5: Notes / Keywords --}}
                    <div class="form-row single">
                        <div class="form-group">
                            <label class="form-label">Notes / Keywords</label>
                            <textarea class="form-control" name="tags" rows="3"
                                      placeholder="Keywords for full-text search"></textarea>
                        </div>
                    </div>

                    {{-- Dynamic custom fields (loaded via AJAX by document type) --}}
                    {{-- UI-REDESIGN START: SRS upload metadata fields --}}
                    <details class="upload-metadata-details">
                        <summary>Classification and indexing details</summary>
                        <div class="form-row mt-3">
                            <div class="form-group">
                                <label class="form-label" for="upload-document-number">Document Number</label>
                                <input class="form-control" id="upload-document-number" name="document_number" maxlength="100">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-reference-number">Reference Number</label>
                                <input class="form-control" id="upload-reference-number" name="reference_number" maxlength="100">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="upload-category">Category</label>
                                <input class="form-control" id="upload-category" name="category" maxlength="150">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-subcategory">Subcategory</label>
                                <input class="form-control" id="upload-subcategory" name="subcategory" maxlength="150">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="upload-author">Author</label>
                                <input class="form-control" id="upload-author" name="author" maxlength="255">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-department">Department</label>
                                <input class="form-control" id="upload-department" name="department" maxlength="255">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="upload-classification">Classification</label>
                                <select class="form-control form-select" id="upload-classification" name="classification">
                                    <option value="">Unclassified</option>
                                    <option value="public">Public</option>
                                    <option value="internal">Internal</option>
                                    <option value="restricted">Restricted</option>
                                    <option value="confidential">Confidential</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-status">Document Status</label>
                                <select class="form-control form-select" id="upload-status" name="status">
                                    <option value="active">Active</option>
                                    <option value="draft">Draft</option>
                                    {{-- UI-REDESIGN: upload status options include workflow states --}}
                                    <option value="pending_approval">Pending approval</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                    <option value="superseded">Superseded</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="upload-barcode">Barcode</label>
                                <input class="form-control" id="upload-barcode" name="barcode_value" maxlength="255">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-qr">QR Value</label>
                                <input class="form-control" id="upload-qr" name="qr_value" maxlength="255">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="upload-expiry">Expiry Date</label>
                                <input class="form-control" id="upload-expiry" type="date" name="expiry_date">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="upload-retention">Retention Date</label>
                                <input class="form-control" id="upload-retention" type="date" name="retention_date">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-remarks">Remarks</label>
                            <textarea class="form-control" id="upload-remarks" name="remarks" rows="2" maxlength="2000"></textarea>
                        </div>
                    </details>
                    {{-- UI-REDESIGN END --}}

                    <div id="custom-fields-section" style="display:none">
                        <div class="custom-fields-divider">
                            <span>Custom Fields — <span id="custom-fields-type-label"></span></span>
                        </div>
                        <div id="custom-fields-container" class="form-row" style="grid-template-columns:1fr 1fr"></div>
                    </div>

                    {{-- Confidentiality + Effective Date --}}
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Confidentiality</label>
                            <select class="form-control form-select" name="confidentiality">
                                <option value="internal" selected>Internal</option>
                                <option value="public">Public</option>
                                <option value="confidential">Confidential</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Effective Date</label>
                            <input class="form-control" type="date" name="effective_date">
                        </div>
                    </div>

                    {{-- Upload progress --}}
                    {{-- UI-REDESIGN: visible indexing expectation for OCR-capable files --}}
                    <div id="ocr-hint-banner" class="upload-processing-hint" style="display:none" role="status">
                        <i class="bi bi-stars"></i>
                        OCR and full-text indexing will run automatically after upload.
                    </div>

                    <div id="upload-progress-bar" style="display:none; margin-top:12px">
                        <div class="progress-track">
                            <div class="progress-fill" id="progress-fill" style="width:0%"></div>
                        </div>
                        <div id="upload-progress-label" class="progress-label">Uploading… 0%</div>
                    </div>

                </div>{{-- /file-selected-section --}}

                <div class="dms-modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('upload-modal')">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" id="upload-submit-btn" disabled>
                        ⬆ Upload File
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>
{{-- UI-REDESIGN END --}}
