-- LibraryA Database Schema & Seed Data
-- Compatible with MySQL 5.7+ / MariaDB 10.4+ (XAMPP)

CREATE DATABASE IF NOT EXISTS `library_a`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `library_a`;

-- Users table (regular users and admins)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Books catalog
CREATE TABLE IF NOT EXISTS `books` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `author` VARCHAR(150) NOT NULL,
  `category` VARCHAR(100) NOT NULL,
  `isbn` VARCHAR(32) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `total_copies` INT UNSIGNED NOT NULL DEFAULT 1,
  `available_copies` INT UNSIGNED NOT NULL DEFAULT 1,
  `cover_color` VARCHAR(20) NOT NULL DEFAULT '#1B4332',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_books_category` (`category`),
  KEY `idx_books_title` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Borrow & reserve requests
CREATE TABLE IF NOT EXISTS `borrow_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `book_id` INT UNSIGNED NOT NULL,
  `request_type` ENUM('borrow', 'reserve') NOT NULL DEFAULT 'borrow',
  `status` ENUM('pending', 'approved', 'rejected', 'returned', 'cancelled') NOT NULL DEFAULT 'pending',
  `requested_days` TINYINT UNSIGNED NOT NULL DEFAULT 14,
  `user_note` VARCHAR(500) DEFAULT NULL,
  `admin_note` VARCHAR(500) DEFAULT NULL,
  `requested_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` DATETIME DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `returned_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_requests_user` (`user_id`),
  KEY `idx_requests_book` (`book_id`),
  KEY `idx_requests_status` (`status`),
  CONSTRAINT `fk_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_requests_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User notifications (approval/rejection messages)
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `request_id` INT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_request` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- API Bearer tokens for Postman / REST clients
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_api_token_hash` (`token_hash`),
  KEY `idx_api_tokens_user` (`user_id`),
  CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default accounts (password for admin: Admin@123 | password for user: User@123)
INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`) VALUES
(1, 'مدير المكتبة', 'admin@library.com', '$2y$10$7k3UIzkuFg28B/BfnuW.OeqmDoxHO/f.NAkZPTnZcPjeJCt4.lTx2', 'admin'),
(2, 'أحمد محمد', 'user@library.com', '$2y$10$X6tsYDI/LkVaC3MmuJC1juugfctQ4qL7wZdgRl/HCcQPRllkqNsU.', 'user')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `password_hash` = VALUES(`password_hash`), `role` = VALUES(`role`);

-- Sample English books (45 real titles across multiple categories)
INSERT INTO `books` (`id`, `title`, `author`, `category`, `isbn`, `description`, `total_copies`, `available_copies`, `cover_color`) VALUES
(1, 'Clean Code', 'Robert C. Martin', 'Programming & Tech', '978-0132350884', 'A handbook of agile software craftsmanship with practical principles for writing clean, maintainable code.', 4, 4, '#1B4332'),
(2, 'The Pragmatic Programmer', 'Andrew Hunt & David Thomas', 'Programming & Tech', '978-0135957059', 'Timeless software engineering best practices, from career development to architectural mastery.', 5, 5, '#2D6A4F'),
(3, 'Atomic Habits', 'James Clear', 'Self-Development', '978-0735211292', 'An easy and proven way to build good habits and break bad ones through tiny daily improvements.', 3, 3, '#7F4F24'),
(4, '1984', 'George Orwell', 'Fiction & Literature', '978-0451524935', 'A classic dystopian novel exploring surveillance, truth, and individual freedom in a totalitarian society.', 3, 2, '#582F0E'),
(5, 'Learning PHP, MySQL & JavaScript', 'Robin Nixon', 'Programming & Tech', '978-1492093824', 'A step-by-step guide to creating dynamic, data-driven web applications with PHP and MySQL.', 4, 4, '#1D3557'),
(6, 'Design Patterns', 'Erich Gamma et al.', 'Programming & Tech', '978-0201633610', 'Elements of reusable object-oriented software architecture explained with classic design patterns.', 2, 1, '#264653'),
(7, 'Deep Work', 'Cal Newport', 'Self-Development', '978-1455586691', 'Rules for focused success in a distracted world and producing high-value cognitive work.', 5, 5, '#9C6644'),
(8, 'A Brief History of Time', 'Stephen Hawking', 'Science', '978-0553380163', 'An accessible journey through cosmology, black holes, the Big Bang, and modern physics.', 2, 2, '#3D405B'),
(9, 'Thinking, Fast and Slow', 'Daniel Kahneman', 'Psychology', '978-0374533557', 'A groundbreaking look at the two systems that drive human judgment, decision-making, and bias.', 3, 3, '#6D597A'),
(10, 'The Web Application Hacker''s Handbook', 'Dafydd Stuttard & Marcus Pinto', 'Cybersecurity', '978-1118026472', 'A comprehensive guide to finding and exploiting security flaws in modern web applications.', 1, 0, '#003049'),
(11, 'Introduction to Algorithms', 'Thomas H. Cormen et al.', 'Computer Science & AI', '978-0262046305', 'A rigorous and comprehensive textbook covering data structures, graph algorithms, and complexity analysis.', 4, 4, '#1D3557'),
(12, 'Designing Data-Intensive Applications', 'Martin Kleppmann', 'Computer Science & AI', '978-1449373320', 'The big ideas behind reliable, scalable, and maintainable distributed data systems and databases.', 3, 3, '#264653'),
(13, 'Refactoring', 'Martin Fowler', 'Programming & Tech', '978-0134757599', 'Proven techniques for improving the design and structure of existing codebases safely.', 3, 3, '#1B4332'),
(14, 'You Don''t Know JS Yet: Get Started', 'Kyle Simpson', 'Programming & Tech', '978-1098124045', 'A deep dive into the core mechanisms of JavaScript including scope, closures, and prototypes.', 4, 4, '#2D6A4F'),
(15, 'Eloquent JavaScript', 'Marijn Haverbeke', 'Programming & Tech', '978-1593279509', 'A modern introduction to programming, web browsers, Node.js, and functional JavaScript.', 5, 5, '#7F4F24'),
(16, 'Python Crash Course', 'Eric Matthes', 'Programming & Tech', '978-1718502703', 'A hands-on, project-based introduction to Python programming, data visualization, and web apps.', 5, 5, '#1D3557'),
(17, 'Fluent Python', 'Luciano Ramalho', 'Programming & Tech', '978-1492056355', 'Clear, concise, and effective programming patterns for writing idiomatic Python.', 3, 3, '#003049'),
(18, 'Structure and Interpretation of Computer Programs', 'Harold Abelson & Gerald Jay Sussman', 'Computer Science & AI', '978-0262510875', 'Classic MIT textbook teaching fundamental principles of abstraction, recursion, and computation.', 2, 2, '#3D405B'),
(19, 'Hands-On Machine Learning with Scikit-Learn, Keras, and TensorFlow', 'Aurélien Géron', 'Computer Science & AI', '978-1098125974', 'Practical concepts, tools, and techniques for building intelligent machine learning and deep learning systems.', 4, 4, '#1B4332'),
(20, 'Artificial Intelligence: A Modern Approach', 'Stuart Russell & Peter Norvig', 'Computer Science & AI', '978-0134610993', 'The authoritative reference on AI search, logic, probabilistic reasoning, and machine learning.', 3, 3, '#264653'),
(21, 'Database System Concepts', 'Abraham Silberschatz, Henry F. Korth & S. Sudarshan', 'Computer Science & AI', '978-0078022159', 'Foundational concepts of relational databases, SQL, indexing, transactions, and query processing.', 4, 4, '#1D3557'),
(22, 'Computer Networking: A Top-Down Approach', 'James F. Kurose & Keith W. Ross', 'Computer Science & AI', '978-0136681557', 'Explains internet protocols, HTTP, TCP/IP, routing, and wireless networks from the application layer down.', 3, 3, '#003049'),
(23, 'Operating System Concepts', 'Abraham Silberschatz, Peter Baer Galvin & Greg Gagne', 'Computer Science & AI', '978-1119800361', 'Core principles of processes, threads, CPU scheduling, memory management, and file systems.', 3, 3, '#2D6A4F'),
(24, 'Practical Malware Analysis', 'Michael Sikorski & Andrew Honig', 'Cybersecurity', '978-1593272906', 'A hands-on guide to dissecting, debugging, and analyzing malicious Windows software.', 2, 2, '#582F0E'),
(25, 'The Art of Invisibility', 'Kevin Mitnick', 'Cybersecurity', '978-0316380508', 'Practical advice from a renowned security expert on protecting online privacy and digital footprints.', 3, 3, '#003049'),
(26, 'Serious Cryptography', 'Jean-Philippe Aumasson', 'Cybersecurity', '978-1593278267', 'A practical introduction to modern encryption, hashing, TLS, and cryptographic engineering.', 2, 2, '#3D405B'),
(27, 'To Kill a Mockingbird', 'Harper Lee', 'Fiction & Literature', '978-0060935467', 'A Pulitzer Prize-winning novel about justice, empathy, and moral courage in the American South.', 4, 4, '#7F4F24'),
(28, 'The Great Gatsby', 'F. Scott Fitzgerald', 'Fiction & Literature', '978-0743273565', 'A portrait of the Jazz Age exploring ambition, illusion, and the American Dream.', 4, 4, '#9C6644'),
(29, 'Brave New World', 'Aldous Huxley', 'Fiction & Literature', '978-0060850524', 'A visionary novel set in a futuristic society shaped by technology, conditioning, and consumerism.', 3, 3, '#582F0E'),
(30, 'The Alchemist', 'Paulo Coelho', 'Fiction & Literature', '978-0062315007', 'An inspiring allegorical tale about a young Andalusian shepherd following his Personal Legend.', 5, 5, '#9C6644'),
(31, 'Crime and Punishment', 'Fyodor Dostoevsky', 'Fiction & Literature', '978-0143058144', 'A profound psychological drama examining guilt, conscience, and redemption in 19th-century St. Petersburg.', 3, 3, '#6D597A'),
(32, 'Dune', 'Frank Herbert', 'Fiction & Literature', '978-0441172719', 'An epic science-fiction masterpiece of politics, ecology, and survival on the desert planet Arrakis.', 4, 4, '#7F4F24'),
(33, 'Sapiens: A Brief History of Humankind', 'Yuval Noah Harari', 'History & Philosophy', '978-0062316097', 'Traces the cognitive, agricultural, and scientific revolutions that shaped human civilization.', 4, 4, '#2D6A4F'),
(34, 'Meditations', 'Marcus Aurelius', 'History & Philosophy', '978-0812968255', 'Personal reflections of the Roman emperor on Stoic philosophy, resilience, and virtue.', 4, 4, '#3D405B'),
(35, 'The Art of War', 'Sun Tzu', 'History & Philosophy', '978-1590302255', 'Ancient Chinese treatise on strategy, leadership, preparation, and conflict resolution.', 5, 5, '#582F0E'),
(36, 'Guns, Germs, and Steel', 'Jared Diamond', 'History & Philosophy', '978-0393354324', 'An examination of how geography and environment shaped the fates of human societies.', 2, 2, '#1B4332'),
(37, 'Cosmos', 'Carl Sagan', 'Science', '978-0345539434', 'A lyrical exploration of astronomy, human curiosity, and our place in the universe.', 3, 3, '#1D3557'),
(38, 'The Selfish Gene', 'Richard Dawkins', 'Science', '978-0198788607', 'A landmark book introducing the gene-centered view of evolutionary biology.', 2, 2, '#264653'),
(39, 'Astrophysics for People in a Hurry', 'Neil deGrasse Tyson', 'Science', '978-0393609394', 'Bite-sized chapters covering dark matter, cosmic origins, and the laws of the universe.', 4, 4, '#003049'),
(40, 'Man''s Search for Meaning', 'Viktor E. Frankl', 'Psychology', '978-0807014271', 'A psychiatrist''s memoir and introduction to logotherapy, finding purpose even in hardship.', 4, 4, '#6D597A'),
(41, 'Influence: The Psychology of Persuasion', 'Robert B. Cialdini', 'Psychology', '978-0062937650', 'Explains the core psychological triggers behind why people say yes and how persuasion works.', 3, 3, '#3D405B'),
(42, 'The 7 Habits of Highly Effective People', 'Stephen R. Covey', 'Self-Development', '978-1982137274', 'A principle-centered framework for personal effectiveness, leadership, and collaboration.', 4, 4, '#1B4332'),
(43, 'The Psychology of Money', 'Morgan Housel', 'Business & Economics', '978-0857197689', 'Timeless lessons on wealth, greed, risk, and how human behavior shapes financial decisions.', 5, 5, '#2D6A4F'),
(44, 'Zero to One', 'Peter Thiel & Blake Masters', 'Business & Economics', '978-0804139298', 'Notes on startups, innovation, and building companies that create genuinely new value.', 3, 3, '#1D3557'),
(45, 'The Lean Startup', 'Eric Ries', 'Business & Economics', '978-0307887894', 'How modern entrepreneurs use continuous innovation, rapid experimentation, and validated learning.', 4, 4, '#7F4F24')
ON DUPLICATE KEY UPDATE
  `title` = VALUES(`title`),
  `author` = VALUES(`author`),
  `category` = VALUES(`category`),
  `isbn` = VALUES(`isbn`),
  `description` = VALUES(`description`);

-- Sample requests for initial demonstration
INSERT INTO `borrow_requests` (`id`, `user_id`, `book_id`, `request_type`, `status`, `requested_days`, `user_note`, `admin_note`, `requested_at`, `reviewed_at`, `due_date`) VALUES
(1, 2, 4, 'borrow', 'approved', 14, 'أحتاجه للمطالعة الأسبوعية', 'تمت الموافقة على طلب الاستعارة، وعليك الذهاب لاستلام الكتاب.', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY)),
(2, 2, 6, 'borrow', 'pending', 7, 'لمشروع التخرج', NULL, NOW(), NULL, NULL),
(3, 2, 10, 'borrow', 'approved', 10, 'مرجع لمادة أمن المعلومات', 'تمت الموافقة على طلب الاستعارة، وعليك الذهاب لاستلام الكتاب.', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY))
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `notifications` (`id`, `user_id`, `request_id`, `title`, `message`, `is_read`) VALUES
(1, 2, 1, 'تمت الموافقة على طلب الاستعارة — 1984', 'تمت الموافقة على طلب الاستعارة لكتاب "1984"، وعليك الذهاب لاستلام الكتاب من المكتبة.', 0),
(2, 2, 3, 'تمت الموافقة على طلب الاستعارة — The Web Application Hacker''s Handbook', 'تمت الموافقة على طلب الاستعارة لكتاب "The Web Application Hacker''s Handbook"، وعليك الذهاب لاستلام الكتاب من المكتبة.', 0)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);
