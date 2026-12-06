<!-- Shared Mobile Bottom Sheet Modal for Report Item Details -->
<div class="modal fade report-detail-sheet" id="modalReportDetail" tabindex="-1" aria-labelledby="reportModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow-lg border-0">
            <div class="sheet-handle-bar hide-in-desktop"></div>
            <div class="modal-header border-bottom px-3 py-3 align-items-center">
                <div class="d-flex align-items-center gap-3 w-100 min-w-0">
                    <div class="report-avatar" id="reportModalAvatar" style="width: 48px; height: 48px; min-width: 48px; font-size: 16px;">RP</div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <span class="report-badge-status status-primary" id="reportModalStatusBadge">Detail</span>
                            <span class="badge bg-light text-muted border" id="reportModalSubtitle" style="display:none;">-</span>
                        </div>
                        <h6 class="modal-title fw-bold text-dark text-truncate mb-0" id="reportModalTitle">Detail Laporan</h6>
                    </div>
                </div>
                <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-3" id="reportModalBody"></div>

            <div class="modal-footer p-2 border-top d-block">
                <div id="reportModalActionWrap"></div>
                <button type="button" class="btn btn-secondary w-100 py-2 fw-semibold" data-bs-dismiss="modal">
                    <i class="fas fa-check me-1"></i> Tutup
                </button>
            </div>
        </div>
    </div>
</div>
