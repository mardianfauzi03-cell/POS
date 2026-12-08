<!-- Shared Mobile CRUD Detail & Action Bottom Sheet Modal -->
<div class="modal fade mobile-crud-sheet" id="mobileCrudDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="sheet-handle-bar d-md-none"></div>
            <div class="modal-header border-bottom py-2 px-3 align-items-center">
                <div class="d-flex align-items-center gap-2 min-width-0 flex-grow-1">
                    <div class="crud-avatar" data-sheet-avatar>?</div>
                    <div class="min-width-0">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h6 class="modal-title mb-0 fw-bold text-truncate" data-sheet-title>Detail</h6>
                            <span class="crud-pill-tag status-muted" data-sheet-badge style="display:none;"></span>
                        </div>
                        <div class="small text-muted text-truncate" data-sheet-subtitle></div>
                    </div>
                </div>
                <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-3" data-sheet-body></div>
            <div class="modal-footer border-top p-2 d-flex flex-wrap gap-2" data-sheet-footer></div>
        </div>
    </div>
</div>
