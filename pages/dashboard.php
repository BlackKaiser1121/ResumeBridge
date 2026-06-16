<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$db = getDB();
$uid = $_SESSION['user_id'];

// Stats
$totalResumes = $db->prepare("SELECT COUNT(*) FROM resumes WHERE user_id = ?");
$totalResumes->execute([$uid]);
$resumeCount = $totalResumes->fetchColumn();

$totalScans = $db->prepare("SELECT COUNT(*) FROM match_results WHERE user_id = ?");
$totalScans->execute([$uid]);
$scanCount = $totalScans->fetchColumn();

// Most recommended job title
$topJob = $db->prepare("SELECT jp.job_title FROM match_results mr JOIN job_postings jp ON mr.job_id = jp.job_id WHERE mr.user_id = ? ORDER BY mr.created_at DESC LIMIT 1");
$topJob->execute([$uid]);
$topJobTitle = $topJob->fetchColumn() ?: '—';

// Recent scans
$recent = $db->prepare("
    SELECT mr.*, jp.job_title, jp.company_name, mr.created_at
    FROM match_results mr
    JOIN job_postings jp ON mr.job_id = jp.job_id
    WHERE mr.user_id = ?
    ORDER BY mr.created_at DESC
    LIMIT 5
");
$recent->execute([$uid]);
$recentScans = $recent->fetchAll();

$hour = date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', $_SESSION['full_name'])[0];

$pageTitle = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?> — ResumeBridge</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&family=Syne:wght@500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --bg: #000000; --surface: #09090b; --card: #121214; --border: #27272a;
        --accent: #6366f1; --accent-hover: #4f46e5; --accent2: #ec4899;
        --green: #10b981; --yellow: #eab308; --red: #ef4444;
        --text: #fafafa; --muted: #a1a1aa;
        --font-display: 'Syne', sans-serif; --font-body: 'DM Sans', sans-serif;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: var(--font-body); background-color: var(--bg); color: var(--text); min-height: 100vh; -webkit-font-smoothing: antialiased; overflow-x: hidden; position: relative; }
    .bg-elements { position: fixed; inset: 0; z-index: 0; pointer-events: none; }
    .bg-elements::before { content: ''; position: absolute; inset: 0; background-image: linear-gradient(var(--border) 1px, transparent 1px), linear-gradient(90deg, var(--border) 1px, transparent 1px); background-size: 40px 40px; opacity: 0.2; }
    .glow-1 { position: absolute; width: 600px; height: 600px; background: var(--accent2); filter: blur(150px); opacity: 0.12; top: -20%; left: -10%; border-radius: 50%; animation: float 15s infinite alternate ease-in-out; }
    .glow-2 { position: absolute; width: 500px; height: 500px; background: var(--accent); filter: blur(150px); opacity: 0.12; bottom: -20%; right: -10%; border-radius: 50%; animation: float 20s infinite alternate-reverse ease-in-out; }
    @keyframes float { 0% { transform: translate(0, 0); } 100% { transform: translate(50px, 50px); } }

    .navbar { position: sticky; top: 0; z-index: 50; display: flex; align-items: center; justify-content: space-between; padding: 0 2rem; height: 72px; background: rgba(9, 9, 11, 0.7); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px); border-bottom: 1px solid var(--border); }
    .nav-left { display: flex; align-items: center; gap: 3rem; }
    .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; color: var(--text); }
    .brand-icon { width: 32px; height: 32px; background: linear-gradient(135deg, var(--accent), var(--accent2)); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-family: var(--font-display); font-weight: 800; font-size: 0.9rem; box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3); }
    .brand-text { font-family: var(--font-display); font-size: 1.25rem; font-weight: 700; letter-spacing: -0.5px; }
    .nav-menu { display: flex; align-items: center; gap: 0.5rem; }
    .nav-item { display: flex; align-items: center; gap: 8px; padding: 8px 14px; color: var(--muted); text-decoration: none; font-weight: 500; font-size: 0.95rem; border-radius: 8px; transition: all 0.2s ease; }
    .nav-item svg { width: 18px; height: 18px; }
    .nav-item:hover { color: var(--text); background: rgba(255, 255, 255, 0.05); }
    .nav-item.active { background-color: rgba(99, 102, 241, 0.1); color: var(--accent); border: 1px solid rgba(99, 102, 241, 0.2); }
    .nav-right { display: flex; align-items: center; gap: 1.5rem; }
    .user-profile { display: flex; align-items: center; gap: 12px; padding-left: 1.5rem; border-left: 1px solid var(--border); }
    .avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--card); border: 1px solid var(--border); display: flex; align-items: center; justify-content: center; font-weight: 600; color: var(--accent); font-size: 0.9rem; }
    .user-name { font-size: 0.95rem; font-weight: 600; }

    .main-container { max-width: 1200px; margin: 0 auto; padding: 3rem 1.5rem; position: relative; z-index: 10; }
    .topbar { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 2.5rem; }
    .page-title { font-family: var(--font-display); font-size: 2rem; font-weight: 700; margin-bottom: 0.25rem; }
    .page-subtitle { color: var(--muted); font-size: 1rem; }

    .btn-primary { display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: white; text-decoration: none; border-radius: 12px; font-weight: 600; font-family: var(--font-display); transition: all 0.2s ease; box-shadow: 0 4px 15px rgba(99, 102, 241, 0.2); }
    .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4); }
    .btn-ghost { padding: 8px 16px; background: transparent; color: var(--muted); text-decoration: none; border-radius: 8px; border: 1px solid var(--border); transition: all 0.2s ease; font-size: 0.9rem; }
    .btn-ghost:hover { background: var(--card); color: var(--text); }

    .bento-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5rem; margin-bottom: 1.5rem; }
    .bento-card { background: rgba(18, 18, 20, 0.6); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid var(--border); border-radius: 20px; padding: 1.5rem; transition: border-color 0.3s ease; }

    .stat-header { display: flex; align-items: center; gap: 12px; margin-bottom: 1rem; color: var(--muted); font-size: 0.95rem; font-weight: 500; }
    .stat-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; }
    .stat-icon.indigo { background: rgba(99, 102, 241, 0.1); color: var(--accent); }
    .stat-icon.magenta { background: rgba(236, 72, 153, 0.1); color: var(--accent2); }
    .stat-icon.green { background: rgba(16, 185, 129, 0.1); color: var(--green); }
    .stat-value { font-family: var(--font-display); font-size: 2.5rem; font-weight: 700; }
    .stat-value-sm { font-family: var(--font-display); font-size: 1.3rem; font-weight: 700; color: var(--green); margin-top: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .span-2 { grid-column: span 2; }
    .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 700; margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; }

    .action-card { display: flex; flex-direction: column; justify-content: center; background: rgba(18, 18, 20, 0.6); border: 1px solid var(--border); backdrop-filter: blur(10px); border-radius: 20px; padding: 1.5rem; cursor: pointer; text-decoration: none; color: var(--text); transition: all 0.2s ease; }
    .action-card:hover { border-color: var(--accent); background: var(--card); transform: translateY(-2px); }
    .action-icon { font-size: 2rem; margin-bottom: 1rem; }
    .action-title { font-family: var(--font-display); font-weight: 700; font-size: 1.1rem; margin-bottom: 0.5rem; }
    .action-desc { font-size: 0.85rem; color: var(--muted); line-height: 1.5; }

    .table-container { width: 100%; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 0 1rem 1rem 1rem; color: var(--muted); font-weight: 500; font-size: 0.85rem; border-bottom: 1px solid var(--border); }
    td { padding: 1rem; border-bottom: 1px solid var(--border); font-size: 0.95rem; }
    tr:last-child td { border-bottom: none; }
    tr:hover td { background: rgba(255,255,255,0.02); }
    .job-title-cell { font-weight: 600; color: var(--text); }
    .company { color: var(--muted); font-size: 0.85rem; margin-top: 2px; }

    .empty-state { text-align: center; padding: 3rem 1rem; border: 1px dashed var(--border); border-radius: 16px; background: rgba(255,255,255,0.01); }
    .empty-icon { font-size: 2.5rem; margin-bottom: 1rem; opacity: 0.5; }
    .empty-title { font-weight: 600; margin-bottom: 0.5rem; }
    .empty-desc { color: var(--muted); font-size: 0.9rem; margin-bottom: 1.5rem; }

    @media (max-width: 900px) { .bento-grid { grid-template-columns: 1fr; } .span-2 { grid-column: span 1; } .nav-left { gap: 1rem; } .brand-text, .user-name { display: none; } }
</style>
</head>
<body>
    <div class="bg-elements"><div class="glow-1"></div><div class="glow-2"></div></div>

    <nav class="navbar">
        <div class="nav-left">
            <a href="dashboard.php" class="brand">
                <div class="brand-icon">RB</div>
                <div class="brand-text">ResumeBridge</div>
            </a>
            <div class="nav-menu">
                <a href="dashboard.php" class="nav-item active">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    Dashboard
                </a>
                <a href="analyzer.php" class="nav-item">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Analyzer
                </a>
                <a href="history.php" class="nav-item">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    History
                </a>
            </div>
        </div>
        <div class="nav-right">
            <div class="user-profile">
                <div class="avatar"><?= substr($firstName, 0, 1) ?></div>
                <div class="user-name"><?= htmlspecialchars($_SESSION['full_name']) ?></div>
                <a href="/resumebridge/logout.php" title="Logout" style="color:var(--muted); margin-left:8px; transition:color 0.2s">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </a>
            </div>
        </div>
    </nav>

    <main class="main-container">
        <header class="topbar">
            <div>
                <div class="page-title"><?= $greeting ?>, <?= htmlspecialchars($firstName) ?> 👋</div>
                <div class="page-subtitle">Ready to find your next job?</div>
            </div>
            <a href="analyzer.php" class="btn-primary">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                New Analysis
            </a>
        </header>

        <div class="bento-grid">
            <div class="bento-card">
                <div class="stat-header">
                    <div class="stat-icon indigo">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    Resumes Uploaded
                </div>
                <div class="stat-value"><?= $resumeCount ?></div>
            </div>

            <div class="bento-card">
                <div class="stat-header">
                    <div class="stat-icon magenta">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    Analyses Done
                </div>
                <div class="stat-value"><?= $scanCount ?></div>
            </div>

            <div class="bento-card">
                <div class="stat-header">
                    <div class="stat-icon green">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    Latest Recommended Job
                </div>
                <div class="stat-value-sm"><?= htmlspecialchars($topJobTitle) ?></div>
            </div>
        </div>

        <div class="bento-grid">
            <div class="bento-card span-2">
                <div class="card-title">
                    Recent Analyses
                    <a href="history.php" class="btn-ghost">View All</a>
                </div>

                <?php if (empty($recentScans)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">🔍</div>
                        <div class="empty-title">No analyses yet</div>
                        <div class="empty-desc">Upload your resume and let AI find the jobs best suited for you.</div>
                        <a href="analyzer.php" class="btn-primary" style="padding: 10px 16px; font-size: 0.9rem;">Run First Analysis</a>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Top Recommended Job</th>
                                    <th>Date</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentScans as $scan): ?>
                                <tr>
                                    <td>
                                        <div class="job-title-cell"><?= htmlspecialchars($scan['job_title']) ?></div>
                                        <div class="company">AI Recommendation</div>
                                    </td>
                                    <td style="color:var(--muted); font-size:0.85rem;"><?= date('M j, Y', strtotime($scan['created_at'])) ?></td>
                                    <td style="text-align:right;"><a href="history.php?id=<?= $scan['match_id'] ?>" class="btn-ghost">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                <a href="analyzer.php" class="action-card">
                    <div class="action-icon">📄</div>
                    <div class="action-title">Analyze Resume</div>
                    <div class="action-desc">Paste your resume and let AI recommend the jobs you're best suited for.</div>
                </a>
                <a href="history.php" class="action-card" style="border-color: rgba(236, 72, 153, 0.2);">
                    <div class="action-icon">📊</div>
                    <div class="action-title">View History</div>
                    <div class="action-desc">Review all your previous AI job recommendations.</div>
                </a>
            </div>
        </div>
    </main>
</body>
</html>