<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RunResource;
use App\Models\AgentRun;
use Illuminate\Http\Request;

final class RunController extends Controller
{
    /**
     * Run status and its steps; `?after_seq=` returns only later steps for polling.
     */
    public function show(Request $request, AgentRun $run): RunResource
    {
        /**
         * Hanya kembalikan langkah dengan `seq` lebih besar dari nilai ini, untuk polling bertahap.
         */
        $afterSeq = $request->integer('after_seq');

        return (new RunResource($run))->afterSeq($afterSeq);
    }
}
