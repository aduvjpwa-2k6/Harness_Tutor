<?php
declare(strict_types=1);

final class Database {
    private static ?PDO $pdo = null;
    public static function conn(): PDO {
        if (self::$pdo) return self::$pdo;
        $path = (string) cfg('DB_PATH', 'storage/database.sqlite');
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) && !preg_match('/^[A-Za-z]:[\\\\\\/]/', $path)) $path = dirname(__DIR__) . '/' . $path;
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        self::$pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        self::$pdo->exec('PRAGMA foreign_keys = ON');
        return self::$pdo;
    }
    public static function init(): void {
        $db = self::conn();
        $sql = [
          "CREATE TABLE IF NOT EXISTS problems (id TEXT PRIMARY KEY, title TEXT NOT NULL, statement TEXT NOT NULL, topic TEXT, sample_solution TEXT, allow_l4 INTEGER DEFAULT 0)",
          "CREATE TABLE IF NOT EXISTS testcases (id INTEGER PRIMARY KEY AUTOINCREMENT, problem_id TEXT NOT NULL, input TEXT NOT NULL, expected TEXT NOT NULL, is_hidden INTEGER DEFAULT 0, FOREIGN KEY(problem_id) REFERENCES problems(id))",
          "CREATE TABLE IF NOT EXISTS doc_chunks (id TEXT PRIMARY KEY, doc_id TEXT, title TEXT, chapter TEXT, page INTEGER, content TEXT NOT NULL, embedding TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
          "CREATE TABLE IF NOT EXISTS learners (id TEXT PRIMARY KEY, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
          "CREATE TABLE IF NOT EXISTS learner_state (learner_id TEXT PRIMARY KEY, error_labels TEXT DEFAULT '[]', topic_mastery TEXT DEFAULT '{}', updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(learner_id) REFERENCES learners(id))",
          "CREATE TABLE IF NOT EXISTS sessions (id TEXT PRIMARY KEY, learner_id TEXT NOT NULL, problem_id TEXT, mode TEXT NOT NULL, hint_level INTEGER DEFAULT 0, submissions INTEGER DEFAULT 0, status TEXT DEFAULT 'active', created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(learner_id) REFERENCES learners(id), FOREIGN KEY(problem_id) REFERENCES problems(id))",
          "CREATE TABLE IF NOT EXISTS messages (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT NOT NULL, role TEXT NOT NULL, content TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(session_id) REFERENCES sessions(id))",
          "CREATE TABLE IF NOT EXISTS submissions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT NOT NULL, code TEXT NOT NULL, result_json TEXT NOT NULL, error_type TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(session_id) REFERENCES sessions(id))",
          "CREATE TABLE IF NOT EXISTS tool_calls (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT, name TEXT, arguments TEXT, result TEXT, latency_ms INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
          "CREATE TABLE IF NOT EXISTS supervisor_events (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT, rule_code TEXT, decision TEXT, rewrite_count INTEGER DEFAULT 0, draft_hash TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
          "CREATE TABLE IF NOT EXISTS level_events (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT NOT NULL, source TEXT, action TEXT, level_before INTEGER, level_after INTEGER, reason TEXT, signals TEXT, stuck_score INTEGER DEFAULT 0, progress_streak INTEGER DEFAULT 0, turns_at_level INTEGER DEFAULT 0, last_rank INTEGER, code_hash TEXT DEFAULT '', created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
          "CREATE TABLE IF NOT EXISTS eval_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, config TEXT, problem_id TEXT, scenario TEXT, metrics TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)"
        ];
        foreach ($sql as $q) $db->exec($q);
        $stmt = $db->prepare("INSERT OR IGNORE INTO problems(id,title,statement,topic,sample_solution,allow_l4) VALUES(?,?,?,?,?,0)");
        $stmt->execute(['sum_even','Tính tổng số chẵn','Cho n và dãy n số nguyên. Hãy tính tổng các số chẵn trong dãy. Input: dòng đầu là n, dòng sau gồm n số. Output: tổng các số chẵn.','Mảng và vòng lặp',"n = int(input())\na = list(map(int, input().split()))\nprint(sum(x for x in a if x % 2 == 0))"]);
        $count = (int)$db->query("SELECT COUNT(*) FROM testcases WHERE problem_id='sum_even'")->fetchColumn();
        if ($count === 0) {
            $tests = [['3' . "\n" . '1 2 3','2',0],['4' . "\n" . '2 4 6 8','20',1],['0' . "\n\n",'0',1],['5' . "\n" . '1 3 5 7 9','0',0]];
            $ins = $db->prepare("INSERT INTO testcases(problem_id,input,expected,is_hidden) VALUES('sum_even',?,?,?)");
            foreach ($tests as $t) $ins->execute($t);
        }
    }
}
