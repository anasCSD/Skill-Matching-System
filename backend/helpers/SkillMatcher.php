<?php
// backend/helpers/SkillMatcher.php

class SkillMatcher {

    private PDO $db;

    public function __construct() {
        $this->db = db();
    }

    /**
     * Calculate match score between a candidate and a job.
     * Weights: Skills 60%, Experience 20%, Location 10%, Salary 10%
     *
     * @return array ['total'=>float, 'skill'=>float, 'experience'=>float, 'location'=>float, 'salary'=>float]
     */
    public function calculateScore(int $candidateId, int $jobId): array {

        $skillScore      = $this->scoreSkills($candidateId, $jobId);
        $experienceScore = $this->scoreExperience($candidateId, $jobId);
        $locationScore   = $this->scoreLocation($candidateId, $jobId);
        $salaryScore     = $this->scoreSalary($candidateId, $jobId);

        $total = round(
            ($skillScore * SKILL_WEIGHT) +
            ($experienceScore * EXPERIENCE_WEIGHT) +
            ($locationScore * LOCATION_WEIGHT) +
            ($salaryScore * SALARY_WEIGHT),
            2
        );

        $scores = [
            'total'      => $total,
            'skill'      => round($skillScore, 2),
            'experience' => round($experienceScore, 2),
            'location'   => round($locationScore, 2),
            'salary'     => round($salaryScore, 2),
        ];

        // Cache result
        $this->cacheScore($candidateId, $jobId, $scores);

        return $scores;
    }

    /**
     * Get top N job recommendations for a candidate
     */
    public function getRecommendations(int $candidateId, int $limit = 10, string $type = 'best_match'): array {
        // Get all active jobs
        $stmt = $this->db->prepare("
            SELECT j.id FROM jobs j
            WHERE j.is_active = 1
              AND (j.deadline IS NULL OR j.deadline >= CURDATE())
              AND j.id NOT IN (
                  SELECT job_id FROM job_applications WHERE candidate_id = ?
              )
            ORDER BY j.created_at DESC
            LIMIT 100
        ");
        $stmt->execute([$candidateId]);
        $jobIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $results = [];
        foreach ($jobIds as $jobId) {
            $scores = $this->getOrComputeScore($candidateId, $jobId);
            $results[] = ['job_id' => $jobId, 'scores' => $scores];
        }

        // Sort based on type
        usort($results, function($a, $b) use ($type) {
            return $b['scores']['total'] <=> $a['scores']['total'];
        });

        $results = array_slice($results, 0, $limit);

        // Enrich with job data
        $enriched = [];
        foreach ($results as $r) {
            $job = $this->getJobDetails($r['job_id']);
            if ($job) {
                $job['match_scores'] = $r['scores'];
                $enriched[] = $job;
            }
        }

        return $enriched;
    }

    private function getOrComputeScore(int $candidateId, int $jobId): array {
        $stmt = $this->db->prepare("
            SELECT skill_score, experience_score, location_score, salary_score, total_score
            FROM skill_match_cache
            WHERE candidate_id = ? AND job_id = ?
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

    private function scoreSkills(int $candidateId, int $jobId): float {
        // Get required job skills with weights
        $stmt = $this->db->prepare("
            SELECT js.skill_id, js.weight FROM job_skills js WHERE js.job_id = ?
        ");
        $stmt->execute([$jobId]);
        $jobSkills = $stmt->fetchAll();

        if (empty($jobSkills)) return 50.0; // neutral if no skills specified

        // Get candidate skills
        $stmt2 = $this->db->prepare("
            SELECT skill_id, proficiency FROM candidate_skills WHERE candidate_id = ?
        ");
        $stmt2->execute([$candidateId]);
        $candidateSkills = array_column($stmt2->fetchAll(), 'proficiency', 'skill_id');

        $proficiencyMultiplier = [
            'beginner'     => 0.6,
            'intermediate' => 0.8,
            'advanced'     => 0.95,
            'expert'       => 1.0,
        ];

        $totalWeight  = 0;
        $matchedScore = 0;

        foreach ($jobSkills as $js) {
            $w = $js['weight']; // 1, 2, or 3
            $totalWeight += $w;
            if (isset($candidateSkills[$js['skill_id']])) {
                $mult = $proficiencyMultiplier[$candidateSkills[$js['skill_id']]] ?? 0.8;
                $matchedScore += $w * $mult;
            }
        }

        return ($totalWeight > 0) ? ($matchedScore / $totalWeight) * 100 : 0;
    }

    private function scoreExperience(int $candidateId, int $jobId): float {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(
                DATEDIFF(COALESCE(end_date, CURDATE()), start_date) / 365
            ), 0) AS years
            FROM candidate_experiences WHERE candidate_id = ?
        ");
        $stmt->execute([$candidateId]);
        $expYears = (float)$stmt->fetchColumn();

        $stmt2 = $this->db->prepare("SELECT experience_level FROM jobs WHERE id = ?");
        $stmt2->execute([$jobId]);
        $level = $stmt2->fetchColumn();

        $required = match($level) {
            'entry'     => 0,
            'mid'       => 2,
            'senior'    => 5,
            'lead'      => 7,
            'executive' => 10,
            default     => 0,
        };

        if ($required === 0) return 100.0;
        if ($expYears >= $required) return 100.0;
        return min(($expYears / $required) * 100, 100);
    }

    private function scoreLocation(int $candidateId, int $jobId): float {
        $stmt = $this->db->prepare("
            SELECT preferred_division_id FROM candidate_profiles WHERE id = ?
        ");
        $stmt->execute([$candidateId]);
        $candDiv = $stmt->fetchColumn();

        $stmt2 = $this->db->prepare("SELECT division_id, job_type FROM jobs WHERE id = ?");
        $stmt2->execute([$jobId]);
        $job = $stmt2->fetch();

        if (!$job) return 0.0;
        if ($job['job_type'] === 'remote' || $job['division_id'] === null) return 100.0;
        if ($candDiv && $job['division_id'] == $candDiv) return 100.0;

        return 0.0;
    }

    private function scoreSalary(int $candidateId, int $jobId): float {
        $stmt = $this->db->prepare("
            SELECT expected_salary_min, expected_salary_max
            FROM candidate_profiles WHERE id = ?
        ");
        $stmt->execute([$candidateId]);
        $cand = $stmt->fetch();

        $stmt2 = $this->db->prepare("SELECT salary_min, salary_max FROM jobs WHERE id = ?");
        $stmt2->execute([$jobId]);
        $job = $stmt2->fetch();

        if (!$cand['expected_salary_min'] || !$job['salary_min']) return 50.0;

        // Check overlap
        $candMin = $cand['expected_salary_min'];
        $candMax = $cand['expected_salary_max'] ?: $cand['expected_salary_min'] * 1.3;
        $jobMin  = $job['salary_min'];
        $jobMax  = $job['salary_max'] ?: $job['salary_min'] * 1.3;

        // Perfect overlap
        if ($candMin <= $jobMax && $candMax >= $jobMin) return 100.0;

        // Close (within 15%)
        $gap = min(abs($candMin - $jobMax), abs($candMax - $jobMin));
        $ref = max($jobMin, $candMin);
        if ($ref > 0 && ($gap / $ref) <= 0.15) return 60.0;

        return 0.0;
    }

    private function cacheScore(int $candidateId, int $jobId, array $scores): void {
        $stmt = $this->db->prepare("
            INSERT INTO skill_match_cache
                (candidate_id, job_id, skill_score, experience_score, location_score, salary_score, total_score)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                skill_score = VALUES(skill_score),
                experience_score = VALUES(experience_score),
                location_score = VALUES(location_score),
                salary_score = VALUES(salary_score),
                total_score = VALUES(total_score),
                computed_at = NOW()
        ");
        $stmt->execute([
            $candidateId, $jobId,
            $scores['skill'], $scores['experience'], $scores['location'], $scores['salary'], $scores['total']
        ]);
    }

    private function getJobDetails(int $jobId): ?array {
        $stmt = $this->db->prepare("SELECT * FROM v_jobs_full WHERE id = ?");
        $stmt->execute([$jobId]);
        return $stmt->fetch() ?: null;
    }
}