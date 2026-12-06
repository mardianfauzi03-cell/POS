/* Shared Mobile List Filter & Bottom Sheet Controller (Matches Stock Report UX) */
(function() {
    'use strict';

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function applyContainerFilter(container) {
        if (!container) return;
        var searchInput = container.querySelector('[data-mobile-search]');
        var clearBtn = container.querySelector('[data-mobile-clear]');
        var emptyState = container.querySelector('[data-mobile-empty]');
        var items = container.querySelectorAll('.mobile-report-item');

        var query = searchInput ? (searchInput.value || '').toLowerCase().trim() : '';
        var activeFilter = (container.getAttribute('data-active-filter') || 'all').toLowerCase().trim();

        if (clearBtn) {
            clearBtn.style.display = query.length > 0 ? 'block' : 'none';
        }

        var visibleCount = 0;
        items.forEach(function(item) {
            var searchText = (item.getAttribute('data-search') || '').toLowerCase();
            var itemFilter = (item.getAttribute('data-filter') || '').toLowerCase();

            var matchSearch = !query || searchText.indexOf(query) !== -1;
            var matchFilter = (activeFilter === 'all') || (itemFilter === activeFilter);

            if (matchSearch && matchFilter) {
                item.style.setProperty('display', 'flex', 'important');
                visibleCount++;
            } else {
                item.style.setProperty('display', 'none', 'important');
            }
        });

        if (emptyState) {
            emptyState.style.setProperty('display', visibleCount === 0 ? 'block' : 'none', 'important');
        }
    }

    function initMobileReportContainers() {
        var containers = document.querySelectorAll('[data-mobile-report-container]');
        containers.forEach(function(container) {
            var searchInput = container.querySelector('[data-mobile-search]');
            var clearBtn = container.querySelector('[data-mobile-clear]');
            var pills = container.querySelectorAll('.mobile-pill');

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    applyContainerFilter(container);
                });
                searchInput.addEventListener('keyup', function(e) {
                    if (e.key === 'Escape') {
                        searchInput.value = '';
                        applyContainerFilter(container);
                    }
                });
            }

            if (clearBtn && searchInput) {
                clearBtn.addEventListener('click', function() {
                    searchInput.value = '';
                    searchInput.focus();
                    applyContainerFilter(container);
                });
            }

            pills.forEach(function(pill) {
                pill.addEventListener('click', function() {
                    pills.forEach(function(p) {
                        p.classList.remove('active');
                    });
                    pill.classList.add('active');
                    container.setAttribute('data-active-filter', pill.getAttribute('data-filter-value') || 'all');
                    applyContainerFilter(container);
                });
            });
        });
    }

    function renderHighlightsHtml(highlights) {
        if (!Array.isArray(highlights) || highlights.length === 0) return '';
        var html = '<div class="report-modal-card mb-3"><div class="row g-2">';
        highlights.forEach(function(box) {
            var colClass = box.fullWidth ? 'col-12' : 'col-6';
            var bgClass = box.bgClass || 'bg-cost';
            var valClass = box.valClass || 'text-dark';
            html += '<div class="' + colClass + '">';
            html += '<div class="stat-highlight-box ' + escapeHtml(bgClass) + '">';
            html += '<div class="stat-highlight-label">' + escapeHtml(box.label || '') + '</div>';
            html += '<div class="stat-highlight-value ' + escapeHtml(valClass) + '">' + escapeHtml(box.value || '-') + '</div>';
            html += '</div></div>';
        });
        html += '</div></div>';
        return html;
    }

    function renderSectionsHtml(sections) {
        if (!Array.isArray(sections) || sections.length === 0) return '';
        var html = '';
        sections.forEach(function(section) {
            if (!section || !Array.isArray(section.fields) || section.fields.length === 0) return;
            html += '<div class="report-modal-card mb-3">';
            if (section.title) {
                html += '<div class="report-modal-card-title">';
                if (section.icon) {
                    html += '<i class="' + escapeHtml(section.icon) + ' me-2"></i>';
                }
                html += escapeHtml(section.title) + '</div>';
            }
            html += '<div class="report-modal-grid">';
            section.fields.forEach(function(f) {
                var fullCls = f.fullWidth ? ' full-width' : '';
                var valCls = f.valClass ? ' ' + escapeHtml(f.valClass) : '';
                html += '<div class="report-modal-field' + fullCls + '">';
                html += '<span class="field-label">' + escapeHtml(f.label || '') + '</span>';
                html += '<span class="field-value' + valCls + '">' + escapeHtml(f.value || '-') + '</span>';
                html += '</div>';
            });
            html += '</div></div>';
        });
        return html;
    }

    function renderSummaryHtml(summary) {
        if (!Array.isArray(summary) || summary.length === 0) return '';
        var html = '<div class="report-modal-card"><div class="p-3 bg-light rounded-3 border">';
        summary.forEach(function(row, idx) {
            var borderCls = (idx < summary.length - 1) ? ' mb-2 pb-2 border-bottom' : '';
            var valCls = row.valClass || 'text-dark';
            html += '<div class="d-flex justify-content-between align-items-center' + borderCls + '">';
            html += '<span class="text-muted small">' + escapeHtml(row.label || '') + '</span>';
            html += '<span class="fw-bold fs-6 ' + escapeHtml(valCls) + '">' + escapeHtml(row.value || '-') + '</span>';
            html += '</div>';
        });
        html += '</div></div>';
        return html;
    }

    window.openReportDetailModal = function(element) {
        if (!element) return;
        var raw = element.getAttribute('data-detail');
        if (!raw) return;

        var data;
        try {
            data = JSON.parse(raw);
        } catch (err) {
            console.error('Gagal parsing detail laporan:', err);
            return;
        }

        var modalEl = document.getElementById('modalReportDetail');
        if (!modalEl) return;

        var elAvatar = document.getElementById('reportModalAvatar');
        var elBadge = document.getElementById('reportModalStatusBadge');
        var elSubtitle = document.getElementById('reportModalSubtitle');
        var elTitle = document.getElementById('reportModalTitle');
        var elBody = document.getElementById('reportModalBody');
        var elActionWrap = document.getElementById('reportModalActionWrap');

        if (elAvatar) {
            elAvatar.textContent = data.avatar || 'RP';
            elAvatar.className = 'report-avatar' + (data.avatarTone ? ' tone-' + data.avatarTone : '');
        }
        if (elTitle) {
            elTitle.textContent = data.title || 'Detail Laporan';
        }
        if (elBadge) {
            if (data.statusLabel) {
                elBadge.style.display = 'inline-block';
                elBadge.textContent = data.statusLabel;
                elBadge.className = 'report-badge-status ' + (data.statusClass || 'status-primary');
            } else {
                elBadge.style.display = 'none';
            }
        }
        if (elSubtitle) {
            if (data.subtitle) {
                elSubtitle.style.display = 'inline-block';
                elSubtitle.textContent = data.subtitle;
            } else {
                elSubtitle.style.display = 'none';
            }
        }
        if (elBody) {
            elBody.innerHTML =
                renderHighlightsHtml(data.highlights) +
                renderSectionsHtml(data.sections) +
                renderSummaryHtml(data.summary);
        }

        if (elActionWrap) {
            elActionWrap.innerHTML = '';
            if (data.action && data.action.label) {
                var actionBtn;
                if (data.action.type === 'link' && data.action.href) {
                    actionBtn = document.createElement('a');
                    actionBtn.href = data.action.href;
                    actionBtn.target = data.action.target || '_blank';
                    actionBtn.className = 'btn btn-primary w-100 py-2 fw-semibold mb-2';
                } else {
                    actionBtn = document.createElement('button');
                    actionBtn.type = 'button';
                    actionBtn.className = 'btn btn-primary w-100 py-2 fw-semibold mb-2';
                    actionBtn.addEventListener('click', function() {
                        if (data.action.type === 'reprint' && typeof window.reprintTransactionByNomorStruk === 'function') {
                            window.reprintTransactionByNomorStruk(data.action.value || '');
                        }
                    });
                }
                var iconHtml = data.action.icon ? '<i class="fas ' + escapeHtml(data.action.icon) + ' me-1"></i> ' : '';
                actionBtn.innerHTML = iconHtml + escapeHtml(data.action.label);
                elActionWrap.appendChild(actionBtn);
            }
        }

        if (typeof bootstrap !== 'undefined') {
            var modalObj = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalObj.show();
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMobileReportContainers);
    } else {
        initMobileReportContainers();
    }
})();
