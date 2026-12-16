<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * The allowlist of agent tools (PRD 10.2, 10.3). A tool name not registered here is refused.
 */
final class ToolRegistry
{
    /** @var list<class-string<Tool>> */
    private const TOOLS = [
        GetClaimBundleTool::class,
        RunRulesTool::class,
        LookupTariffTool::class,
        PeerBenchmarkTool::class,
        DetectDuplicateEpisodeTool::class,
        ExtractFromDocumentTool::class,
        CalcPriorityTool::class,
        DraftReviewMemoTool::class,
        RequestClarificationTool::class,
        ProposeDecisionTool::class,
    ];

    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    public function __construct(private readonly Container $container) {}

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    public function get(string $name): Tool
    {
        return $this->all()[$name] ?? throw new InvalidArgumentException("Tool '{$name}' tidak ada di allowlist.");
    }

    /**
     * @return array<string, Tool>
     */
    public function all(): array
    {
        if ($this->tools === null) {
            $this->tools = [];

            foreach (self::TOOLS as $class) {
                /** @var Tool $tool */
                $tool = $this->container->make($class);
                $this->tools[$tool->name()] = $tool;
            }
        }

        return $this->tools;
    }
}
