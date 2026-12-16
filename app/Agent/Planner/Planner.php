<?php

declare(strict_types=1);

namespace App\Agent\Planner;

use App\Agent\Orchestrator\RunState;

interface Planner
{
    public function name(): string;

    public function next(RunState $state): PlannedStep;
}
