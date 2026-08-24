<?php

use App\Mcp\Servers\FreeAgentServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::local('freeagent', FreeAgentServer::class);
