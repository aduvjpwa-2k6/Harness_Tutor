<?php
declare(strict_types=1);

final class RagService {
    public function __construct(private GeminiClient $llm) {}
    public function ingest(string $name, string $content, string $chapter = '', int $page = 0): int {
        $chunks = $this->chunk($content);
        $db = Database::conn(); $count = 0;
        $ins = $db->prepare("INSERT INTO doc_chunks(id,doc_id,title,chapter,page,content,embedding) VALUES(?,?,?,?,?,?,?)");
        foreach ($chunks as $i=>$chunk) {
            $embedding = null;
            try { $embedding = $this->llm->embed($chunk); } catch (Throwable $e) { error_log($e->getMessage()); }
            $ins->execute(['chunk_' . uuid4(), $name, $name, $chapter, $page ?: $i+1, $chunk, $embedding ? json_encode($embedding) : null]);
            $count++;
        }
        return $count;
    }
    private function chunk(string $text): array {
        $text = preg_replace("/\r\n?/", "\n", trim($text));
        $paras = preg_split("/\n\s*\n/", $text) ?: [$text];
        $chunks=[]; $buffer='';
        foreach ($paras as $p) {
            if (mb_strlen($buffer . "\n" . $p) > 1100 && $buffer !== '') { $chunks[] = trim($buffer); $buffer=''; }
            $buffer .= ($buffer === '' ? '' : "\n\n") . $p;
        }
        if (trim($buffer) !== '') $chunks[] = trim($buffer);
        return $chunks ?: [mb_substr($text,0,1100)];
    }
    private function cosine(array $a, array $b): float {
        $dot=0.0; $na=0.0; $nb=0.0; $n=min(count($a),count($b));
        for ($i=0;$i<$n;$i++) { $dot += $a[$i]*$b[$i]; $na += $a[$i]**2; $nb += $b[$i]**2; }
        return $na && $nb ? $dot/(sqrt($na)*sqrt($nb)) : 0.0;
    }
    public function retrieve(string $query, int $k = 4): array {
        $rows = Database::conn()->query("SELECT id,doc_id,title,chapter,page,content,embedding FROM doc_chunks")->fetchAll();
        if (!$rows) return [];
        $hasEmbeddings = false;
        foreach ($rows as $row) {
            if (!empty($row['embedding'])) {
                $hasEmbeddings = true;
                break;
            }
        }

        $qv = null;
        if ($hasEmbeddings) {
            try { $qv = $this->llm->embed($query); } catch (Throwable $e) { error_log('RAG embedding fallback: ' . $e->getMessage()); }
        }
        foreach ($rows as &$row) {
            $vec = $row['embedding'] ? json_decode($row['embedding'], true) : null;
            if ($qv && is_array($vec)) $row['_score'] = $this->cosine($qv,$vec);
            else {
                $terms = array_filter(preg_split('/\W+/u', mb_strtolower($query)) ?: []);
                $hay = mb_strtolower($row['content']); $score=0;
                foreach ($terms as $term) if (mb_strlen($term)>1 && str_contains($hay,$term)) $score++;
                $row['_score'] = $score / max(1,count($terms));
            }
        }
        unset($row);
        usort($rows, fn($a,$b)=>$b['_score'] <=> $a['_score']);
        $out=[];
        foreach (array_slice($rows,0,$k) as $r) {
            if ($r['_score'] <= 0) continue;
            $out[]=['id'=>$r['id'],'title'=>$r['title'],'chapter'=>$r['chapter'],'page'=>$r['page'],'content'=>$r['content'],'score'=>round($r['_score'],4)];
        }
        return $out;
    }
}
