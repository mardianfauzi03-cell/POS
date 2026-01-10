USE pos_beras;

-- Alter table to add role column if not exists
ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM('admin', 'user') DEFAULT 'user';

-- Update existing users to have hashed passwords if they use MD5
-- Note: This is a one-time migration. In production, you should handle this more carefully.

-- Insert sample user with admin role (password: admin123)
INSERT INTO users (username, password, role) VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin') ON DUPLICATE KEY UPDATE role = 'admin';
