<?php
/**
 * Helper untuk merender tampilan list mobile laporan bergaya simpel (identik dengan Laporan Stok)
 * dan bottom-sheet modal detailnya.
 */

if (!function_exists('getReportInitials')) {
    function getReportInitials($text, $fallback = 'RP') {
        $text = trim(strip_tags((string)$text));
        if ($text === '') {
            return $fallback;
        }
        $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $text);
        if (empty($clean)) {
            return $fallback;
        }
        $first = mb_substr($clean, 0, 1, 'UTF-8');
        $second = mb_substr($clean, 1, 1, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . mb_strtolower($second, 'UTF-8');
    }
}

if (!function_exists('formatReportQty')) {
    function formatReportQty($qty) {
        return rtrim(rtrim(number_format((float)$qty, 3, ',', '.'), '0'), ',');
    }
}

if (!function_exists('renderMobileReportList')) {
    /**
     * Render daftar mobile bergaya Laporan Stok.
     *
     * @param array $config {
     *   id: string,
     *   searchPlaceholder: string,
     *   pills?: array of ['value' => string, 'label' => string, 'count' => int],
     *   items: array of item definitions,
     *   emptyTitle?: string,
     *   emptyText?: string,
     *   footerSummary?: array of ['label' => string, 'value' => string, 'highlight' => bool, 'valueClass' => string],
     *   containerClass?: string
     * }
     */
    function renderMobileReportList(array $config) {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($config['id'] ?? 'report'));
        $searchPlaceholder = (string)($config['searchPlaceholder'] ?? 'Cari data laporan...');
        $pills = $config['pills'] ?? [];
        $items = $config['items'] ?? [];
        $emptyTitle = (string)($config['emptyTitle'] ?? 'Tidak ada data ditemukan');
        $emptyText = (string)($config['emptyText'] ?? 'Coba ubah kata kunci pencarian atau filter tanggal.');
        $footerSummary = $config['footerSummary'] ?? [];
        $containerClass = trim((string)($config['containerClass'] ?? 'mb-4'));
        $showToolbar = !empty($items) || count($pills) > 1;
        ?>
        <div class="mobile-report-container hide-in-desktop hide-in-print <?php echo htmlspecialchars($containerClass); ?>"
             id="mobileReportContainer-<?php echo $id; ?>"
             data-mobile-report-container
             data-active-filter="all">

            <?php if ($showToolbar): ?>
            <div class="mobile-report-toolbar">
                <div class="mobile-report-search-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text"
                           id="mobileSearch-<?php echo $id; ?>"
                           class="form-control"
                           data-mobile-search
                           placeholder="<?php echo htmlspecialchars($searchPlaceholder); ?>"
                           autocomplete="off">
                    <button type="button"
                            class="btn-clear-search"
                            data-mobile-clear
                            style="display:none;"
                            title="Hapus pencarian">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <?php if (count($pills) > 1): ?>
                <div class="mobile-filter-pills">
                    <?php foreach ($pills as $idx => $pill): ?>
                        <button type="button"
                                class="mobile-pill <?php echo $idx === 0 ? 'active' : ''; ?>"
                                data-filter-value="<?php echo htmlspecialchars((string)$pill['value']); ?>">
                            <?php echo htmlspecialchars((string)$pill['label']); ?>
                            <?php if (isset($pill['count'])): ?>
                                <span class="badge-count"><?php echo (int)$pill['count']; ?></span>
                            <?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="mobile-report-list">
                <?php if (!empty($items)): ?>
                    <?php foreach ($items as $item):
                        $detailJson = json_encode($item['detail'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
                        $avatarTone = !empty($item['avatarTone']) ? ' tone-' . preg_replace('/[^a-z-]/', '', (string)$item['avatarTone']) : '';
                        $rightTopClass = !empty($item['rightTopClass']) ? ' ' . preg_replace('/[^a-zA-Z0-9 _-]/', '', (string)$item['rightTopClass']) : '';
                        $rightBottomClass = !empty($item['rightBottomClass']) ? ' ' . preg_replace('/[^a-zA-Z0-9 _-]/', '', (string)$item['rightBottomClass']) : '';
                        $searchStr = strtolower((string)($item['search'] ?? ($item['title'] ?? '') . ' ' . ($item['badge'] ?? '')));
                        $filterKey = strtolower((string)($item['filter'] ?? 'all'));
                    ?>
                    <div class="mobile-report-item"
                         data-search="<?php echo htmlspecialchars($searchStr); ?>"
                         data-filter="<?php echo htmlspecialchars($filterKey); ?>"
                         data-detail="<?php echo htmlspecialchars((string)$detailJson, ENT_QUOTES, 'UTF-8'); ?>"
                         onclick="openReportDetailModal(this)">
                        <div class="report-avatar<?php echo $avatarTone; ?>">
                            <?php echo htmlspecialchars((string)($item['avatar'] ?? 'RP')); ?>
                        </div>
                        <div class="report-info">
                            <div class="report-title"><?php echo htmlspecialchars((string)($item['title'] ?? '-')); ?></div>
                            <?php if (!empty($item['badge'])): ?>
                                <div class="report-sub-badge"><?php echo htmlspecialchars((string)$item['badge']); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="report-meta-right">
                            <?php if (isset($item['rightTop']) && $item['rightTop'] !== ''): ?>
                                <div class="report-metric-top<?php echo $rightTopClass; ?>"><?php echo htmlspecialchars((string)$item['rightTop']); ?></div>
                            <?php endif; ?>
                            <?php if (isset($item['rightBottom']) && $item['rightBottom'] !== ''): ?>
                                <div class="report-metric-bottom<?php echo $rightBottomClass; ?>"><?php echo htmlspecialchars((string)$item['rightBottom']); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="mobile-empty-state"
                     data-mobile-empty
                     style="<?php echo empty($items) ? 'display:block;' : 'display:none;'; ?>">
                    <i class="fas fa-inbox"></i>
                    <h6><?php echo htmlspecialchars($emptyTitle); ?></h6>
                    <p class="small text-muted mb-0"><?php echo htmlspecialchars($emptyText); ?></p>
                </div>
            </div>

            <?php if (!empty($footerSummary)): ?>
            <div class="mobile-report-footer-summary">
                <?php foreach ($footerSummary as $row):
                    $rowHighlight = !empty($row['highlight']) ? ' highlight' : '';
                    $valCls = !empty($row['valueClass']) ? ' ' . preg_replace('/[^a-zA-Z0-9 _-]/', '', (string)$row['valueClass']) : '';
                ?>
                <div class="mobile-report-footer-row<?php echo $rowHighlight; ?>">
                    <span class="footer-label"><?php echo htmlspecialchars((string)($row['label'] ?? '')); ?></span>
                    <span class="footer-value<?php echo $valCls; ?>"><?php echo htmlspecialchars((string)($row['value'] ?? '')); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
