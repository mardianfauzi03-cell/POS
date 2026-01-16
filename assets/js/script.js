document.addEventListener('DOMContentLoaded', function() {
    console.log('=== Dropdown Script Loaded ===');
    
    const sidebar = document.querySelector('.sidebar');
    
    // Only run if sidebar exists
    if (!sidebar) {
        console.warn('Sidebar not found!');
        return;
    }
    
    // Handle all clicks in sidebar
    sidebar.addEventListener('click', function(e) {
        const clickedLink = e.target.closest('a');
        if (!clickedLink) return;

        // Check if this is a dropdown toggle specifically
        if (clickedLink.classList.contains('dropdown-toggle')) {
            console.log('Dropdown toggle clicked:', clickedLink.textContent.trim());
            e.preventDefault();
            e.stopPropagation();
            
            const dropdownParent = clickedLink.closest('.dropdown');
            if (dropdownParent) {
                // Close all other dropdowns
                sidebar.querySelectorAll('.dropdown.open').forEach(dd => {
                    if (dd !== dropdownParent) {
                        dd.classList.remove('open');
                    }
                });
                
                // Toggle current dropdown
                dropdownParent.classList.toggle('open');
            }
            return false;
        }
        
        // Handle ANY other link click (regular menu item or sub-menu item)
        if (clickedLink.closest('.sidebar-menu')) {
            console.log('Regular link clicked:', clickedLink.textContent.trim());
            // Close all dropdowns
            sidebar.querySelectorAll('.dropdown.open').forEach(dd => {
                dd.classList.remove('open');
            });
        }
    });
    
    // Close dropdowns when clicking outside sidebar
    document.addEventListener('click', function(e) {
        if (!sidebar) return;
        
        // If click is inside sidebar, do nothing (sidebar click handler will manage it)
        if (sidebar.contains(e.target)) {
            return;
        }
        
        // Click is outside sidebar, close all dropdowns
        const openDropdowns = sidebar.querySelectorAll('.dropdown.open');
        if (openDropdowns.length > 0) {
            console.log('Click outside sidebar, closing all dropdowns');
            openDropdowns.forEach(dd => {
                dd.classList.remove('open');
            });
        }
    });
    
    // Auto-open dropdown if current page is inside it
    console.log('Checking for active page links...');
    const activeLink = sidebar.querySelector('.sidebar-menu a.active');
    if (activeLink) {
        console.log('Found active link:', activeLink.textContent.trim());
        const dropdownParent = activeLink.closest('.dropdown');
        if (dropdownParent && dropdownParent.classList.contains('dropdown')) {
            // Make sure it's actually a dropdown with menu items
            const hasDropdownMenu = dropdownParent.querySelector('.dropdown-menu');
            if (hasDropdownMenu) {
                console.log('Active link is in a dropdown, opening it');
                dropdownParent.classList.add('open');
            }
        } else {
            console.log('Active link is NOT in a dropdown (regular link)');
        }
    } else {
        console.log('No active link found');
    }
    
    console.log('=== Dropdown Script Ready ===');
});

