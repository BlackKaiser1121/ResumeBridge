# ResumeBridge — Setup Guide

## Requirements
- XAMPP (Apache + MySQL + PHP 7.4+)
- A Qwen API key (from https://dashscope.aliyuncs.com)

## Installation Steps

### 1. Copy the project
Place the `resumebridge` folder inside your XAMPP `htdocs` directory:
```
C:\xampp\htdocs\resumebridge\
```

### 2. Import the database
1. Start XAMPP (Apache + MySQL)
2. Open your browser → go to `http://localhost/phpmyadmin`
3. Click **New** → create a database named `resumebridge`
4. Select the `resumebridge` database → click **Import**
5. Choose the file `resumebridge.sql` → click **Go**

### 3. Configure API key
Open `config/config.php` and replace:
```php
define('QWEN_API_KEY', 'YOUR_QWEN_API_KEY_HERE');
```
With your actual Qwen API key from DashScope.

### 4. Run the app
Open your browser and go to:
```
http://localhost/resumebridge/
```

## File Structure
```
resumebridge/
├── index.php          ← Login / Register page
├── logout.php         ← Logout handler
├── resumebridge.sql   ← Database schema (import this)
├── config/
│   └── config.php     ← DB credentials + API key
├── includes/
│   ├── auth.php       ← Session management
│   ├── header.php     ← Shared sidebar/nav
│   └── footer.php     ← Closing HTML
├── pages/
│   ├── dashboard.php  ← Main dashboard
│   ├── analyzer.php   ← AI Resume Analyzer
│   └── history.php    ← Scan history
└── uploads/           ← (for file uploads)
```

## Default Login
Register a new account on the login page — no default admin needed.

## Notes
- For best resume parsing, paste text directly (PDF text extraction is basic)
- The AI model used is `qwen-plus` by default (change in config.php)
- All data is stored per-user in MySQL
