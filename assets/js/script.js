// Dropdown functionality - MINIMAL, CSS-first approach
(function() {
    'use strict';
    
    function initDropdowns() {
        var sidebar = document.querySelector('.sidebar');
        if (!sidebar) return;
        
        var dropdownToggles = sidebar.querySelectorAll('.dropdown-toggle');
        
        // Only handle CLICKS - don't manage state, just toggle the class
        for (var i = 0; i < dropdownToggles.length; i++) {
            (function(toggle) {
                toggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    var parentLi = toggle.parentElement;
                    parentLi.classList.toggle('open');
                });
            })(dropdownToggles[i]);
        }
        
        // Close dropdown when clicking menu items inside (for navigation)
        var menuLinks = sidebar.querySelectorAll('.dropdown-menu a');
        for (var i = 0; i < menuLinks.length; i++) {
            menuLinks[i].addEventListener('click', function() {
                var dropdown = this.closest('.dropdown');
                if (dropdown) {
                    dropdown.classList.remove('open');
                }
            });
        }
    }
    
    // Initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDropdowns);
    } else {
        initDropdowns();
    }
})();

