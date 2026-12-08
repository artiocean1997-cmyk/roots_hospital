<?php
// C:\xampp\htdocs\roots_hospital\includes\pagination.php

/**
 * Render pagination controls for settings tables
 *
 * @param int $totalItems Total number of records
 * @param int $currentPage Current active page
 * @param int $perPage Items per page
 * @param string $baseUrl Base URL for pagination links
 * @param array $queryParams Existing query parameters (e.g. search, status)
 */
function render_pagination($totalItems, $currentPage = 1, $perPage = 10, $baseUrl = '', $queryParams = []) {
    // Robust parameter handling in case arguments are passed in alternative order:
    // If $perPage is 0 or not numeric, handle gracefully
    $total = intval($totalItems);
    $page = max(1, intval($currentPage));
    $limit = intval($perPage) > 0 ? intval($perPage) : 10;

    // If total is 0 or less, nothing to paginate
    if ($total <= 0) {
        return;
    }

    $totalPages = ceil($total / $limit);
    if ($totalPages <= 1) {
        return;
    }

    $startItem = ($page - 1) * $limit + 1;
    $endItem = min($page * $limit, $total);

    if (!function_exists('build_page_url')) {
        function build_page_url($page, $baseUrl, $queryParams) {
            $params = is_array($queryParams) ? $queryParams : [];
            $params['page'] = $page;
            $url = !empty($baseUrl) ? $baseUrl : '';
            return $url . '?' . http_build_query($params);
        }
    }
    ?>
    <div class="table-pagination-wrap">
        <div class="table-pagination-info">
            Showing <?php echo $startItem; ?> to <?php echo $endItem; ?> of <?php echo $totalItems; ?> entries
        </div>
        <nav class="table-pagination-nav">
            <!-- First & Prev -->
            <a href="<?php echo build_page_url(1, $baseUrl, $queryParams); ?>" class="pagination-btn <?php echo ($currentPage <= 1) ? 'disabled' : ''; ?>" title="First Page">
                <i class="fa-solid fa-angles-left"></i>
            </a>
            <a href="<?php echo build_page_url($currentPage - 1, $baseUrl, $queryParams); ?>" class="pagination-btn <?php echo ($currentPage <= 1) ? 'disabled' : ''; ?>" title="Previous">
                <i class="fa-solid fa-angle-left"></i>
            </a>

            <!-- Page Number Links -->
            <?php
            $startPage = max(1, $currentPage - 2);
            $endPage = min($totalPages, $currentPage + 2);

            for ($p = $startPage; $p <= $endPage; $p++): ?>
                <a href="<?php echo build_page_url($p, $baseUrl, $queryParams); ?>" class="pagination-btn <?php echo ($p == $currentPage) ? 'active' : ''; ?>">
                    <?php echo $p; ?>
                </a>
            <?php endfor; ?>

            <!-- Next & Last -->
            <a href="<?php echo build_page_url($currentPage + 1, $baseUrl, $queryParams); ?>" class="pagination-btn <?php echo ($currentPage >= $totalPages) ? 'disabled' : ''; ?>" title="Next">
                <i class="fa-solid fa-angle-right"></i>
            </a>
            <a href="<?php echo build_page_url($totalPages, $baseUrl, $queryParams); ?>" class="pagination-btn <?php echo ($currentPage >= $totalPages) ? 'disabled' : ''; ?>" title="Last Page">
                <i class="fa-solid fa-angles-right"></i>
            </a>
        </nav>
    </div>
    <?php
}
