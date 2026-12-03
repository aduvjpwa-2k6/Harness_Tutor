<?php
declare(strict_types=1);

final class MemoryManager {
    public function ensureLearner(string $id): void {
        $db=Database::conn();
        $db->prepare("INSERT OR IGNORE INTO learners(id) VALUES(?)")->execute([$id]);
        $db->prepare("INSERT OR IGNORE INTO learner_state(learner_id) VALUES(?)")->execute([$id]);
    }
    public function get(string $id): array {
        $q=Database::conn()->prepare("SELECT * FROM learner_state WHERE learner_id=?"); $q->execute([$id]);
        $r=$q->fetch() ?: [];
        return ['error_labels'=>json_decode($r['error_labels'] ?? '[]',true) ?: [],'topic_mastery'=>json_decode($r['topic_mastery'] ?? '{}',true) ?: []];
    }
    public function updateFromResult(string $learnerId, array $result, string $topic = 'general'): void {
        $state=$this->get($learnerId); $labels=$state['error_labels'];
        $type=$result['status'] ?? '';
        if ($type === 'wrong_answer') $labels[]='logic_or_edge_case';
        if ($type === 'runtime_error') $labels[]='runtime_error';
        if ($type === 'timeout') $labels[]='possible_infinite_loop';
        $labels=array_slice(array_values(array_unique($labels)), -12);
        $mastery=$state['topic_mastery'];
        $mastery[$topic] = ($mastery[$topic] ?? 0) + (($type==='passed') ? 1 : 0);
        $q=Database::conn()->prepare("UPDATE learner_state SET error_labels=?,topic_mastery=?,updated_at=CURRENT_TIMESTAMP WHERE learner_id=?");
        $q->execute([json_encode($labels),json_encode($mastery),$learnerId]);
    }
}
