/**
 * Dashboard Module - Specific JavaScript Functions
 */

/**
 * Initialize sales chart
 */
function initSalesChart() {
    const ctx = document.getElementById('salesChart');
    if (!ctx) return;
    
    // Fetch sales data for chart
    fetch('modules/dashboard/get_sales_data.php')
        .then(response => response.json())
        .then(data => {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Penjualan',
                        data: data.values,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'Rp ' + value.toLocaleString('id-ID');
                                }
                            }
                        }
                    }
                }
            });
        })
        .catch(error => console.error('Error loading chart data:', error));
}

/**
 * Load recent activities
 */
function loadRecentActivities() {
    // This can be enhanced to fetch real-time data
    console.log('Recent activities loaded');
}

/**
 * Refresh dashboard stats
 */
function refreshDashboardStats() {
    location.reload();
}

/**
 * Format currency for dashboard
 * @param {number} amount - Amount to format
 * @returns {string} - Formatted currency
 */
function formatDashboardCurrency(amount) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(amount);
}

// Initialize dashboard on page load
document.addEventListener('DOMContentLoaded', function() {
    // Initialize chart if Chart.js is loaded
    if (typeof Chart !== 'undefined') {
        initSalesChart();
    }
    
    // Load recent activities
    loadRecentActivities();
    
    // Auto-refresh every 5 minutes
    setInterval(refreshDashboardStats, 300000);
});
