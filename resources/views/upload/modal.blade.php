{{-- resources/views/upload/modal.blade.php --}}
{{-- Included in layouts/app.blade.php — available on every page --}}

{{-- UI-REDESIGN START: compact single-file prepare upload modal --}}
<div class="modal-overlay" id="upload-modal" role="dialog" aria-modal="true" aria-labelledby="uploadModalTitle" onclick="closeOnOverlay(event, 'upload-modal')">
    <div class="dms-modal dms-upload-modal">
        <div class="dms-modal-header">
            <div class="dms-modal-title" id="uploadModalTitle"><i class="bi bi-cloud-arrow-up me-2"></i>Upload document</div>
            <button class="dms-modal-close" type="button" aria-label="Close upload dialog" onclick="closeModal('upload-modal')">×</button>
        </div>

        <form id="upload-form" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="folder_id" id="upload-folder-id" value="">
            <input type="hidden" name="upload_type" id="upload-type" value="single">

            <div class="dms-modal-body dms-upload-body">
                <div class="drop-zone" id="drop-zone"
                     onclick="openUploadPicker()"
                     ondragover="handleDragOver(event)"
                     ondragleave="handleDragLeave(event)"
                     ondrop="handleDrop(event)">
                    <div class="drop-zone-icon"><i class="bi bi-file-earmark-arrow-up"></i></div>
                    <div class="drop-zone-title">Select one document</div>
                    <div class="drop-zone-sub">PDF, Office, image, text, CSV, MSG or EML — max 50 MB</div>
                    <button type="button" class="btn btn-outline btn-sm"
                            onclick="event.stopPropagation(); openUploadPicker()">
                        Browse computer
                    </button>
                    <input type="file" id="file-input" name="file" class="visually-hidden"
                           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.bmp,.tif,.tiff,.webp,.msg,.eml"
                           onchange="handleFileSelect(event)">
                </div>

                <div id="file-selected-section" style="display:none">
                    <div class="file-selected-card">
                        <div id="selected-file-icon" class="file-selected-icon"><i class="bi bi-file-earmark"></i></div>
                        <div style="flex:1;min-width:0">
                            <div id="selected-file-name" class="file-selected-name">—</div>
                            <div id="selected-file-size" class="file-selected-size">—</div>
                        </div>
                        <button type="button" class="clear-file-btn" onclick="clearSelectedFile()" title="Remove" aria-label="Remove selected file">×</button>
                    </div>

                    <div class="upload-compact-grid">
                        <div class="form-group">
                            <label class="form-label" for="upload-name">Document Title <span class="req">*</span></label>
                            <input class="form-control" id="upload-name" type="text" name="name" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-document-number">Document Number</label>
                            <input class="form-control" id="upload-document-number" name="document_number" maxlength="100">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-classification">Access Level</label>
                            <select class="form-control form-select" id="upload-classification" name="classification">
                                <option value="internal">Internal</option>
                                <option value="public">Public</option>
                                <option value="restricted">Restricted</option>
                                <option value="confidential">Confidential</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-status">Status</label>
                            <select class="form-control form-select" id="upload-status" name="status">
                                <option value="active">Active</option>
                                <option value="draft">Draft</option>
                                <option value="pending_approval">Pending approval</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                                <option value="superseded">Superseded</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-tags">Tags / Keywords</label>
                            <input class="form-control" id="upload-tags" name="tags" placeholder="comma separated keywords">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="folder-select-visible">Target Folder <span class="req">*</span></label>
                            <select class="form-control form-select" id="folder-select-visible"
                                    onchange="document.getElementById('upload-folder-id').value = this.value">
                                <option value="">— Loading folders… —</option>
                            </select>
                            <div class="form-hint" id="folder-select-hint" style="display:none;color:#16a34a">Folder pre-selected from current page</div>
                        </div>
                        <div class="form-group upload-span-2">
                            <label class="form-label" for="upload-description">Description / Summary</label>
                            <textarea class="form-control" id="upload-description" name="description" rows="2"></textarea>
                        </div>
                        <div class="form-group upload-span-2">
                            <label class="form-label" for="upload-remarks">Remarks / Notes</label>
                            <textarea class="form-control" id="upload-remarks" name="remarks" rows="2"></textarea>
                        </div>
                    </div>

                    <div id="upload-progress-bar" style="display:none; margin-top:10px">
                        <div class="progress-track">
                            <div class="progress-fill" id="progress-fill" style="width:0%"></div>
                        </div>
                        <div id="upload-progress-label" class="progress-label">Preparing… 0%</div>
                    </div>
                </div>
            </div>

            <div class="dms-modal-footer dms-upload-sticky-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('upload-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary" id="upload-submit-btn" disabled>
                    <i class="bi bi-stars me-1"></i>Extract OCR
                </button>
            </div>
        </form>
    </div>
</div>
{{-- UI-REDESIGN END --}}

{{-- UI-REDESIGN START: compact OCR review and final save modal --}}
<div class="modal-overlay" id="save-file-modal" role="dialog" aria-modal="true" aria-labelledby="saveFileModalTitle" onclick="closeOnOverlay(event, 'save-file-modal')">
    <div class="dms-modal dms-upload-modal">
        <div class="dms-modal-header">
            <div class="dms-modal-title" id="saveFileModalTitle"><i class="bi bi-stars me-2"></i>Review OCR and save file</div>
            <button class="dms-modal-close" type="button" aria-label="Close save file dialog" onclick="cancelPreparedUpload()">×</button>
        </div>

        <form id="save-file-form">
            @csrf
            <input type="hidden" id="prepared-upload-id" name="temp_upload_id">
            <input type="hidden" id="prepared-folder-id" name="folder_id">

            <div class="dms-modal-body dms-upload-body">
                <div class="ocr-summary-card">
                    <div><span>Status</span><strong id="prepared-ocr-status">—</strong></div>
                    <div><span>Source</span><strong id="prepared-ocr-source">—</strong></div>
                    <div><span>Words</span><strong id="prepared-ocr-words">0</strong></div>
                    <div><span>File</span><strong id="prepared-file-name">—</strong></div>
                </div>

                <div class="upload-compact-grid">
                    <div class="form-group">
                        <label class="form-label" for="save-name">Document Title <span class="req">*</span></label>
                        <input class="form-control" id="save-name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="save-document-number">Document Number</label>
                        <input class="form-control" id="save-document-number" name="document_number" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="save-classification">Access Level</label>
                        <select class="form-control form-select" id="save-classification" name="classification">
                            <option value="internal">Internal</option>
                            <option value="public">Public</option>
                            <option value="restricted">Restricted</option>
                            <option value="confidential">Confidential</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="save-status">Status</label>
                        <select class="form-control form-select" id="save-status" name="status">
                            <option value="active">Active</option>
                            <option value="draft">Draft</option>
                            <option value="pending_approval">Pending approval</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="superseded">Superseded</option>
                        </select>
                    </div>
                    <div class="form-group upload-span-2">
                        <label class="form-label" for="save-tags">Tags / Keywords</label>
                        <input class="form-control" id="save-tags" name="tags">
                    </div>
                    <div class="form-group upload-span-2">
                        <label class="form-label" for="save-description">Description / Summary</label>
                        <textarea class="form-control" id="save-description" name="description" rows="2"></textarea>
                    </div>
                    <div class="form-group upload-span-2">
                        <label class="form-label" for="save-remarks">Remarks / Notes</label>
                        <textarea class="form-control" id="save-remarks" name="remarks" rows="2"></textarea>
                    </div>
                    <div class="form-group upload-span-2">
                        <label class="form-label" for="save-ocr-text">Editable OCR / Indexed Text</label>
                        <textarea class="form-control ocr-review-textarea" id="save-ocr-text" name="ocr_text" rows="5" placeholder="Extracted searchable text will appear here. You can correct it before saving."></textarea>
                    </div>
                </div>
            </div>

            <div class="dms-modal-footer dms-upload-sticky-footer">
                <button type="button" class="btn btn-outline" onclick="backToUploadFromSave()">Back</button>
                <button type="button" class="btn btn-outline" onclick="cancelPreparedUpload()">Cancel</button>
                <button type="submit" class="btn btn-primary" id="save-file-submit-btn">
                    <i class="bi bi-save me-1"></i>Save File
                </button>
            </div>
        </form>
    </div>
</div>
{{-- UI-REDESIGN END --}}
