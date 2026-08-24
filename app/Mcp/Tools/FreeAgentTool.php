<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Throwable;

abstract class FreeAgentTool extends Tool
{
    public function handle(Request $request): Response
    {
        try {
            return $this->execute($request);
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }
    }

    abstract protected function execute(Request $request): Response;
}
