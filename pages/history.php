<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$db = getDB();
$uid = $_SESSION['user_id'];

// View specific result
$viewId = isset($_GET['id']) ? (int)$_GET['id'] : null;
$detail = null;
if ($viewId) {
    $stmt = $db->prepare("
        SELECT mr.*, jp.job_title, jp.company_name, jp.description as job_desc
        FROM match_results mr
        JOIN job_postings jp ON mr.job_id = jp.job_id
        WHERE mr.match_id = ? AND mr.user_id = ?
    ");
    $stmt->execute([$viewId, $uid]);
    $detail = $stmt->fetch();
}

// All history
$stmt = $db->prepare("
    SELECT mr.*, jp.job_title, jp.company_name
    FROM match_results mr
    JOIN job_postings jp ON mr.job_id = jp.job_id
    WHERE mr.user_id = ?
    ORDER BY mr.created_at DESC
");
$stmt->execute([$uid]);
$history = $stmt->fetchAll();

$pageTitle = 'History';
$firstName = explode(' ', $_SESSION['full_name'])[0];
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

    .main-container { max-width: 1000px; margin: 0 auto; padding: 3rem 1.5rem; position: relative; z-index: 10; }
    .topbar { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 2.5rem; }
    .page-title { font-family: var(--font-display); font-size: 2rem; font-weight: 700; margin-bottom: 0.25rem; }
    .page-subtitle { color: var(--muted); font-size: 1rem; }

    .btn-primary { display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: white; text-decoration: none; border-radius: 12px; font-weight: 600; font-family: var(--font-display); transition: all 0.2s ease; box-shadow: 0 4px 15px rgba(99, 102, 241, 0.2); border: none; cursor: pointer; font-size: 0.95rem; }
    .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4); }
    .btn-ghost { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; background: transparent; color: var(--muted); text-decoration: none; border-radius: 8px; border: 1px solid var(--border); transition: all 0.2s ease; font-size: 0.9rem; cursor: pointer; }
    .btn-ghost:hover { background: var(--card); color: var(--text); }

    .bento-card { background: rgba(18, 18, 20, 0.6); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid var(--border); border-radius: 20px; padding: 2rem; }

    .table-container { width: 100%; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 0 1rem 1rem 1rem; color: var(--muted); font-weight: 500; font-size: 0.85rem; border-bottom: 1px solid var(--border); }
    td { padding: 1.25rem 1rem; border-bottom: 1px solid var(--border); font-size: 0.95rem; }
    tr:last-child td { border-bottom: none; }
    tr:hover td { background: rgba(255,255,255,0.02); }
    .job-title { font-weight: 600; color: var(--text); }
    .company { color: var(--muted); font-size: 0.85rem; margin-top: 2px; }

    .empty-state { text-align: center; padding: 4rem 1rem; border: 1px dashed var(--border); border-radius: 16px; background: rgba(255,255,255,0.01); }
    .empty-icon { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; }
    .empty-title { font-weight: 600; font-size: 1.1rem; margin-bottom: 0.5rem; }
    .empty-desc { color: var(--muted); font-size: 0.95rem; margin-bottom: 1.5rem; }

    @media (max-width: 900px) {
        .jobs-detail-grid { grid-template-columns: 1fr !important; }
        .nav-left { gap: 1rem; }
        .brand-text, .user-name { display: none; }
        .topbar { flex-direction: column; align-items: flex-start; gap: 1rem; }
    }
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
                <a href="dashboard.php" class="nav-item">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    Dashboard
                </a>
                <a href="analyzer.php" class="nav-item">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Analyzer
                </a>
                <a href="history.php" class="nav-item active">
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
                <div class="page-title">Scan History</div>
                <div class="page-subtitle">
                    <?= $detail ? htmlspecialchars($detail['job_title']) . ' — AI Recommendation' : count($history) . ' total scans performed' ?>
                </div>
            </div>
            <a href="analyzer.php" class="btn-primary">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New Analysis
            </a>
        </header>

        <?php if ($detail): ?>
            <?php
                $raw    = $detail['ai_feedback'];
                $parsed = json_decode($raw, true);
                $summary = $parsed['summary'] ?? '';
                $jobs    = $parsed['jobs'] ?? [];
                $colors  = [
                    ['accent'=>'#6366f1','bg'=>'rgba(99,102,241,0.08)','border'=>'rgba(99,102,241,0.25)','tag_bg'=>'rgba(99,102,241,0.15)','tag_color'=>'#818cf8'],
                    ['accent'=>'#10b981','bg'=>'rgba(16,185,129,0.08)','border'=>'rgba(16,185,129,0.25)','tag_bg'=>'rgba(16,185,129,0.15)','tag_color'=>'#34d399'],
                    ['accent'=>'#ec4899','bg'=>'rgba(236,72,153,0.08)','border'=>'rgba(236,72,153,0.25)','tag_bg'=>'rgba(236,72,153,0.15)','tag_color'=>'#f472b6'],
                ];
                $ranks  = ['#1 Best Match', '#2 Best Match', '#3 Best Match'];
                $clean  = fn($s) => preg_replace('/^[-•*]\s*/', '', $s);
            ?>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <a href="history.php" class="btn-ghost">
                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    Back to List
                </a>
                <span style="color:var(--muted); font-size:0.9rem;">Scanned on <?= date('M j, Y g:i A', strtotime($detail['created_at'])) ?></span>
            </div>

            <?php if ($summary): ?>
            <div style="background:rgba(99,102,241,0.08); border:1px solid rgba(99,102,241,0.2); border-radius:14px; padding:16px 20px; margin-bottom:1.5rem; display:flex; align-items:flex-start; gap:12px;">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="#6366f1" stroke-width="2" style="flex-shrink:0;margin-top:2px"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                <p style="color:var(--muted); font-size:0.95rem; line-height:1.6;"><?= htmlspecialchars($summary) ?></p>
            </div>
            <?php endif; ?>

            <?php if (!empty($jobs)): ?>
            <div class="jobs-detail-grid" style="display:grid; grid-template-columns:repeat(3,1fr); gap:20px; margin-bottom:1.5rem;">
                <?php foreach ($jobs as $i => $job):
                    $c = $colors[$i] ?? $colors[0];
                ?>
                <div style="background:rgba(18,18,20,0.7); border:1px solid <?= $c['border'] ?>; border-radius:18px; overflow:hidden; display:flex; flex-direction:column;">
                    <div style="padding:20px 20px 16px; border-bottom:1px solid var(--border); background:<?= $c['bg'] ?>;">
                        <div style="font-size:10px; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; color:<?= $c['accent'] ?>; margin-bottom:6px;"><?= $ranks[$i] ?></div>
                        <div style="font-family:var(--font-display); font-size:1.1rem; font-weight:700; line-height:1.3;"><?= htmlspecialchars($job['title']) ?></div>
                    </div>
                    <?php if (!empty($job['fit'])): ?>
                    <div style="font-size:0.875rem; color:var(--muted); line-height:1.6; padding:16px 20px; border-bottom:1px solid var(--border);"><?= htmlspecialchars($job['fit']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($job['skills'])): ?>
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border);">
                        <div style="font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; color:var(--muted); margin-bottom:10px;">Matching Skills</div>
                        <?php foreach ($job['skills'] as $skill): if(trim($skill)): ?>
                            <span style="display:inline-block; padding:4px 10px; border-radius:100px; font-size:12px; font-weight:500; margin:2px; background:<?= $c['tag_bg'] ?>; color:<?= $c['tag_color'] ?>"><?= htmlspecialchars($skill) ?></span>
                        <?php endif; endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($job['tips'])): ?>
                    <div style="padding:14px 20px;">
                        <div style="font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; color:var(--muted); margin-bottom:10px;">How to Land It</div>
                        <?php foreach ($job['tips'] as $tip): if(trim($tip)): ?>
                            <div style="display:flex; gap:8px; align-items:flex-start; padding:5px 0; font-size:0.875rem; color:var(--muted); line-height:1.5;"><span style="color:var(--accent); font-weight:700; flex-shrink:0;">→</span><?= htmlspecialchars($clean($tip)) ?></div>
                        <?php endif; endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="bento-card">
                <p style="color:var(--muted); line-height:1.7; font-size:0.95rem;"><?= nl2br(htmlspecialchars($raw)) ?></p>
            </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="bento-card">
                <?php if (empty($history)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">📭</div>
                        <div class="empty-title">No scans found</div>
                        <div class="empty-desc">You haven't run any resume analyses yet.</div>
                        <a href="analyzer.php" class="btn-primary" style="padding: 10px 16px; font-size: 0.9rem;">Start First Scan</a>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Top Recommended Job</th>
                                    <th>Date Scanned</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($history as $i => $scan): ?>
                                <tr>
                                    <td style="color:var(--muted);"><?= $i + 1 ?></td>
                                    <td>
                                        <div class="job-title"><?= htmlspecialchars($scan['job_title']) ?></div>
                                        <div class="company">AI Recommendation</div>
                                    </td>
                                    <td style="color:var(--muted); font-size:0.85rem;"><?= date('M j, Y', strtotime($scan['created_at'])) ?></td>
                                    <td style="text-align:right;">
                                        <a href="?id=<?= $scan['match_id'] ?>" class="btn-ghost">Review</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    </main>
</body>
</html>
