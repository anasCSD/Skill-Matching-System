-- ============================================================
-- SKILL MATCHING JOB PORTAL - DATABASE SCHEMA
-- ============================================================

CREATE DATABASE IF NOT EXISTS skill_job_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE skill_job_portal;

-- ============================================================
-- USERS TABLE (base for all roles)
-- ============================================================
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(180) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('candidate','employer','institute','admin') NOT NULL DEFAULT 'candidate',
    is_verified TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    email_verified_at TIMESTAMP NULL,
    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role),
    INDEX idx_email (email)
) ENGINE=InnoDB;

-- ============================================================
-- DIVISIONS & DISTRICTS (Bangladesh)
-- ============================================================
CREATE TABLE divisions (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    bn_name VARCHAR(80)
) ENGINE=InnoDB;

CREATE TABLE districts (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    division_id TINYINT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    bn_name VARCHAR(100),
    FOREIGN KEY (division_id) REFERENCES divisions(id)
) ENGINE=InnoDB;

-- ============================================================
-- JOB CATEGORIES
-- ============================================================
CREATE TABLE job_categories (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(130) NOT NULL UNIQUE,
    icon VARCHAR(60),
    is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

-- ============================================================
-- SKILLS MASTER TABLE
-- ============================================================
CREATE TABLE skills (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    category_id SMALLINT UNSIGNED,
    is_active TINYINT(1) DEFAULT 1,
    INDEX idx_name (name),
    FOREIGN KEY (category_id) REFERENCES job_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- CANDIDATE PROFILES
-- ============================================================
CREATE TABLE candidate_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,

    -- Phase 1: Basic Info
    full_name VARCHAR(120) NOT NULL,
    profile_picture VARCHAR(255),
    date_of_birth DATE,
    phone VARCHAR(20),
    address_full TEXT,
    latitude DECIMAL(10,8),
    longitude DECIMAL(11,8),
    preferred_division_id TINYINT UNSIGNED,
    preferred_district_id SMALLINT UNSIGNED,

    -- Phase 2: Professional
    gender ENUM('male','female','other','prefer_not_to_say'),
    marital_status ENUM('single','married','divorced','widowed'),
    category_id SMALLINT UNSIGNED,
    expected_salary_min INT UNSIGNED,
    expected_salary_max INT UNSIGNED,
    biography TEXT,

    -- Profile completeness (0-100)
    completeness_score TINYINT UNSIGNED DEFAULT 0,
    profile_phase_completed TINYINT UNSIGNED DEFAULT 0,

    -- Resume
    resume_file VARCHAR(255),

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (preferred_division_id) REFERENCES divisions(id) ON DELETE SET NULL,
    FOREIGN KEY (preferred_district_id) REFERENCES districts(id) ON DELETE SET NULL,
    FOREIGN KEY (category_id) REFERENCES job_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- CANDIDATE SKILLS (many-to-many)
-- ============================================================
CREATE TABLE candidate_skills (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    candidate_id INT UNSIGNED NOT NULL,
    skill_id SMALLINT UNSIGNED NOT NULL,
    proficiency ENUM('beginner','intermediate','advanced','expert') DEFAULT 'intermediate',
    years_experience TINYINT UNSIGNED DEFAULT 0,
    UNIQUE KEY uq_candidate_skill (candidate_id, skill_id),
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (skill_id) REFERENCES skills(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- CANDIDATE LANGUAGES
-- ============================================================
CREATE TABLE languages (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE candidate_languages (
    candidate_id INT UNSIGNED NOT NULL,
    language_id TINYINT UNSIGNED NOT NULL,
    proficiency ENUM('basic','conversational','fluent','native') DEFAULT 'conversational',
    PRIMARY KEY (candidate_id, language_id),
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id)
) ENGINE=InnoDB;

-- ============================================================
-- CANDIDATE EXPERIENCE
-- ============================================================
CREATE TABLE candidate_experiences (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    candidate_id INT UNSIGNED NOT NULL,
    job_title VARCHAR(120) NOT NULL,
    company_name VARCHAR(150) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE,
    is_current TINYINT(1) DEFAULT 0,
    responsibilities TEXT,
    sort_order TINYINT UNSIGNED DEFAULT 0,
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- CANDIDATE EDUCATION
-- ============================================================
CREATE TABLE candidate_education (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    candidate_id INT UNSIGNED NOT NULL,
    degree VARCHAR(120) NOT NULL,
    institution VARCHAR(200) NOT NULL,
    field_of_study VARCHAR(120),
    start_year YEAR,
    end_year YEAR,
    result VARCHAR(60),
    sort_order TINYINT UNSIGNED DEFAULT 0,
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- EMPLOYERS
-- ============================================================
CREATE TABLE employer_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    company_name VARCHAR(200) NOT NULL,
    logo VARCHAR(255),
    industry VARCHAR(120),
    company_size ENUM('1-10','11-50','51-200','201-500','500+'),
    website VARCHAR(255),
    description TEXT,
    address TEXT,
    division_id TINYINT UNSIGNED,
    district_id SMALLINT UNSIGNED,
    is_verified TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- JOBS
-- ============================================================
CREATE TABLE jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_id INT UNSIGNED NOT NULL,
    category_id SMALLINT UNSIGNED,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL UNIQUE,
    description TEXT NOT NULL,
    requirements TEXT,
    job_type ENUM('full_time','part_time','contract','internship','remote') DEFAULT 'full_time',
    experience_level ENUM('entry','mid','senior','lead','executive') DEFAULT 'entry',
    salary_min INT UNSIGNED,
    salary_max INT UNSIGNED,
    division_id TINYINT UNSIGNED,
    district_id SMALLINT UNSIGNED,
    deadline DATE,
    is_active TINYINT(1) DEFAULT 1,
    views INT UNSIGNED DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (employer_id) REFERENCES employer_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES job_categories(id) ON DELETE SET NULL,
    INDEX idx_active_deadline (is_active, deadline),
    INDEX idx_category (category_id)
) ENGINE=InnoDB;

-- ============================================================
-- JOB REQUIRED SKILLS
-- ============================================================
CREATE TABLE job_skills (
    job_id INT UNSIGNED NOT NULL,
    skill_id SMALLINT UNSIGNED NOT NULL,
    weight TINYINT UNSIGNED DEFAULT 1 COMMENT '1=nice to have, 2=important, 3=must have',
    PRIMARY KEY (job_id, skill_id),
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
    FOREIGN KEY (skill_id) REFERENCES skills(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- JOB APPLICATIONS
-- ============================================================
CREATE TABLE job_applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    cover_letter TEXT,
    resume_snapshot VARCHAR(255),
    match_score DECIMAL(5,2) DEFAULT 0.00 COMMENT 'Skill matching score 0-100',
    status ENUM('pending','viewed','shortlisted','interview','rejected','hired') DEFAULT 'pending',
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_application (job_id, candidate_id),
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    INDEX idx_candidate_status (candidate_id, status)
) ENGINE=InnoDB;

-- ============================================================
-- SAVED / FAVORITE JOBS
-- ============================================================
CREATE TABLE saved_jobs (
    candidate_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (candidate_id, job_id),
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- JOB ALERTS (candidate preferences)
-- ============================================================
CREATE TABLE job_alerts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    candidate_id INT UNSIGNED NOT NULL,
    keyword VARCHAR(150),
    category_id SMALLINT UNSIGNED,
    division_id TINYINT UNSIGNED,
    salary_min INT UNSIGNED,
    job_type ENUM('full_time','part_time','contract','internship','remote'),
    frequency ENUM('instant','daily','weekly') DEFAULT 'daily',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- RECENTLY VIEWED JOBS
-- ============================================================
CREATE TABLE job_views (
    candidate_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    view_count INT UNSIGNED DEFAULT 1,
    PRIMARY KEY (candidate_id, job_id),
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- NOTIFICATIONS
-- ============================================================
CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(60) NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT,
    data JSON,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read (user_id, is_read)
) ENGINE=InnoDB;

-- ============================================================
-- NOTIFICATION PREFERENCES
-- ============================================================
CREATE TABLE notification_preferences (
    candidate_id INT UNSIGNED PRIMARY KEY,
    email_job_alerts TINYINT(1) DEFAULT 1,
    email_application_update TINYINT(1) DEFAULT 1,
    email_new_messages TINYINT(1) DEFAULT 1,
    push_job_alerts TINYINT(1) DEFAULT 1,
    push_application_update TINYINT(1) DEFAULT 1,
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- SKILL MATCH SCORES CACHE (pre-computed for performance)
-- ============================================================
CREATE TABLE skill_match_cache (
    candidate_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    skill_score DECIMAL(5,2) DEFAULT 0,
    experience_score DECIMAL(5,2) DEFAULT 0,
    location_score DECIMAL(5,2) DEFAULT 0,
    salary_score DECIMAL(5,2) DEFAULT 0,
    total_score DECIMAL(5,2) DEFAULT 0,
    computed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (candidate_id, job_id),
    FOREIGN KEY (candidate_id) REFERENCES candidate_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
    INDEX idx_total_score (total_score DESC)
) ENGINE=InnoDB;

-- ============================================================
-- SEED DATA - DIVISIONS (Bangladesh)
-- ============================================================
INSERT INTO divisions (name, bn_name) VALUES
('Dhaka','ঢাকা'),('Chittagong','চট্টগ্রাম'),('Rajshahi','রাজশাহী'),
('Khulna','খুলনা'),('Barisal','বরিশাল'),('Sylhet','সিলেট'),
('Rangpur','রংপুর'),('Mymensingh','ময়মনসিংহ');

-- ============================================================
-- SEED DATA - DISTRICTS (sample)
-- ============================================================
INSERT INTO districts (division_id, name) VALUES
(1,'Dhaka'),(1,'Gazipur'),(1,'Narayanganj'),(1,'Manikganj'),(1,'Munshiganj'),
(1,'Narsingdi'),(1,'Tangail'),(1,'Kishoreganj'),(1,'Faridpur'),(1,'Gopalganj'),
(2,'Chittagong'),(2,'Cox\'s Bazar'),(2,'Comilla'),(2,'Feni'),(2,'Noakhali'),
(3,'Rajshahi'),(3,'Bogra'),(3,'Pabna'),(3,'Sirajganj'),(3,'Natore'),
(4,'Khulna'),(4,'Jessore'),(4,'Satkhira'),(4,'Bagerhat'),(4,'Kushtia'),
(5,'Barisal'),(5,'Patuakhali'),(5,'Bhola'),(5,'Pirojpur'),
(6,'Sylhet'),(6,'Moulvibazar'),(6,'Habiganj'),(6,'Sunamganj'),
(7,'Rangpur'),(7,'Dinajpur'),(7,'Kurigram'),(7,'Gaibandha'),
(8,'Mymensingh'),(8,'Netrokona'),(8,'Jamalpur'),(8,'Sherpur');

-- ============================================================
-- SEED DATA - JOB CATEGORIES
-- ============================================================
INSERT INTO job_categories (name, slug, icon) VALUES
('Information Technology','information-technology','💻'),
('Marketing & Sales','marketing-sales','📈'),
('Finance & Accounting','finance-accounting','💰'),
('Healthcare','healthcare','🏥'),
('Education & Training','education-training','📚'),
('Engineering','engineering','⚙️'),
('Design & Creative','design-creative','🎨'),
('Customer Service','customer-service','🎧'),
('Human Resources','human-resources','👥'),
('Logistics & Supply Chain','logistics-supply-chain','🚚'),
('Legal','legal','⚖️'),
('Construction','construction','🏗️'),
('Hospitality & Tourism','hospitality-tourism','🏨'),
('Media & Journalism','media-journalism','📰'),
('NGO / Development','ngo-development','🌍');

-- ============================================================
-- SEED DATA - SKILLS
-- ============================================================
INSERT INTO skills (name, category_id) VALUES
-- IT
('PHP',1),('Laravel',1),('JavaScript',1),('React',1),('Vue.js',1),
('Python',1),('Django',1),('Node.js',1),('MySQL',1),('PostgreSQL',1),
('MongoDB',1),('Redis',1),('Docker',1),('Kubernetes',1),('AWS',1),
('Git',1),('REST API',1),('GraphQL',1),('TypeScript',1),('Flutter',1),
('Android Development',1),('iOS Development',1),('Machine Learning',1),
('Data Science',1),('Cybersecurity',1),('Linux',1),('WordPress',1),
-- Marketing
('SEO',2),('Google Ads',2),('Social Media Marketing',2),('Content Marketing',2),
('Email Marketing',2),('Market Research',2),('Brand Management',2),
-- Finance
('Accounting',3),('Tally',3),('QuickBooks',3),('Financial Analysis',3),
('Auditing',3),('Tax Management',3),('MS Excel Advanced',3),
-- Design
('Photoshop',7),('Illustrator',7),('Figma',7),('UI/UX Design',7),
('After Effects',7),('Video Editing',7),('3D Modeling',7),
-- General
('Microsoft Office',NULL),('Communication',NULL),('Leadership',NULL),
('Project Management',NULL),('Data Analysis',NULL),('Problem Solving',NULL),
('Team Management',NULL),('Customer Service',8),('Sales',2);

-- ============================================================
-- SEED DATA - LANGUAGES
-- ============================================================
INSERT INTO languages (name) VALUES
('Bengali'),('English'),('Arabic'),('Hindi'),('Urdu'),
('French'),('Spanish'),('Chinese (Mandarin)'),('Japanese'),('Korean');

-- ============================================================
-- USEFUL VIEWS
-- ============================================================

-- Full candidate info view
CREATE OR REPLACE VIEW v_candidate_full AS
SELECT
    cp.*,
    u.email,
    u.is_active,
    u.created_at AS registered_at,
    d.name AS preferred_division,
    dt.name AS preferred_district,
    jc.name AS occupation_category,
    (SELECT COUNT(*) FROM job_applications ja WHERE ja.candidate_id = cp.id) AS total_applications,
    (SELECT COUNT(*) FROM saved_jobs sj WHERE sj.candidate_id = cp.id) AS total_saved,
    (SELECT COUNT(*) FROM job_alerts jal WHERE jal.candidate_id = cp.id AND jal.is_active=1) AS active_alerts
FROM candidate_profiles cp
JOIN users u ON u.id = cp.user_id
LEFT JOIN divisions d ON d.id = cp.preferred_division_id
LEFT JOIN districts dt ON dt.id = cp.preferred_district_id
LEFT JOIN job_categories jc ON jc.id = cp.category_id;

-- Job with employer and match info
CREATE OR REPLACE VIEW v_jobs_full AS
SELECT
    j.*,
    ep.company_name,
    ep.logo AS company_logo,
    ep.is_verified AS employer_verified,
    d.name AS division_name,
    dt.name AS district_name,
    jc.name AS category_name,
    jc.icon AS category_icon,
    (SELECT COUNT(*) FROM job_applications ja WHERE ja.job_id = j.id) AS application_count
FROM jobs j
JOIN employer_profiles ep ON ep.id = j.employer_id
LEFT JOIN divisions d ON d.id = j.division_id
LEFT JOIN districts dt ON dt.id = j.district_id
LEFT JOIN job_categories jc ON jc.id = j.category_id;

-- ============================================================
-- STORED PROCEDURE: Calculate Match Score
-- ============================================================
DELIMITER $$

CREATE PROCEDURE sp_calculate_match_score(
    IN p_candidate_id INT UNSIGNED,
    IN p_job_id INT UNSIGNED,
    OUT p_total_score DECIMAL(5,2)
)
BEGIN
    DECLARE v_skill_score DECIMAL(5,2) DEFAULT 0;
    DECLARE v_exp_score DECIMAL(5,2) DEFAULT 0;
    DECLARE v_loc_score DECIMAL(5,2) DEFAULT 0;
    DECLARE v_sal_score DECIMAL(5,2) DEFAULT 0;
    DECLARE v_candidate_skills INT DEFAULT 0;
    DECLARE v_matched_skills INT DEFAULT 0;
    DECLARE v_total_job_skills INT DEFAULT 0;
    DECLARE v_candidate_exp_years INT DEFAULT 0;
    DECLARE v_required_exp VARCHAR(20) DEFAULT 'entry';
    DECLARE v_cand_div INT DEFAULT NULL;
    DECLARE v_job_div INT DEFAULT NULL;
    DECLARE v_cand_sal_min INT DEFAULT 0;
    DECLARE v_cand_sal_max INT DEFAULT 0;
    DECLARE v_job_sal_min INT DEFAULT 0;
    DECLARE v_job_sal_max INT DEFAULT 0;

    -- 1. SKILL SCORE (60 points max)
    SELECT COUNT(*) INTO v_total_job_skills FROM job_skills WHERE job_id = p_job_id;

    IF v_total_job_skills > 0 THEN
        SELECT COUNT(*) INTO v_matched_skills
        FROM job_skills js
        JOIN candidate_skills cs ON cs.skill_id = js.skill_id
        WHERE js.job_id = p_job_id AND cs.candidate_id = p_candidate_id;

        SET v_skill_score = (v_matched_skills / v_total_job_skills) * 60;
    ELSE
        SET v_skill_score = 30; -- neutral if no skills specified
    END IF;

    -- 2. EXPERIENCE SCORE (20 points max)
    SELECT COALESCE(SUM(
        DATEDIFF(COALESCE(end_date, CURDATE()), start_date) / 365
    ), 0) INTO v_candidate_exp_years
    FROM candidate_experiences WHERE candidate_id = p_candidate_id;

    SELECT experience_level INTO v_required_exp FROM jobs WHERE id = p_job_id;

    SET v_exp_score = CASE
        WHEN v_required_exp = 'entry'     AND v_candidate_exp_years >= 0  THEN 20
        WHEN v_required_exp = 'mid'       AND v_candidate_exp_years >= 2  THEN 20
        WHEN v_required_exp = 'senior'    AND v_candidate_exp_years >= 5  THEN 20
        WHEN v_required_exp = 'lead'      AND v_candidate_exp_years >= 7  THEN 20
        WHEN v_required_exp = 'executive' AND v_candidate_exp_years >= 10 THEN 20
        ELSE LEAST((v_candidate_exp_years / 5) * 20, 20)
    END;

    -- 3. LOCATION SCORE (10 points max)
    SELECT preferred_division_id INTO v_cand_div FROM candidate_profiles WHERE id = p_candidate_id;
    SELECT division_id INTO v_job_div FROM jobs WHERE id = p_job_id;

    IF v_cand_div IS NOT NULL AND v_job_div IS NOT NULL AND v_cand_div = v_job_div THEN
        SET v_loc_score = 10;
    ELSEIF v_job_div IS NULL THEN
        SET v_loc_score = 10; -- remote/any location
    ELSE
        SET v_loc_score = 0;
    END IF;

    -- 4. SALARY SCORE (10 points max)
    SELECT expected_salary_min, expected_salary_max INTO v_cand_sal_min, v_cand_sal_max
    FROM candidate_profiles WHERE id = p_candidate_id;

    SELECT salary_min, salary_max INTO v_job_sal_min, v_job_sal_max
    FROM jobs WHERE id = p_job_id;

    IF v_job_sal_min IS NULL OR v_cand_sal_max IS NULL THEN
        SET v_sal_score = 5;
    ELSEIF v_cand_sal_min <= v_job_sal_max AND v_cand_sal_max >= v_job_sal_min THEN
        SET v_sal_score = 10;
    ELSEIF ABS(v_cand_sal_min - v_job_sal_max) <= 5000 THEN
        SET v_sal_score = 5;
    ELSE
        SET v_sal_score = 0;
    END IF;

    SET p_total_score = v_skill_score + v_exp_score + v_loc_score + v_sal_score;

    -- Cache the result
    INSERT INTO skill_match_cache
        (candidate_id, job_id, skill_score, experience_score, location_score, salary_score, total_score)
    VALUES
        (p_candidate_id, p_job_id, v_skill_score, v_exp_score, v_loc_score, v_sal_score, p_total_score)
    ON DUPLICATE KEY UPDATE
        skill_score = v_skill_score,
        experience_score = v_exp_score,
        location_score = v_loc_score,
        salary_score = v_sal_score,
        total_score = p_total_score,
        computed_at = NOW();
END$$

DELIMITER ;