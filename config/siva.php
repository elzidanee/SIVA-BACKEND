<?php

declare(strict_types=1);

/*
 * SIVA domain configuration (PRD Bagian 7). Every threshold and parameter is read from here,
 * never from constants scattered in code. All values are fictitious simulation parameters.
 */
return [

    'llm' => [
        'mode' => env('LLM_MODE', 'live'),
        'timeout_seconds' => (int) env('LLM_TIMEOUT_SECONDS', 20),
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'api_key_backup' => env('GEMINI_API_KEY_BACKUP'),
            'model' => env('GEMINI_MODEL'),
        ],
    ],

    'agent' => [
        // 'llm' (LlmPlanner with RulePlanner fallback) or 'rule' (RulePlanner only).
        'planner' => env('AGENT_PLANNER', 'llm'),
        'max_steps' => (int) env('MAX_AGENT_STEPS', 12),
        'max_clarification_cycles' => (int) env('MAX_CLARIFICATION_CYCLES', 2),
        // Seconds of LLM time per agent loop; afterwards every step uses its deterministic fallback.
        'llm_budget_seconds' => (int) env('LLM_RUN_BUDGET_SECONDS', 120),
    ],

    'signing' => [
        'private_key' => env('SIGNING_PRIVATE_KEY'),
        'public_key' => env('SIGNING_PUBLIC_KEY'),
    ],

    'proposal_ttl_minutes' => (int) env('PROPOSAL_TTL_MINUTES', 60),

    'thresholds' => [
        'high_value' => (string) env('HIGH_VALUE_THRESHOLD', '20000000'),
        'dual_approval' => (string) env('DUAL_APPROVAL_THRESHOLD', '20000000'),
    ],

    'sample_rate' => (float) env('SAMPLE_RATE', 0.10),

    /*
     * Lane and suggested-action rules (PRD 9.3).
     */
    'scoring' => [
        'lane_a_max_score' => 20,
        'lane_c_min_score' => 60,
        'lane_a_max_severity' => 2,
        'lane_forcing_rules' => ['R01', 'R03', 'R10'],
        'hold_min_score' => 20,
    ],

    'active_rule_pack_version' => 'v0',

    'simulator' => [
        'delay_seconds' => (int) env('SIM_DELAY_SECONDS', 8),
        // Demo fixture whose simulated reply carries an injected instruction (PRD 16.3).
        'prompt_injection_claim_nos' => ['CL-0099'],
    ],

    'seed' => (int) env('SEED', 1234),

    'demo' => [
        'password' => env('DEMO_PASSWORD'),
        'allow_reset' => (bool) env('ALLOW_DEMO_RESET', false),
    ],

    'auth' => [
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 480),
        'login_attempts_per_minute' => 10,
    ],

    'eval' => [
        'min_severity' => (int) env('EVAL_MIN_SEVERITY', 2),
    ],

];
