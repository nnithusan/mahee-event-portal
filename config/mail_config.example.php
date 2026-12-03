<?php
// ============================================
// SMTP Email Configuration
// ============================================
// Using Gmail SMTP as an example. You'll need a Gmail "App Password"
// (not your normal Gmail password) - Google Account > Security >
// 2-Step Verification > App Passwords.

return [
    'smtp_host'     => 'smtp.gmail.com',
    'smtp_port'     => 465,
    'smtp_user'     => 'your-email@gmail.com',      // TODO: your Gmail address
    'smtp_pass'     => 'YOUR_GMAIL_APP_PASSWORD',  // TODO: Gmail App Password
    'from_email'    => 'your-email@gmail.com',       // TODO: same as smtp_user
    'from_name'     => 'Mahee Event Solutions',
    'admin_email'   => 'admin@example.com',  // where new-request alerts go
];
