/**
 * Settings Module - Specific JavaScript Functions
 */

/**
 * Check password strength
 * @param {string} password - Password to check
 * @returns {string} - Strength level ('weak', 'medium', 'strong')
 */
function checkPasswordStrength(password) {
    let strength = 0;
    
    if (password.length >= 8) strength++;
    if (password.length >= 12) strength++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
    if (/\d/.test(password)) strength++;
    if (/[^a-zA-Z\d]/.test(password)) strength++;
    
    if (strength <= 2) return 'weak';
    if (strength <= 4) return 'medium';
    return 'strong';
}

/**
 * Update password strength indicator
 * @param {string} password - Password to check
 */
function updatePasswordStrength(password) {
    const indicator = document.getElementById('passwordStrength');
    const text = document.getElementById('passwordStrengthText');
    
    if (!indicator || !text) return;
    
    if (password.length === 0) {
        indicator.style.width = '0';
        text.textContent = '';
        return;
    }
    
    const strength = checkPasswordStrength(password);
    
    indicator.className = 'password-strength ' + strength;
    
    const strengthText = {
        'weak': 'Lemah',
        'medium': 'Sedang',
        'strong': 'Kuat'
    };
    
    text.textContent = 'Kekuatan Password: ' + strengthText[strength];
    text.className = 'password-strength-text text-' + (strength === 'weak' ? 'danger' : strength === 'medium' ? 'warning' : 'success');
}

/**
 * Validate password change form
 * @param {HTMLFormElement} form - Form element
 * @returns {boolean} - Validation result
 */
function validatePasswordChange(form) {
    const currentPassword = form.querySelector('[name="current_password"]').value;
    const newPassword = form.querySelector('[name="new_password"]').value;
    const confirmPassword = form.querySelector('[name="confirm_password"]').value;
    
    if (!currentPassword) {
        alert('Masukkan password saat ini');
        return false;
    }
    
    if (newPassword.length < 6) {
        alert('Password baru minimal 6 karakter');
        return false;
    }
    
    if (newPassword !== confirmPassword) {
        alert('Password baru dan konfirmasi tidak cocok');
        return false;
    }
    
    const strength = checkPasswordStrength(newPassword);
    if (strength === 'weak') {
        return confirmAction('Password Anda lemah. Lanjutkan?');
    }
    
    return true;
}

/**
 * Validate store settings form
 * @param {HTMLFormElement} form - Form element
 * @returns {boolean} - Validation result
 */
function validateStoreSettings(form) {
    const storeName = form.querySelector('[name="store_name"]').value.trim();
    
    if (storeName.length < 3) {
        alert('Nama toko minimal 3 karakter');
        return false;
    }
    
    return true;
}

/**
 * Preview image before upload
 * @param {HTMLInputElement} input - File input element
 */
function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const preview = document.getElementById('avatarPreview');
            if (preview) {
                preview.src = e.target.result;
            }
        };
        
        reader.readAsDataURL(input.files[0]);
    }
}

/**
 * Reset form to default values
 * @param {string} formId - Form ID
 */
function resetForm(formId) {
    const form = document.getElementById(formId);
    if (form && confirmAction('Reset pengaturan ke nilai awal?')) {
        form.reset();
    }
}

/**
 * Toggle notification setting
 * @param {string} settingName - Setting name
 * @param {boolean} enabled - Enable/disable
 */
function toggleNotification(settingName, enabled) {
    console.log(`Notification ${settingName} set to ${enabled}`);
    // This can be enhanced to save via AJAX
}

// Initialize settings page
document.addEventListener('DOMContentLoaded', function() {
    // Password strength indicator
    const passwordInputs = document.querySelectorAll('input[type="password"][name*="new"]');
    passwordInputs.forEach(input => {
        input.addEventListener('input', function() {
            updatePasswordStrength(this.value);
        });
    });
    
    // Password change form validation
    const passwordForm = document.getElementById('passwordChangeForm');
    if (passwordForm) {
        passwordForm.addEventListener('submit', function(e) {
            if (!validatePasswordChange(this)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // Store settings form validation
    const storeForm = document.getElementById('storeSettingsForm');
    if (storeForm) {
        storeForm.addEventListener('submit', function(e) {
            if (!validateStoreSettings(this)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // Avatar upload preview
    const avatarInput = document.getElementById('avatarUpload');
    if (avatarInput) {
        avatarInput.addEventListener('change', function() {
            previewImage(this);
        });
    }
    
    // Toggle switches
    const toggleSwitches = document.querySelectorAll('.toggle-switch input');
    toggleSwitches.forEach(toggle => {
        toggle.addEventListener('change', function() {
            toggleNotification(this.name, this.checked);
        });
    });
    
    // Show/hide password
    const togglePasswordBtns = document.querySelectorAll('.toggle-password');
    togglePasswordBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const input = this.previousElementSibling;
            if (input.type === 'password') {
                input.type = 'text';
                this.innerHTML = '<i class="fas fa-eye-slash"></i>';
            } else {
                input.type = 'password';
                this.innerHTML = '<i class="fas fa-eye"></i>';
            }
        });
    });
});
