<?php
// backend/api/candidate.php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Auth.php';
require_once __DIR__ . '/../helpers/SkillMatcher.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$auth   = Auth::requireRole('candidate');
$userId = $auth['user_id'];

$db = db();
$stmt = $db->prepare("SELECT id FROM candidate_profiles WHERE user_id = ?");
$stmt->execute([$userId]);
$candidate = $stmt->fetch();
$candidateId = $candidate['id'] ?? null;

if (!$candidateId && $action !== 'init') {
    // Auto-init profile if missing
    $db->prepare("INSERT INTO candidate_profiles (user_id, full_name) VALUES (?, 'New Candidate')")->execute([$userId]);
    $candidateId = (int)$db->lastInsertId();
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

match (true) {
    $method === 'GET'  && $action === 'dashboard'          => getDashboard($db, $candidateId),
    $method === 'GET'  && $action === 'profile'            => getProfile($db, $candidateId),
    $method === 'POST' && $action === 'profile_phase1'     => savePhase1($db, $candidateId, $body),
    $method === 'POST' && $action === 'profile_phase2'     => savePhase2($db, $candidateId, $body),
    $method === 'POST' && $action === 'profile_phase3'     => savePhase3($db, $candidateId, $body),
    $method === 'POST' && $action === 'upload_picture'     => uploadPicture($db, $candidateId),
    $method === 'GET'  && $action === 'jobs'               => getJobs($db, $candidateId),
    $method === 'GET'  && $action === 'recommendations'    => getRecommendations($db, $candidateId),
    $method === 'POST' && $action === 'apply'              => applyJob($db, $candidateId, $body),
    $method === 'POST' && $action === 'withdraw'           => withdrawApplication($db, $candidateId, $body),
    $method === 'GET'  && $action === 'applications'       => getApplications($db, $candidateId),
    $method === 'POST' && $action === 'save_job'           => saveJob($db, $candidateId, $body),
    $method === 'DELETE'&& $action === 'unsave_job'        => unsaveJob($db, $candidateId, $body),
    $method === 'GET'  && $action === 'saved_jobs'         => getSavedJobs($db, $candidateId),
    $method === 'GET'  && $action === 'alerts'             => getAlerts($db, $candidateId),
    $method === 'POST' && $action === 'create_alert'       => createAlert($db, $candidateId, $body),
    $method === 'DELETE'&& $action === 'delete_alert'      => deleteAlert($db, $candidateId, $body),
    $method === 'GET'  && $action === 'skills_search'      => searchSkills($db, $_GET['q'] ?? ''),
    $method === 'GET'  && $action === 'divisions'          => getDivisions($db),
    $method === 'GET'  && $action === 'districts'          => getDistricts($db, (int)($_GET['division_id'] ?? 0)),
    $method === 'GET'  && $action === 'categories'         => getCategories($db),
    $method === 'GET'  && $action === 'notifications'      => getNotifications($db, $userId),
    $method === 'POST' && $action === 'mark_read'          => markNotifRead($db, $userId, $body),
    $method === 'POST' && $action === 'change_password'    => changePassword($db, $userId, $body),
    $method === 'GET'  && $action === 'match_score'        => getMatchScore($db, $candidateId, (int)($_GET['job_id'] ?? 0)),
    default => respondError('Invalid action', 404),
};

// ============================================================
// DASHBOARD
// ============================================================
function getDashboard(PDO $db, int $candidateId): void {
    $stmt = $db->prepare("
        SELECT
            cp.full_name, cp.profile_picture, cp.completeness_score,
            (SELECT COUNT(*) FROM job_applications WHERE candidate_id = ?) AS total_applied,
            (SELECT COUNT(*) FROM saved_jobs WHERE candidate_id = ?) AS total_saved,
            (SELECT COUNT(*) FROM job_alerts WHERE candidate_id = ? AND is_active=1) AS active_alerts
        FROM candidate_profiles cp WHERE cp.id = ?
    ");
    $stmt->execute([$candidateId, $candidateId, $candidateId, $candidateId]);
    $overview = $stmt->fetch();

    // Recent applications
    $stmt2 = $db->prepare("
        SELECT ja.id, ja.status, ja.applied_at, ja.match_score,
               j.title, ep.company_name, ep.logo
        FROM job_applications ja
        JOIN jobs j ON j.id = ja.job_id
        JOIN employer_profiles ep ON ep.id = j.employer_id
        WHERE ja.candidate_id = ?
        ORDER BY ja.applied_at DESC LIMIT 5
    ");
    $stmt2->execute([$candidateId]);
    $recentApplications = $stmt2->fetchAll();

    // Top 3 job recommendations
    $matcher = new SkillMatcher();
    $recommendations = $matcher->getRecommendations($candidateId, 3);

    // Recently viewed
    $stmt3 = $db->prepare("
        SELECT jv.viewed_at, j.title, j.id as job_id, ep.company_name
        FROM job_views jv
        JOIN jobs j ON j.id = jv.job_id
        JOIN employer_profiles ep ON ep.id = j.employer_id
        WHERE jv.candidate_id = ?
        ORDER BY jv.viewed_at DESC LIMIT 5
    ");
    $stmt3->execute([$candidateId]);
    $recentViews = $stmt3->fetchAll();

    respond(true, [
        'overview'         => $overview,
        'recent_apps'      => $recentApplications,
        'recommendations'  => $recommendations,
        'recent_views'     => $recentViews,
    ]);
}

// ============================================================
// PROFILE GETTERS
// ============================================================
function getProfile(PDO $db, int $candidateId): void {
    $stmt = $db->prepare("SELECT * FROM candidate_profiles WHERE id = ?");
    $stmt->execute([$candidateId]);
    $profile = $stmt->fetch();

    // Skills
    $stmt2 = $db->prepare("
        SELECT cs.skill_id, cs.proficiency, cs.years_experience, s.name AS skill_name
        FROM candidate_skills cs JOIN skills s ON s.id = cs.skill_id
        WHERE cs.candidate_id = ?
    ");
    $stmt2->execute([$candidateId]);
    $profile['skills'] = $stmt2->fetchAll();

    // Languages
    $stmt3 = $db->prepare("
        SELECT cl.language_id, cl.proficiency, l.name
        FROM candidate_languages cl JOIN languages l ON l.id = cl.language_id
        WHERE cl.candidate_id = ?
    ");
    $stmt3->execute([$candidateId]);
    $profile['languages'] = $stmt3->fetchAll();

    // Experience
    $stmt4 = $db->prepare("
        SELECT * FROM candidate_experiences WHERE candidate_id = ? ORDER BY sort_order, start_date DESC
    ");
    $stmt4->execute([$candidateId]);
    $profile['experiences'] = $stmt4->fetchAll();

    // Education
    $stmt5 = $db->prepare("
        SELECT * FROM candidate_education WHERE candidate_id = ? ORDER BY sort_order, end_year DESC
    ");
    $stmt5->execute([$candidateId]);
    $profile['education'] = $stmt5->fetchAll();

    respond(true, $profile);
}

// ============================================================
// PHASE 1: BASIC INFO
// ============================================================
function savePhase1(PDO $db, int $candidateId, array $data): void {
    $allowed = ['full_name','date_of_birth','phone','address_full','preferred_division_id','preferred_district_id','latitude','longitude'];
    $set = [];
    $vals = [];
    foreach ($allowed as $field) {
        if (array_key_exists($field, $data)) {
            $set[] = "$field = ?";
            $vals[] = $data[$field] ?: null;
        }
    }
    if (empty($set)) respondError('No data provided');

    $vals[] = $candidateId;
    $db->prepare("UPDATE candidate_profiles SET " . implode(', ', $set) . " WHERE id = ?")->execute($vals);

    recalculateCompleteness($db, $candidateId);
    respond(true, null, 'Phase 1 saved');
}

// ============================================================
// PHASE 2: PROFESSIONAL DETAILS
// ============================================================
function savePhase2(PDO $db, int $candidateId, array $data): void {
    $basic = ['gender','marital_status','category_id','expected_salary_min','expected_salary_max','biography'];
    $set = [];
    $vals = [];
    foreach ($basic as $field) {
        if (array_key_exists($field, $data)) {
            $set[] = "$field = ?";
            $vals[] = $data[$field] ?: null;
        }
    }

    if (!empty($set)) {
        $vals[] = $candidateId;
        $db->prepare("UPDATE candidate_profiles SET " . implode(', ', $set) . " WHERE id = ?")->execute($vals);
    }

    // Skills
    if (isset($data['skills']) && is_array($data['skills'])) {
        $db->prepare("DELETE FROM candidate_skills WHERE candidate_id = ?")->execute([$candidateId]);
        $sStmt = $db->prepare("
            INSERT INTO candidate_skills (candidate_id, skill_id, proficiency, years_experience)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($data['skills'] as $skill) {
            $sStmt->execute([
                $candidateId,
                (int)$skill['skill_id'],
                $skill['proficiency'] ?? 'intermediate',
                (int)($skill['years_experience'] ?? 0),
            ]);
        }
    }

    // Languages
    if (isset($data['languages']) && is_array($data['languages'])) {
        $db->prepare("DELETE FROM candidate_languages WHERE candidate_id = ?")->execute([$candidateId]);
        $lStmt = $db->prepare("
            INSERT INTO candidate_languages (candidate_id, language_id, proficiency) VALUES (?, ?, ?)
        ");
        foreach ($data['languages'] as $lang) {
            $lStmt->execute([$candidateId, (int)$lang['language_id'], $lang['proficiency'] ?? 'conversational']);
        }
    }

    recalculateCompleteness($db, $candidateId);
    respond(true, null, 'Phase 2 saved');
}

// ============================================================
// PHASE 3: EXPERIENCE & EDUCATION
// ============================================================
function savePhase3(PDO $db, int $candidateId, array $data): void {
    // Experiences
    if (isset($data['experiences']) && is_array($data['experiences'])) {
        $db->prepare("DELETE FROM candidate_experiences WHERE candidate_id = ?")->execute([$candidateId]);
        $eStmt = $db->prepare("
            INSERT INTO candidate_experiences
                (candidate_id, job_title, company_name, start_date, end_date, is_current, responsibilities, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($data['experiences'] as $i => $exp) {
            $eStmt->execute([
                $candidateId,
                $exp['job_title'],
                $exp['company_name'],
                $exp['start_date'],
                ($exp['is_current'] ?? false) ? null : ($exp['end_date'] ?? null),
                (int)($exp['is_current'] ?? 0),
                $exp['responsibilities'] ?? null,
                $i,
            ]);
        }
    }

    // Education
    if (isset($data['education']) && is_array($data['education'])) {
        $db->prepare("DELETE FROM candidate_education WHERE candidate_id = ?")->execute([$candidateId]);
        $edStmt = $db->prepare("
            INSERT INTO candidate_education
                (candidate_id, degree, institution, field_of_study, start_year, end_year, result, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($data['education'] as $i => $edu) {
            $edStmt->execute([
                $candidateId,
                $edu['degree'],
                $edu['institution'],
                $edu['field_of_study'] ?? null,
                $edu['start_year'] ?? null,
                $edu['end_year'] ?? null,
                $edu['result'] ?? null,
                $i,
            ]);
        }
    }

    // Map location
    if (isset($data['latitude'])) {
        $db->prepare("UPDATE candidate_profiles SET latitude=?, longitude=? WHERE id=?")
            ->execute([$data['latitude'], $data['longitude'], $candidateId]);
    }

    recalculateCompleteness($db, $candidateId);
    respond(true, null, 'Phase 3 saved');
}

// ============================================================
// PROFILE PICTURE UPLOAD
// ============================================================
function uploadPicture(PDO $db, int $candidateId): void {
    if (!isset($_FILES['picture'])) respondError('No file uploaded');
    $file = $_FILES['picture'];
    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error');
    if ($file['size'] > MAX_FILE_SIZE) respondError('File too large (max 5MB)');

    $mime = mime_content_type($file['tmp_name']);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed)) respondError('Invalid file type. JPG/PNG/WebP only.');

    $dir = UPLOAD_PATH . 'pictures/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'candidate_' . $candidateId . '_' . time() . '.' . strtolower($ext);
    $dest = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) respondError('Failed to save file');

    $url = UPLOAD_URL . 'pictures/' . $filename;
    $db->prepare("UPDATE candidate_profiles SET profile_picture = ? WHERE id = ?")->execute([$url, $candidateId]);

    respond(true, ['url' => $url], 'Picture updated');
}

// ============================================================
// JOB LISTINGS WITH MATCH SCORES
// ============================================================
function getJobs(PDO $db, int $candidateId): void {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $limit   = 12;
    $offset  = ($page - 1) * $limit;
    $search  = '%' . ($_GET['search'] ?? '') . '%';
    $catId   = (int)($_GET['category'] ?? 0);
    $divId   = (int)($_GET['division'] ?? 0);
    $type    = $_GET['type'] ?? '';

    $where = ["j.is_active = 1", "(j.deadline IS NULL OR j.deadline >= CURDATE())"];
    $params = [];

    if ($_GET['search'] ?? '') { $where[] = "j.title LIKE ?"; $params[] = $search; }
    if ($catId) { $where[] = "j.category_id = ?"; $params[] = $catId; }
    if ($divId) { $where[] = "j.division_id = ?"; $params[] = $divId; }
    if ($type)  { $where[] = "j.job_type = ?"; $params[] = $type; }

    $whereStr = "WHERE " . implode(' AND ', $where);

    $countStmt = $db->prepare("SELECT COUNT(*) FROM jobs j $whereStr");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $params[] = $limit;
    $params[] = $offset;
    $stmt = $db->prepare("SELECT * FROM v_jobs_full j $whereStr ORDER BY j.created_at DESC LIMIT ? OFFSET ?");
    $stmt->execute($params);
    $jobs = $stmt->fetchAll();

    // Attach match scores from cache if available
    $matcher = new SkillMatcher();
    foreach ($jobs as &$job) {
        $job['match_scores'] = $matcher->getOrComputeScore($candidateId, $job['id']);
        // Mark if saved
        $saved = $db->prepare("SELECT 1 FROM saved_jobs WHERE candidate_id=? AND job_id=?");
        $saved->execute([$candidateId, $job['id']]);
        $job['is_saved'] = (bool)$saved->fetchColumn();
        // Mark if applied
        $applied = $db->prepare("SELECT status FROM job_applications WHERE candidate_id=? AND job_id=?");
        $applied->execute([$candidateId, $job['id']]);
        $job['application_status'] = $applied->fetchColumn() ?: null;
    }

    respond(true, [
        'jobs'  => $jobs,
        'total' => $total,
        'page'  => $page,
        'pages' => ceil($total / $limit),
    ]);
}

function getRecommendations(PDO $db, int $candidateId): void {
    $type  = $_GET['type'] ?? 'best_match';
    $limit = min((int)($_GET['limit'] ?? 10), 20);
    $matcher = new SkillMatcher();
    $recs = $matcher->getRecommendations($candidateId, $limit, $type);
    respond(true, $recs);
}

function getMatchScore(PDO $db, int $candidateId, int $jobId): void {
    if (!$jobId) respondError('job_id required');
    $matcher = new SkillMatcher();
    $scores = $matcher->calculateScore($candidateId, $jobId);
    respond(true, $scores);
}

// ============================================================
// APPLICATIONS
// ============================================================
function applyJob(PDO $db, int $candidateId, array $data): void {
    $jobId = (int)($data['job_id'] ?? 0);
    if (!$jobId) respondError('job_id required');

    // Check completeness
    $stmt = $db->prepare("SELECT completeness_score FROM candidate_profiles WHERE id = ?");
    $stmt->execute([$candidateId]);
    $score = (int)$stmt->fetchColumn();
    if ($score < 50) respondError('Complete at least 50% of your profile before applying');

    // Check already applied
    $check = $db->prepare("SELECT id FROM job_applications WHERE job_id=? AND candidate_id=?");
    $check->execute([$jobId, $candidateId]);
    if ($check->fetch()) respondError('Already applied to this job');

    // Calculate match score
    $matcher = new SkillMatcher();
    $scores  = $matcher->calculateScore($candidateId, $jobId);

    $stmt = $db->prepare("
        INSERT INTO job_applications (job_id, candidate_id, cover_letter, match_score)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$jobId, $candidateId, $data['cover_letter'] ?? null, $scores['total']]);

    // Create notification
    createNotification($db, getCandidateUserId($db, $candidateId),
        'application_submitted', 'Application Submitted!',
        'Your application has been submitted successfully.');

    respond(true, ['match_score' => $scores['total']], 'Application submitted!', 201);
}

function withdrawApplication(PDO $db, int $candidateId, array $data): void {
    $appId = (int)($data['application_id'] ?? 0);
    $stmt = $db->prepare("
        DELETE FROM job_applications WHERE id=? AND candidate_id=? AND status='pending'
    ");
    $stmt->execute([$appId, $candidateId]);
    if ($stmt->rowCount() === 0) respondError('Cannot withdraw this application');
    respond(true, null, 'Application withdrawn');
}

function getApplications(PDO $db, int $candidateId): void {
    $status = $_GET['status'] ?? '';
    $where  = "WHERE ja.candidate_id = ?";
    $params = [$candidateId];
    if ($status) { $where .= " AND ja.status = ?"; $params[] = $status; }

    $stmt = $db->prepare("
        SELECT ja.id, ja.status, ja.applied_at, ja.match_score, ja.cover_letter,
               j.title, j.job_type, j.salary_min, j.salary_max,
               ep.company_name, ep.logo
        FROM job_applications ja
        JOIN jobs j ON j.id = ja.job_id
        JOIN employer_profiles ep ON ep.id = j.employer_id
        $where
        ORDER BY ja.applied_at DESC
    ");
    $stmt->execute($params);
    respond(true, $stmt->fetchAll());
}

// ============================================================
// SAVED JOBS
// ============================================================
function saveJob(PDO $db, int $candidateId, array $data): void {
    $jobId = (int)($data['job_id'] ?? 0);
    if (!$jobId) respondError('job_id required');
    $db->prepare("INSERT IGNORE INTO saved_jobs (candidate_id, job_id) VALUES (?,?)")->execute([$candidateId, $jobId]);
    respond(true, null, 'Job saved');
}

function unsaveJob(PDO $db, int $candidateId, array $data): void {
    $jobId = (int)($data['job_id'] ?? $_GET['job_id'] ?? 0);
    $db->prepare("DELETE FROM saved_jobs WHERE candidate_id=? AND job_id=?")->execute([$candidateId, $jobId]);
    respond(true, null, 'Job removed from saved');
}

function getSavedJobs(PDO $db, int $candidateId): void {
    $stmt = $db->prepare("
        SELECT sj.saved_at, j.id, j.title, j.job_type, j.salary_min, j.salary_max, j.deadline,
               ep.company_name, ep.logo,
               d.name AS division_name, jc.name AS category_name
        FROM saved_jobs sj
        JOIN jobs j ON j.id = sj.job_id
        JOIN employer_profiles ep ON ep.id = j.employer_id
        LEFT JOIN divisions d ON d.id = j.division_id
        LEFT JOIN job_categories jc ON jc.id = j.category_id
        WHERE sj.candidate_id = ?
        ORDER BY sj.saved_at DESC
    ");
    $stmt->execute([$candidateId]);
    respond(true, $stmt->fetchAll());
}

// ============================================================
// JOB ALERTS
// ============================================================
function getAlerts(PDO $db, int $candidateId): void {
    $stmt = $db->prepare("
        SELECT ja.*, jc.name AS category_name, d.name AS division_name
        FROM job_alerts ja
        LEFT JOIN job_categories jc ON jc.id = ja.category_id
        LEFT JOIN divisions d ON d.id = ja.division_id
        WHERE ja.candidate_id = ?
        ORDER BY ja.created_at DESC
    ");
    $stmt->execute([$candidateId]);
    respond(true, $stmt->fetchAll());
}

function createAlert(PDO $db, int $candidateId, array $data): void {
    $stmt = $db->prepare("
        INSERT INTO job_alerts (candidate_id, keyword, category_id, division_id, salary_min, job_type, frequency)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $candidateId,
        $data['keyword'] ?? null,
        $data['category_id'] ?? null,
        $data['division_id'] ?? null,
        $data['salary_min'] ?? null,
        $data['job_type'] ?? null,
        $data['frequency'] ?? 'daily',
    ]);
    respond(true, ['id' => $db->lastInsertId()], 'Alert created', 201);
}

function deleteAlert(PDO $db, int $candidateId, array $data): void {
    $id = (int)($data['alert_id'] ?? $_GET['alert_id'] ?? 0);
    $db->prepare("DELETE FROM job_alerts WHERE id=? AND candidate_id=?")->execute([$id, $candidateId]);
    respond(true, null, 'Alert deleted');
}

// ============================================================
// UTILITIES
// ============================================================
function searchSkills(PDO $db, string $q): void {
    $stmt = $db->prepare("SELECT id, name FROM skills WHERE name LIKE ? AND is_active=1 LIMIT 15");
    $stmt->execute(['%' . $q . '%']);
    respond(true, $stmt->fetchAll());
}

function getDivisions(PDO $db): void {
    respond(true, $db->query("SELECT * FROM divisions ORDER BY name")->fetchAll());
}

function getDistricts(PDO $db, int $divisionId): void {
    $stmt = $db->prepare("SELECT * FROM districts WHERE division_id=? ORDER BY name");
    $stmt->execute([$divisionId]);
    respond(true, $stmt->fetchAll());
}

function getCategories(PDO $db): void {
    respond(true, $db->query("SELECT * FROM job_categories WHERE is_active=1 ORDER BY name")->fetchAll());
}

function getNotifications(PDO $db, int $userId): void {
    $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
    $stmt->execute([$userId]);
    $notifs = $stmt->fetchAll();
    $unread = array_filter($notifs, fn($n) => !$n['is_read']);
    respond(true, ['notifications' => $notifs, 'unread_count' => count($unread)]);
}

function markNotifRead(PDO $db, int $userId, array $data): void {
    if ($data['all'] ?? false) {
        $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$userId]);
    } else {
        $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")
            ->execute([(int)$data['id'], $userId]);
    }
    respond(true, null, 'Marked as read');
}

function changePassword(PDO $db, int $userId, array $data): void {
    $current = $data['current_password'] ?? '';
    $new     = $data['new_password'] ?? '';
    if (strlen($new) < 8) respondError('New password must be at least 8 characters');

    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();

    if (!Auth::verifyPassword($current, $hash)) respondError('Current password is incorrect');

    $newHash = Auth::hashPassword($new);
    $db->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$newHash, $userId]);
    respond(true, null, 'Password updated successfully');
}

function createNotification(PDO $db, int $userId, string $type, string $title, string $msg): void {
    $db->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?,?,?,?)")
        ->execute([$userId, $type, $title, $msg]);
}

function getCandidateUserId(PDO $db, int $candidateId): int {
    $stmt = $db->prepare("SELECT user_id FROM candidate_profiles WHERE id=?");
    $stmt->execute([$candidateId]);
    return (int)$stmt->fetchColumn();
}

function recalculateCompleteness(PDO $db, int $candidateId): void {
    $stmt = $db->prepare("SELECT * FROM candidate_profiles WHERE id=?");
    $stmt->execute([$candidateId]);
    $p = $stmt->fetch();

    $score = 0;
    // Phase 1 (35%)
    if ($p['full_name'])             $score += 5;
    if ($p['profile_picture'])       $score += 5;
    if ($p['date_of_birth'])         $score += 5;
    if ($p['phone'])                 $score += 5;
    if ($p['address_full'])          $score += 5;
    if ($p['preferred_division_id']) $score += 5;
    if ($p['preferred_district_id']) $score += 5;

    // Phase 2 (35%)
    if ($p['gender'])              $score += 5;
    if ($p['category_id'])         $score += 5;
    if ($p['expected_salary_min']) $score += 5;
    if ($p['biography'])           $score += 10;

    $skillCount = $db->prepare("SELECT COUNT(*) FROM candidate_skills WHERE candidate_id=?");
    $skillCount->execute([$candidateId]);
    if ($skillCount->fetchColumn() >= 3) $score += 10;

    // Phase 3 (30%)
    $expCount = $db->prepare("SELECT COUNT(*) FROM candidate_experiences WHERE candidate_id=?");
    $expCount->execute([$candidateId]);
    if ($expCount->fetchColumn() >= 1) $score += 15;

    $eduCount = $db->prepare("SELECT COUNT(*) FROM candidate_education WHERE candidate_id=?");
    $eduCount->execute([$candidateId]);
    if ($eduCount->fetchColumn() >= 1) $score += 15;

    $db->prepare("UPDATE candidate_profiles SET completeness_score=?, profile_phase_completed=? WHERE id=?")
        ->execute([
            $score,
            $score >= 70 ? 3 : ($score >= 35 ? 2 : ($score >= 5 ? 1 : 0)),
            $candidateId
        ]);
}

// ============================================================
// Allow SkillMatcher to call getOrComputeScore publicly
// ============================================================
class SkillMatcher {
    private PDO $db;
    public function __construct() { $this->db = db(); }

    public function getOrComputeScore(int $candidateId, int $jobId): array {
        $stmt = $this->db->prepare("
            SELECT skill_score, experience_score, location_score, salary_score, total_score
            FROM skill_match_cache
            WHERE candidate_id=? AND job_id=?
              AND computed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute([$candidateId, $jobId]);
        $cached = $stmt->fetch();
        if ($cached) {
            return [
                'total'      => $cached['total_score'],
                'skill'      => $cached['skill_score'],
                'experience' => $cached['experience_score'],
                'location'   => $cached['location_score'],
                'salary'     => $cached['salary_score'],
            ];
        }
        return $this->calculateScore($candidateId, $jobId);
    }

    public function calculateScore(int $candidateId, int $jobId): array {
        require_once __DIR__ . '/../helpers/SkillMatcher.php';
        $m = new \SkillMatcher();
        return $m->calculateScore($candidateId, $jobId);
    }

    public function getRecommendations(int $candidateId, int $limit = 10, string $type = 'best_match'): array {
        require_once __DIR__ . '/../helpers/SkillMatcher.php';
        $m = new \SkillMatcher();
        return $m->getRecommendations($candidateId, $limit, $type);
    }
}