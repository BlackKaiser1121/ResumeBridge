<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$pageTitle = 'AI Analyzer';
$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDB();
    $uid = $_SESSION['user_id'];

    $resumeText = trim($_POST['resume_text'] ?? '');

    if (!empty($_FILES['resume_file']['tmp_name'])) {
        $file = $_FILES['resume_file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $resumeText = file_get_contents($file['tmp_name']);
        if ($ext === 'pdf') {
            $resumeText = preg_replace('/[^\x20-\x7E\n\r\t]/', ' ', $resumeText);
            $resumeText = preg_replace('/\s+/', ' ', $resumeText);
        }
    }

    if (empty($resumeText)) {
        $error = 'Please provide your resume text.';
    } else {
        $prompt = 'You are a professional career counselor. Analyze the resume below and recommend the top 3 jobs this person is best suited for.

Respond ONLY with a valid JSON object. No explanation, no markdown, no code fences. Just raw JSON like this:

{"summary":"Overall career direction in 1-2 sentences.","jobs":[{"title":"Job Title","fit":"2-3 sentences on why they fit.","skills":["skill 1","skill 2","skill 3"],"tips":["tip 1","tip 2","tip 3"]},{"title":"Job Title","fit":"2-3 sentences on why they fit.","skills":["skill 1","skill 2","skill 3"],"tips":["tip 1","tip 2","tip 3"]},{"title":"Job Title","fit":"2-3 sentences on why they fit.","skills":["skill 1","skill 2","skill 3"],"tips":["tip 1","tip 2","tip 3"]}]}

--- RESUME ---
' . $resumeText;

        $prompt = mb_convert_encoding($prompt, 'UTF-8', 'UTF-8');

        $payload = [
            'model' => 'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free',
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'stream' => false,
        ];

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . QWEN_API_KEY,
                'Content-Type: application/json',
                'HTTP-Referer: http://localhost',
                'X-Title: ResumeBridge'
            ],
            CURLOPT_TIMEOUT => 120
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response, true);
        $aiText = $data['choices'][0]['message']['content'] ?? '';

        if (empty($aiText)) {
            $error = 'AI did not return a response. Debug: ' . htmlspecialchars($response);
        } else {
            // Strip any markdown code fences the model may have added anyway
            $aiText = preg_replace('/^```(?:json)?\s*/i', '', trim($aiText));
            $aiText = preg_replace('/\s*```$/', '', $aiText);

            $parsed = json_decode($aiText, true);

            if (!$parsed || empty($parsed['jobs'])) {
                // JSON failed — show raw text in a readable way
                $error = 'Could not parse AI response. Raw output: <br><pre style="white-space:pre-wrap;font-size:13px;margin-top:8px;">' . htmlspecialchars($aiText) . '</pre>';
            } else {
                // Save to DB
                $stmtResume = $db->prepare("INSERT INTO resumes (user_id, file_name, raw_text) VALUES (?, ?, ?)");
                $stmtResume->execute([$uid, 'paste_' . time(), $resumeText]);
                $resumeId = $db->lastInsertId();

                $firstTitle = $parsed['jobs'][0]['title'] ?? 'Job Recommendations';
                $stmtJob = $db->prepare("INSERT INTO job_postings (user_id, job_title, company_name, description) VALUES (?, ?, ?, ?)");
                $stmtJob->execute([$uid, $firstTitle, 'AI Recommendation', 'Resume-based job matching']);
                $jobId = $db->lastInsertId();

                $stmtMatch = $db->prepare("INSERT INTO match_results (user_id, resume_id, job_id, match_score, ai_feedback) VALUES (?, ?, ?, ?, ?)");
                $stmtMatch->execute([$uid, $resumeId, $jobId, 100, $aiText]);

                $result = $parsed;
            }
        }
    }
}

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
        --accent: #6366f1; --accent2: #ec4899; --green: #10b981; --yellow: #eab308;
        --red: #ef4444; --text: #fafafa; --muted: #a1a1aa;
        --font-display: 'Syne', sans-serif; --font-body: 'DM Sans', sans-serif;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: var(--font-body); background-color: var(--bg); color: var(--text); min-height: 100vh; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
    .bg-elements { position: fixed; inset: 0; z-index: 0; pointer-events: none; }
    .bg-elements::before { content: ''; position: absolute; inset: 0; background-image: linear-gradient(var(--border) 1px, transparent 1px), linear-gradient(90deg, var(--border) 1px, transparent 1px); background-size: 40px 40px; opacity: 0.2; }
    .glow-1 { position: absolute; width: 600px; height: 600px; background: var(--accent2); filter: blur(150px); opacity: 0.12; top: -20%; left: -10%; border-radius: 50%; animation: float 15s infinite alternate ease-in-out; }
    .glow-2 { position: absolute; width: 500px; height: 500px; background: var(--accent); filter: blur(150px); opacity: 0.12; bottom: -20%; right: -10%; border-radius: 50%; animation: float 20s infinite alternate-reverse ease-in-out; }
    @keyframes float { 0% { transform: translate(0,0); } 100% { transform: translate(50px,50px); } }

    .navbar { position: sticky; top: 0; z-index: 50; display: flex; align-items: center; justify-content: space-between; padding: 0 2rem; height: 72px; background: rgba(9,9,11,0.7); backdrop-filter: blur(16px); border-bottom: 1px solid var(--border); }
    .nav-left { display: flex; align-items: center; gap: 3rem; }
    .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; color: var(--text); }
    .brand-icon { width: 32px; height: 32px; background: linear-gradient(135deg, var(--accent), var(--accent2)); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-family: var(--font-display); font-weight: 800; font-size: 0.9rem; }
    .brand-text { font-family: var(--font-display); font-size: 1.25rem; font-weight: 700; }
    .nav-menu { display: flex; align-items: center; gap: 0.5rem; }
    .nav-item { display: flex; align-items: center; gap: 8px; padding: 8px 14px; color: var(--muted); text-decoration: none; font-weight: 500; font-size: 0.95rem; border-radius: 8px; transition: all 0.2s; }
    .nav-item svg { width: 18px; height: 18px; }
    .nav-item:hover { color: var(--text); background: rgba(255,255,255,0.05); }
    .nav-item.active { background: rgba(99,102,241,0.1); color: var(--accent); border: 1px solid rgba(99,102,241,0.2); }
    .nav-right { display: flex; align-items: center; }
    .user-profile { display: flex; align-items: center; gap: 12px; padding-left: 1.5rem; border-left: 1px solid var(--border); }
    .avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--card); border: 1px solid var(--border); display: flex; align-items: center; justify-content: center; font-weight: 600; color: var(--accent); font-size: 0.9rem; }
    .user-name { font-size: 0.95rem; font-weight: 600; }

    .main-container { max-width: 1000px; margin: 0 auto; padding: 3rem 1.5rem; position: relative; z-index: 10; }
    .page-title { font-family: var(--font-display); font-size: 2rem; font-weight: 700; margin-bottom: 0.25rem; }
    .page-subtitle { color: var(--muted); font-size: 1rem; margin-bottom: 2.5rem; }

    .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 12px; font-weight: 600; font-family: var(--font-display); transition: all 0.2s; cursor: pointer; border: none; text-decoration: none; }
    .btn-primary { padding: 14px 24px; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: white; font-size: 1rem; }
    .btn-primary:hover { transform: translateY(-2px); }
    .btn-primary:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
    .btn-ghost { padding: 10px 18px; background: transparent; color: var(--muted); border: 1px solid var(--border); font-size: 0.95rem; }
    .btn-ghost:hover { background: var(--card); color: var(--text); }

    .bento-card { background: rgba(18,18,20,0.6); backdrop-filter: blur(10px); border: 1px solid var(--border); border-radius: 20px; padding: 2rem; }
    .alert { padding: 14px 16px; border-radius: 12px; margin-bottom: 1.5rem; font-size: 0.95rem; display: flex; align-items: flex-start; gap: 10px; }
    .alert-error { background: rgba(239,68,68,0.1); color: #f87171; border: 1px solid rgba(239,68,68,0.2); }

    .input-label { display: block; font-size: 0.85rem; color: var(--text); margin-bottom: 8px; font-weight: 600; }
    .input-field { width: 100%; padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; color: var(--text); font-family: var(--font-body); font-size: 0.95rem; outline: none; transition: all 0.2s; line-height: 1.6; }
    .input-field::placeholder { color: #52525b; }
    .input-field:focus { border-color: var(--accent); background: rgba(99,102,241,0.05); box-shadow: 0 0 0 4px rgba(99,102,241,0.15); }
    .toggle-btn { padding: 8px 16px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--muted); cursor: pointer; font-size: 0.85rem; font-weight: 600; transition: all 0.2s; }
    .toggle-btn.active { border-color: var(--accent); background: rgba(99,102,241,0.1); color: var(--accent); }
    .upload-zone { border: 2px dashed var(--border); border-radius: 12px; padding: 40px; text-align: center; cursor: pointer; transition: all 0.2s; }
    .upload-zone:hover { border-color: var(--accent); background: rgba(99,102,241,0.05); }

    /* Results */
    .summary-bar { background: rgba(99,102,241,0.08); border: 1px solid rgba(99,102,241,0.2); border-radius: 14px; padding: 16px 20px; margin-bottom: 24px; display: flex; align-items: flex-start; gap: 12px; }
    .summary-bar p { color: var(--muted); font-size: 0.95rem; line-height: 1.6; }

    .jobs-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 20px; margin-bottom: 28px; }

    .job-card { background: rgba(18,18,20,0.7); border: 1px solid var(--border); border-radius: 18px; overflow: hidden; display: flex; flex-direction: column; }
    .job-card-header { padding: 20px 20px 16px; border-bottom: 1px solid var(--border); }
    .job-rank { font-size: 10px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; margin-bottom: 6px; }
    .job-title-text { font-family: var(--font-display); font-size: 1.1rem; font-weight: 700; line-height: 1.3; }
    .job-fit { font-size: 0.875rem; color: var(--muted); line-height: 1.6; padding: 16px 20px; border-bottom: 1px solid var(--border); }

    .job-section { padding: 14px 20px; border-bottom: 1px solid var(--border); }
    .job-section:last-child { border-bottom: none; }
    .job-section-title { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: var(--muted); margin-bottom: 10px; }
    .tag { display: inline-block; padding: 4px 10px; border-radius: 100px; font-size: 12px; font-weight: 500; margin: 2px; }
    .tip-item { display: flex; gap: 8px; align-items: flex-start; padding: 5px 0; font-size: 0.875rem; color: var(--muted); line-height: 1.5; }
    .tip-item::before { content: '→'; color: var(--accent); font-weight: 700; flex-shrink: 0; margin-top: 1px; }

    @keyframes spin { to { transform: rotate(360deg); } }
    .spinner { width: 18px; height: 18px; border: 2px solid rgba(255,255,255,0.3); border-top-color: white; border-radius: 50%; animation: spin 0.7s linear infinite; }
    @media (max-width: 900px) { .jobs-grid { grid-template-columns: 1fr; } .nav-left { gap: 1rem; } .brand-text, .user-name { display: none; } }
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
            <a href="analyzer.php" class="nav-item active">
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
            <a href="/resumebridge/logout.php" title="Logout" style="color:var(--muted);margin-left:8px;">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            </a>
        </div>
    </div>
</nav>

<main class="main-container">
    <div class="page-title">AI Job Finder</div>
    <div class="page-subtitle">Paste your resume — AI will recommend the jobs you're best suited for.</div>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div><?= $error ?></div>
        </div>
    <?php endif; ?>

    <?php if ($result): ?>
        <?php
        $colors = [
            ['accent' => '#6366f1', 'bg' => 'rgba(99,102,241,0.08)', 'border' => 'rgba(99,102,241,0.25)', 'tag_bg' => 'rgba(99,102,241,0.15)', 'tag_color' => '#818cf8'],
            ['accent' => '#10b981', 'bg' => 'rgba(16,185,129,0.08)', 'border' => 'rgba(16,185,129,0.25)', 'tag_bg' => 'rgba(16,185,129,0.15)', 'tag_color' => '#34d399'],
            ['accent' => '#ec4899', 'bg' => 'rgba(236,72,153,0.08)', 'border' => 'rgba(236,72,153,0.25)', 'tag_bg' => 'rgba(236,72,153,0.15)', 'tag_color' => '#f472b6'],
        ];
        $ranks = ['#1 Best Match', '#2 Best Match', '#3 Best Match'];
        ?>

        <?php if (!empty($result['summary'])): ?>
        <div class="summary-bar">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="#6366f1" stroke-width="2" style="flex-shrink:0;margin-top:2px"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
            <p><?= htmlspecialchars($result['summary']) ?></p>
        </div>
        <?php endif; ?>

        <div class="jobs-grid">
        <?php foreach ($result['jobs'] as $i => $job):
            $c = $colors[$i] ?? $colors[0];
        ?>
            <div class="job-card" style="border-color:<?= $c['border'] ?>;">
                <div class="job-card-header" style="background:<?= $c['bg'] ?>;">
                    <div class="job-rank" style="color:<?= $c['accent'] ?>"><?= $ranks[$i] ?></div>
                    <div class="job-title-text"><?= htmlspecialchars($job['title']) ?></div>
                </div>

                <div class="job-fit"><?= htmlspecialchars($job['fit']) ?></div>

                <?php if (!empty($job['skills'])): ?>
                <div class="job-section">
                    <div class="job-section-title">Matching Skills</div>
                    <div>
                        <?php foreach ($job['skills'] as $skill): if(trim($skill)): ?>
                            <span class="tag" style="background:<?= $c['tag_bg'] ?>;color:<?= $c['tag_color'] ?>"><?= htmlspecialchars($skill) ?></span>
                        <?php endif; endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($job['tips'])): ?>
                <div class="job-section">
                    <div class="job-section-title">How to Land It</div>
                    <?php foreach ($job['tips'] as $tip): if(trim($tip)): ?>
                        <div class="tip-item"><?= htmlspecialchars($tip) ?></div>
                    <?php endif; endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>

        <div style="display:flex;gap:12px;margin-bottom:3rem;justify-content:center;">
            <button onclick="document.getElementById('analyze-form').scrollIntoView({behavior:'smooth'})" class="btn btn-primary">Analyze Another Resume</button>
            <a href="history.php" class="btn btn-ghost">View History</a>
        </div>
    <?php endif; ?>

    <div class="bento-card" id="analyze-form">
        <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:1.5rem;">
            <?= $result ? 'Analyze Another Resume' : 'Paste Your Resume' ?>
        </div>
        <form method="POST" enctype="multipart/form-data" onsubmit="showLoading()">
            <div style="margin-bottom:1.5rem;">
                <label class="input-label">Your Resume</label>
                <div style="display:flex;gap:10px;margin-bottom:12px;">
                    <button type="button" onclick="setResumeMode('paste')" id="btn-paste" class="toggle-btn active">Paste Text</button>
                    <button type="button" onclick="setResumeMode('upload')" id="btn-upload" class="toggle-btn">Upload File</button>
                </div>
                <div id="resume-paste">
                    <textarea name="resume_text" rows="12" class="input-field" placeholder="Paste your full resume text here..."></textarea>
                </div>
                <div id="resume-upload" style="display:none;">
                    <div class="upload-zone" onclick="document.getElementById('file-input').click()">
                        <div style="font-size:32px;margin-bottom:12px;">📄</div>
                        <div style="font-size:1rem;font-weight:500;">Click to upload</div>
                        <div style="font-size:0.85rem;color:var(--muted);margin-top:6px;">Supported: .txt, .pdf, .docx</div>
                    </div>
                    <input type="file" id="file-input" name="resume_file" accept=".txt,.pdf,.docx" style="display:none" onchange="showFileName(this)">
                    <div id="file-name" style="font-size:0.9rem;color:var(--accent);margin-top:10px;font-weight:500;"></div>
                </div>
            </div>

            <div style="display:flex;align-items:center;gap:16px;">
                <button type="submit" class="btn btn-primary" id="submit-btn">
                    <span id="btn-inner" style="display:flex;align-items:center;gap:8px;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        Find My Best Jobs
                    </span>
                </button>
                <span id="loading-msg" style="font-size:0.85rem;color:var(--muted);">Takes ~15–30 seconds</span>
            </div>
        </form>
    </div>
</main>

<script>
function showLoading() {
    const btn = document.getElementById('submit-btn');
    const inner = document.getElementById('btn-inner');
    const msg = document.getElementById('loading-msg');
    btn.disabled = true;
    inner.innerHTML = '<div class="spinner"></div> Analyzing...';
    msg.textContent = '⏳ AI is thinking, please wait...';
    msg.style.color = 'var(--accent)';
}
function setResumeMode(mode) {
    const isPaste = mode === 'paste';
    document.getElementById('resume-paste').style.display = isPaste ? 'block' : 'none';
    document.getElementById('resume-upload').style.display = isPaste ? 'none' : 'block';
    document.getElementById('btn-paste').classList.toggle('active', isPaste);
    document.getElementById('btn-upload').classList.toggle('active', !isPaste);
}
function showFileName(input) {
    const name = input.files[0]?.name;
    document.getElementById('file-name').innerHTML = name ? '✓ ' + name : '';
}
</script>
</body>
</html>
