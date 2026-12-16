<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RunResource;
use App\Models\AgentRun;

final class RunController extends Controller
{
    /**
     * Run status and its steps; `?after_seq=` returns only later steps for polling.
     */
    public function show(AgentRun $run): RunResource
    {
        return new RunResource($run);
    }
}
