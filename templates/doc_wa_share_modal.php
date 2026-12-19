<!-- Shared Document WhatsApp / Share Modal (PO & Pengiriman) -->
<div class="modal fade" id="docWaModal" tabindex="-1" aria-hidden="true" style="z-index: 1068;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.22); overflow: hidden;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); padding: 12px 16px;">
                <h6 class="modal-title mb-0 fw-bold"><i class="fab fa-whatsapp me-2"></i> Kirim / Bagikan Dokumen</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-bold mb-1">Nomor WhatsApp Tujuan (Opsional)</label>
                    <input type="tel" id="docWaPhoneInput" class="form-control form-control-sm" placeholder="Contoh: 081234567890" autocomplete="off">
                </div>

                <ul class="nav nav-pills nav-fill mb-2 gap-2" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active btn-sm py-1.5 fw-semibold" id="docWaPhotoTabBtn" data-bs-toggle="pill" data-bs-target="#docWaPhotoPane" type="button" role="tab">
                            <i class="fas fa-image me-1"></i> Foto Dokumen
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link btn-sm py-1.5 fw-semibold" id="docWaTextTabBtn" data-bs-toggle="pill" data-bs-target="#docWaTextPane" type="button" role="tab">
                            <i class="fas fa-align-left me-1"></i> Teks Dokumen
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active text-center" id="docWaPhotoPane" role="tabpanel">
                        <div id="docWaImageLoading" class="py-4 text-muted small">
                            <i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i>
                            <div>Membuat gambar dokumen...</div>
                        </div>
                        <div id="docWaImageWrap" style="display:none;">
                            <img id="docWaImagePreview" src="" alt="Preview Dokumen" style="max-width: 100%; max-height: 260px; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        </div>
                    </div>
                    <div class="tab-pane fade" id="docWaTextPane" role="tabpanel">
                        <textarea id="docWaTextPreview" class="form-control form-control-sm font-monospace" rows="8" style="font-size: 11.5px;"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer p-2 border-top d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" id="docWaBtnDownload">
                    <i class="fas fa-download me-1"></i> Download Foto
                </button>
                <button type="button" class="btn btn-success btn-sm flex-fill fw-bold" id="docWaBtnSend" onclick="window.PosDocShare && window.PosDocShare.sendWa('docWaPhoneInput', 'docWaTextPreview')">
                    <i class="fab fa-whatsapp me-1"></i> Kirim WhatsApp
                </button>
            </div>
        </div>
    </div>
</div>
