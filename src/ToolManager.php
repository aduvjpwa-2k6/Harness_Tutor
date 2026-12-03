<?php
declare(strict_types=1);

final class ToolManager {
    public function __construct(private RagService $rag, private SandboxRunner $runner, private TestEngine $tests, private MemoryManager $memory) {}
    public function execute(string $name, array $args, array $session): array {
        $start=microtime(true);
        $allowed=['retrieve_docs','run_code','run_tests','get_learner_state'];
        if (!in_array($name,$allowed,true)) throw new RuntimeException('Tool không được cấp quyền.');
        if ($name==='retrieve_docs') $result=$this->rag->retrieve(clean_text((string)($args['query']??''),1000),(int)cfg('RAG_TOP_K',4));
        elseif ($name==='run_code') $result=$this->runner->runPython((string)($args['code']??''),(string)($args['stdin']??''));
        elseif ($name==='run_tests') $result=$this->tests->submit($session['id'],$session['problem_id'],(string)($args['code']??''));
        else $result=$this->memory->get($session['learner_id']);
        log_tool($session['id'],$name,$args,$result,(int)((microtime(true)-$start)*1000));
        return $result;
    }
}
