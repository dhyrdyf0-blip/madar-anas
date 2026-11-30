CREATE TABLE IF NOT EXISTS content (
    kind ENUM('programs', 'services') NOT NULL,
    id TEXT NOT NULL CHECK (CHAR_LENGTH(id) > 0),
    id_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(id, 256))) STORED,
    title TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(title)) > 0),
    category TEXT NOT NULL,
    description TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(description)) > 0),
    published TINYINT NOT NULL CHECK (published IN (0, 1)),
    position INT UNSIGNED NOT NULL,
    UNIQUE KEY content_identity (kind, id_hash),
    KEY content_order (kind, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS contact_settings (
    id TINYINT PRIMARY KEY CHECK (id = 1),
    email TEXT NOT NULL,
    instagram TEXT NOT NULL,
    address TEXT NOT NULL,
    whatsapp TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS madar_schema (
    id TINYINT PRIMARY KEY CHECK (id = 1),
    version SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- Seed a fresh database only. Importing again preserves existing content.
START TRANSACTION;
INSERT INTO madar_schema (id, version) VALUES (1, 0)
ON DUPLICATE KEY UPDATE version = version;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'programs', 'web', 'Front-End Development', 'مسار تقني', 'تعلم أساسيات تطوير واجهات المواقع الإلكترونية.', 1, 0
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'programs', 'ai', 'Artificial Intelligence', 'تقنيات المستقبل', 'التعرف على أدوات الذكاء الاصطناعي وتطبيقاتها العملية.', 1, 1
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'programs', 'digital', 'Digital Skills', 'مهارات رقمية', 'تطوير المهارات الرقمية واستخدام الأدوات التقنية.', 1, 2
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'services', 'training', 'التدريب والتطوير', '↗', 'برامج تدريبية متخصصة تهدف إلى تطوير المهارات التقنية والمهنية من خلال التعلم والتطبيق.', 1, 0
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'services', 'workspace', 'مساحات العمل المشتركة', '⌘', 'بيئة مناسبة للطلاب والمستقلين وأصحاب المشاريع لإنجاز أعمالهم وتبادل الأفكار.', 1, 1
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'services', 'rooms', 'القاعات التدريبية', '▦', 'قاعات مجهزة لاستضافة الدورات التدريبية والاجتماعات والفعاليات والأنشطة.', 1, 2
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO content (kind, id, title, category, description, published, position)
SELECT 'services', 'activities', 'الأنشطة التعليمية', '✳', 'لقاءات ومبادرات تعليمية تساهم في نشر المعرفة وتبادل الخبرات.', 1, 3
FROM madar_schema WHERE id = 1 AND version = 0;

INSERT INTO contact_settings (id, email, instagram, address, whatsapp)
SELECT 1, 'madartech1@gmail.com', 'madar_tech0', 'خانيونس – بجانب المحكمة الشرعية.', ''
FROM madar_schema WHERE id = 1 AND version = 0;

UPDATE madar_schema SET version = 1 WHERE id = 1 AND version = 0;
COMMIT;
