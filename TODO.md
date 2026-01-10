# Fix Sidebar Bug in Left Menu

## Tasks
- [x] Add sidebar HTML and CSS to receivables_report.php
- [x] Add sidebar HTML and CSS to purchases_report.php
- [x] Add sidebar HTML and CSS to settings.php

## Details
The bug is that some pages have the sidebar toggle button and JavaScript, but are missing the actual sidebar HTML element. This causes JavaScript errors when trying to toggle the sidebar.

## Plan
- Add the sidebar HTML structure (similar to index.php or sales_report.php) to the affected pages.
- Include the necessary CSS styles for the sidebar in the head section.
- The JavaScript for toggling is already present, so once the HTML is added, the toggle should work.
