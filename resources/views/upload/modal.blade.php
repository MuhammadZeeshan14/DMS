{{-- resources/views/upload/modal.blade.php --}}
{{-- Included in layouts/app.blade.php — available on every page --}}

<div class="modal-overlay" id="upload-modal" onclick="closeOnOverlay(event, 'upload-modal')">
    <div class="dms-modal">

        <div class="dms-modal-header">
            <div class="dms-modal-title">⬆ Upload Document</div>
            <button class="dms-modal-close" onclick="closeModal('upload-modal')">✕</button>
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
                     onclick="document.getElementById('file-input').click()"
                     ondragover="handleDragOver(event)"
                     ondragleave="handleDragLeave(event)"
                     ondrop="handleDrop(event)">
                    <div class="drop-zone-icon">⬆</div>
                    <div class="drop-zone-title">Drag & drop or click Browse</div>
                    <div class="drop-zone-sub">PDF, DOCX, TXT, XLS, XLSX, PPT, Images — max 50MB</div>
                    <button type="button" class="btn btn-outline btn-sm"
                            onclick="event.stopPropagation(); document.getElementById('file-input').click()">
                        Browse
                    </button>
                    <input type="file" id="file-input" name="file" style="display:none"
                           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.zip"
                           onchange="handleFileSelect(event)">
                </div>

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
                                <option value="ZIP Archive">ZIP Archive</option>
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

                    {{-- Barcode + Reference Number --}}
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Barcode / QR</label>
                            <div class="form-control-with-action">
                                <input class="form-control" type="text" name="barcode_value"
                                       id="barcode-value-input" placeholder="Scan, type, or generate">
                                <button type="button" class="id-check-btn" title="Scan barcode"
                                        onclick="openBarcodeScanner({ targetInputId: 'barcode-value-input' })">📷</button>
                                <button type="button" class="id-check-btn" title="Generate barcode value"
                                        onclick="generateBarcodeValue()">＋</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Reference Number</label>
                            <input class="form-control" type="text" name="reference_number"
                                   id="reference-number-input" placeholder="e.g. REF-2026-001">
                        </div>
                    </div>

                    {{-- Remarks --}}
                    <div class="form-row single">
                        <div class="form-group">
                            <label class="form-label">Remarks</label>
                            <textarea class="form-control" name="remarks" rows="2"
                                      placeholder="Internal remarks about this document"></textarea>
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
